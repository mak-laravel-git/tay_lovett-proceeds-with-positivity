<?php

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Notifications\AccountStatusNotification;
use App\Notifications\EmailChangedNotification;
use App\Notifications\OtpCodeNotification;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\WelcomeNotification;
use App\Notifications\WithdrawalStatusNotification;
use App\Services\AppSettings;
use App\Services\PeopleAccountService;
use App\Services\WalletLedger;
use App\Support\HtmlToText;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;

function rendered(BaseNotification $notification, ?User $user = null): string
{
    return (string) $notification->toMail($user ?? new User(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']))->render();
}

function sample_withdrawal(string $status, array $extra = []): WithdrawalRequest
{
    return tap(new WithdrawalRequest([
        'amount_cents' => 2500,
        'destination_label' => 'PayPal label',
        'status' => $status,
        ...$extra,
    ]), function (WithdrawalRequest $withdrawal): void {
        $withdrawal->id = 7;
        $withdrawal->created_at = now();
    });
}

describe('templates', function (): void {
    it('shares one responsive branded frame', function (): void {
        $html = rendered(new WelcomeNotification);

        expect($html)
            ->toContain('<!DOCTYPE html>')
            ->toContain('name="viewport"')
            ->toContain('@media only screen and (max-width: 620px)')
            ->toContain('max-width:600px')
            ->toContain('#ed2948')
            ->toContain(strtoupper(config('app.name')));
    });

    it('shows the logo from the admin settings as an absolute url', function (): void {
        app(AppSettings::class)->set('general.logo_path', 'branding/logo.png');

        $html = rendered(new WelcomeNotification);

        expect($html)->toContain('src="'.url('/storage/branding/logo.png').'"')
            ->and(url('/storage/branding/logo.png'))->toStartWith('http');
    });

    it('writes a different headline for every code purpose', function (OtpPurpose $purpose, string $headline): void {
        $html = rendered(new OtpCodeNotification('482915', $purpose, 10));

        expect($html)->toContain($headline)->toContain('482915')->toContain('10 minutes');
        expect(HtmlToText::convert($html))->toContain('482915')->not->toContain('&zwnj;');
    })->with([
        [OtpPurpose::EmailVerification, 'Verify your email'],
        [OtpPurpose::PasswordReset, 'Reset your password'],
        [OtpPurpose::EmailChange, 'Confirm your new email'],
    ]);

    it('keeps the hidden inbox preview out of the plain text copy', function (): void {
        $html = rendered(new OtpCodeNotification('482915', OtpPurpose::PasswordReset, 10));

        expect($html)->toContain('Your code is 482915.')
            ->and(HtmlToText::convert($html))->not->toContain('Your code is 482915.');
    });

    it('escapes anything a user can type', function (): void {
        $html = rendered(new AccountStatusNotification(AccountStatusNotification::BANNED, '<script>alert(1)</script>'));

        expect($html)->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;');
    });

    it('tells a withdrawal story for every status', function (string $status, string $expected): void {
        $html = rendered(new WithdrawalStatusNotification(sample_withdrawal($status, [
            'external_reference' => 'PAYID-1', 'paid_at' => now(), 'rejection_reason' => 'Unclear destination.',
        ])));

        expect($html)->toContain($expected)->toContain('$25.00')->toContain('PayPal label');
    })->with([
        ['pending', 'We received your withdrawal request'],
        ['approved', 'Your withdrawal was approved'],
        ['paid', 'PAYID-1'],
        ['rejected', 'Unclear destination.'],
    ]);

    it('only claims a refund that really happened', function (): void {
        $withdrawal = sample_withdrawal('rejected');

        expect(rendered(new WithdrawalStatusNotification($withdrawal, refunded: true)))->toContain('returned to your available balance')
            ->and(rendered(new WithdrawalStatusNotification($withdrawal, refunded: false)))->not->toContain('returned to your available balance');
    });

    it('masks the new address in the notice to the old one', function (): void {
        $html = rendered(new EmailChangedNotification('ada.new@example.com'));

        expect($html)->toContain('a***')->not->toContain('ada.new@example.com');
    });
});

describe('wiring', function (): void {
    it('welcomes a member after the email is verified, but not an administrator', function (): void {
        Notification::fake();
        $member = User::factory()->create();
        $admin = User::factory()->administrator()->create();

        event(new Verified($member));
        event(new Verified($admin));

        Notification::assertSentTo($member, WelcomeNotification::class);
        Notification::assertNotSentTo($admin, WelcomeNotification::class);
    });

    it('warns the owner after a forgot-password reset', function (): void {
        Notification::fake();
        $user = User::factory()->create();

        event(new PasswordReset($user));

        Notification::assertSentTo($user, PasswordChangedNotification::class);
    });

    it('warns the owner after a password change in settings', function (): void {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'A-new-Passw0rd!x',
            'password_confirmation' => 'A-new-Passw0rd!x',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, PasswordChangedNotification::class);
    });

    it('tells the old address when the account email changes', function (): void {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->post(route('profile.email.request'), ['new_email' => 'new@example.com', 'current_password' => 'password']);
        $this->actingAs($user)->post(route('profile.email.verify'), ['code' => sentOtpCode('new@example.com')]);

        Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($notification, $channels, $notifiable): bool => $notifiable->routes['mail'] === 'old@example.com');
    });

    it('emails the owner at every step of a withdrawal', function (): void {
        Notification::fake();
        $user = User::factory()->create();
        $admin = User::factory()->administrator()->create();
        app(WalletLedger::class)->post($user, 5000, 'test_credit', 'mail-credit', 'Test credit.');

        $this->actingAs($user)->post(route('withdrawals.store'), ['amount_cents' => 2500, 'destination_label' => 'PayPal label']);
        $withdrawal = WithdrawalRequest::query()->sole();

        $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal));
        $this->actingAs($admin)->post(route('admin.withdrawals.paid', $withdrawal), ['external_reference' => 'PAYID-9']);

        $statuses = [];
        Notification::assertSentTo($user, WithdrawalStatusNotification::class, function (WithdrawalStatusNotification $notification) use (&$statuses): bool {
            $statuses[] = $notification->withdrawal->status;

            return true;
        });

        expect($statuses)->toBe(['pending', 'approved', 'paid']);
    });

    it('does not email about a withdrawal that was refused', function (): void {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('withdrawals.store'), ['amount_cents' => 900, 'destination_label' => 'PayPal label'])
            ->assertSessionHasErrors('amount');

        Notification::assertNothingSent();
    });

    it('says the money came back only when a reserve existed', function (): void {
        Notification::fake();
        $user = User::factory()->create();
        $admin = User::factory()->administrator()->create();
        app(WalletLedger::class)->post($user, 5000, 'test_credit', 'mail-credit', 'Test credit.');

        $this->actingAs($user)->post(route('withdrawals.store'), ['amount_cents' => 2500, 'destination_label' => 'PayPal label']);
        $this->actingAs($admin)->post(route('admin.withdrawals.reject', WithdrawalRequest::query()->sole()), ['rejection_reason' => 'No.']);

        // A request that predates reserving: no ledger entry exists, so nothing was given back.
        $legacy = WithdrawalRequest::query()->create(['user_id' => $user->id, 'amount_cents' => 100, 'destination_label' => 'Old', 'status' => 'pending']);
        $this->actingAs($admin)->post(route('admin.withdrawals.reject', $legacy));

        $refunds = [];
        Notification::assertSentTo($user, WithdrawalStatusNotification::class, function (WithdrawalStatusNotification $notification) use (&$refunds): bool {
            if ($notification->withdrawal->status === 'rejected') {
                $refunds[] = $notification->refunded;
            }

            return true;
        });

        expect($refunds)->toBe([true, false]);
    });

    it('emails moderation decisions', function (): void {
        Notification::fake();
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();
        $people = app(PeopleAccountService::class);

        $people->suspend($admin, $user, 7, 'Review');
        $people->ban($admin, $user, 'Fraud');
        $people->unban($admin, $user);

        $kinds = [];
        Notification::assertSentTo($user, AccountStatusNotification::class, function (AccountStatusNotification $notification) use (&$kinds): bool {
            $kinds[] = $notification->kind;

            return true;
        });

        expect($kinds)->toBe(['suspended', 'banned', 'restored']);
    });

    it('never lets a mail failure break the action it reports on', function (): void {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();

        // Mailgun configured but the queue unreachable: the notification throws when it is sent.
        config(['services.mailgun.domain' => 'mg.example.com', 'services.mailgun.secret' => 'key']);
        app()->bind(Factory::class, fn () => throw new RuntimeException('Redis is down'));

        app(PeopleAccountService::class)->ban($admin, $user, 'Fraud');

        expect($user->refresh()->banned_at)->not->toBeNull();
    });
});
