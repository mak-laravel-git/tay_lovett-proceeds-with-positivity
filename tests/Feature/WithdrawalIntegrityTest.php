<?php

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\PeopleAccountService;
use App\Services\WalletLedger;
use Illuminate\Validation\ValidationException;

/**
 * Create a user holding $balance available cents who has requested a $amount cent withdrawal.
 *
 * @return array{0: User, 1: WithdrawalRequest}
 */
function integrityWithdrawal(int $balance = 500, int $amount = 200): array
{
    $user = User::factory()->create();
    app(WalletLedger::class)->post($user, $balance, 'test_credit', 'integrity-credit-'.$user->id, 'Internal test credit.');

    test()->actingAs($user)->post(route('withdrawals.store'), [
        'amount_cents' => $amount,
        'destination_label' => 'PayPal label',
    ])->assertRedirect();

    return [$user, WithdrawalRequest::query()->where('user_id', $user->id)->sole()];
}

function integrityWallet(User $user): Wallet
{
    return Wallet::query()->where('user_id', $user->id)->sole();
}

test('a refused withdrawal request leaves no row, ledger entry or reserve behind', function () {
    $user = User::factory()->create();
    app(WalletLedger::class)->post($user, 500, 'test_credit', 'integrity-credit-a', 'Internal test credit.');

    $this->actingAs($user)->post(route('withdrawals.store'), [
        'amount_cents' => 900,
        'destination_label' => 'PayPal label',
    ])->assertSessionHasErrors('amount');

    $wallet = integrityWallet($user);

    expect(WithdrawalRequest::query()->count())->toBe(0)
        ->and(LedgerEntry::query()->count())->toBe(1)
        ->and($wallet->available_cents)->toBe(500)
        ->and($wallet->reserved_cents)->toBe(0);
});

test('rejecting a withdrawal gives back exactly the reserved amount and records who and why', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $withdrawal), [
        'rejection_reason' => 'Destination unclear.',
    ])->assertRedirect();

    $wallet = integrityWallet($user);
    $withdrawal->refresh();

    expect($wallet->available_cents)->toBe(500)
        ->and($wallet->reserved_cents)->toBe(0)
        ->and($withdrawal->status)->toBe('rejected')
        ->and($withdrawal->reviewed_by)->toBe($admin->id)
        ->and($withdrawal->rejected_at)->not->toBeNull()
        ->and($withdrawal->rejection_reason)->toBe('Destination unclear.');
});

test('paying a withdrawal settles the reserve once and writes an audit ledger row', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal))->assertRedirect();
    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $withdrawal), [
        'external_reference' => 'tx-1',
    ])->assertRedirect();

    $wallet = integrityWallet($user);
    $withdrawal->refresh();
    $paidRow = LedgerEntry::query()->where('idempotency_key', 'withdrawal-paid:'.$withdrawal->id)->sole();

    expect($wallet->available_cents)->toBe(300)
        ->and($wallet->reserved_cents)->toBe(0)
        ->and($withdrawal->status)->toBe('paid')
        ->and($withdrawal->reviewed_by)->toBe($admin->id)
        ->and($withdrawal->approved_at)->not->toBeNull()
        ->and($withdrawal->paid_at)->not->toBeNull()
        ->and($paidRow->entry_type)->toBe(WalletLedger::TYPE_WITHDRAWAL_PAID)
        ->and($paidRow->amount_cents)->toBe(0)
        ->and($paidRow->description)->toContain('tx-1');
});

test('a second pay, reject or approve on a finished withdrawal is refused and the wallet does not move', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal));
    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $withdrawal), ['external_reference' => 'tx-1']);

    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $withdrawal), ['external_reference' => 'tx-2'])->assertStatus(422);
    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $withdrawal))->assertStatus(422);
    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal))->assertStatus(422);

    $wallet = integrityWallet($user);

    expect($wallet->available_cents)->toBe(300)
        ->and($wallet->reserved_cents)->toBe(0)
        ->and($withdrawal->refresh()->external_reference)->toBe('tx-1');
});

test('a rejected withdrawal cannot be approved or paid afterwards and cannot release twice', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $withdrawal))->assertRedirect();

    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal))->assertStatus(422);
    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $withdrawal), ['external_reference' => 'tx'])->assertStatus(422);
    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $withdrawal))->assertStatus(422);

    $wallet = integrityWallet($user);

    expect($wallet->available_cents)->toBe(500)
        ->and($wallet->reserved_cents)->toBe(0)
        ->and($withdrawal->refresh()->status)->toBe('rejected');
});

test('a withdrawal can only be paid after it is approved', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $withdrawal), ['external_reference' => 'tx'])->assertStatus(422);

    expect($withdrawal->refresh()->status)->toBe('pending')
        ->and(integrityWallet($user)->reserved_cents)->toBe(200);
});

test('rejecting a withdrawal of a soft-deleted user returns the funds instead of failing', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();
    $user->delete();

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $withdrawal))->assertRedirect();

    $wallet = integrityWallet($user);

    expect($withdrawal->refresh()->status)->toBe('rejected')
        ->and($wallet->available_cents)->toBe(500)
        ->and($wallet->reserved_cents)->toBe(0);
});

test('a banned account cannot be approved or paid but can be rejected', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal))->assertRedirect();
    $user->forceFill(['banned_at' => now()])->save();

    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $withdrawal), ['external_reference' => 'tx'])->assertStatus(422);
    expect($withdrawal->refresh()->status)->toBe('approved')
        ->and(integrityWallet($user)->reserved_cents)->toBe(200);

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $withdrawal))->assertRedirect();

    expect($withdrawal->refresh()->status)->toBe('rejected')
        ->and(integrityWallet($user)->available_cents)->toBe(500);
});

test('a banned account cannot have a pending withdrawal approved', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();
    $user->forceFill(['banned_at' => now()])->save();

    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal))->assertStatus(422);

    expect($withdrawal->refresh()->status)->toBe('pending');
});

test('the ledger refuses to release or settle more than is held in reserve', function () {
    [$user] = integrityWithdrawal();
    $ledger = app(WalletLedger::class);

    expect(fn () => $ledger->releaseReserve($user, 201, 'integrity-over-release'))->toThrow(ValidationException::class);
    expect(fn () => $ledger->settleReserve($user, 201, 'integrity-over-settle', 'x'))->toThrow(ValidationException::class);
    expect(fn () => $ledger->releaseReserve($user, 0, 'integrity-zero-release'))->toThrow(ValidationException::class);

    $wallet = integrityWallet($user);

    expect($wallet->available_cents)->toBe(300)
        ->and($wallet->reserved_cents)->toBe(200)
        ->and(LedgerEntry::query()->whereIn('idempotency_key', [
            'integrity-over-release', 'integrity-over-settle', 'integrity-zero-release',
        ])->count())->toBe(0);
});

test('settling or releasing the same withdrawal key twice is idempotent', function () {
    [$user] = integrityWithdrawal();
    $ledger = app(WalletLedger::class);

    $ledger->settleReserve($user, 200, 'integrity-settle-once', 'paid');
    $ledger->settleReserve($user, 200, 'integrity-settle-once', 'paid');

    expect(integrityWallet($user)->reserved_cents)->toBe(0);
});

test('earnings totals do not count withdrawal reserve, release or payout as income', function () {
    [$rejectedUser, $rejected] = integrityWithdrawal();
    [$paidUser, $paid] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();
    $people = app(PeopleAccountService::class);

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $rejected));
    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $paid));
    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $paid), ['external_reference' => 'tx']);

    $rejectedSummary = $people->walletSummary($rejectedUser);
    $rejectedMonth = $people->monthlyEarnings($rejectedUser)['current'];
    $paidSummary = $people->walletSummary($paidUser);
    $paidMonth = $people->monthlyEarnings($paidUser)['current'];

    expect($rejectedSummary['lifetime_credited_cents'])->toBe(500)
        ->and($rejectedMonth['credited_cents'])->toBe(500)
        ->and($rejectedMonth['debited_cents'])->toBe(0)
        ->and($rejectedMonth['net_cents'])->toBe(500)
        ->and($paidSummary['lifetime_credited_cents'])->toBe(500)
        ->and($paidMonth['credited_cents'])->toBe(500)
        ->and($paidMonth['debited_cents'])->toBe(0)
        ->and($paidMonth['net_cents'])->toBe(300);
});

test('the admin withdrawals list is filtered by status on the server', function () {
    [, $rejected] = integrityWithdrawal();
    integrityWithdrawal();
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $rejected));

    $this->actingAs($admin)
        ->get(route('admin.withdrawals', ['status' => 'rejected']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/withdrawals')
            ->has('requests.data', 1)
            ->where('requests.data.0.status', 'rejected')
            ->where('stats.pending', 1)
            ->where('stats.rejected', 1));
});

test('the withdrawal request form is throttled', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->actingAs($user)->post(route('withdrawals.store'), [
            'amount_cents' => 100,
            'destination_label' => 'PayPal label',
        ]);
    }

    $this->actingAs($user)->post(route('withdrawals.store'), [
        'amount_cents' => 100,
        'destination_label' => 'PayPal label',
    ])->assertStatus(429);
});

test('wallets:reconcile passes for consistent wallets and flags every kind of mismatch', function () {
    [$user, $withdrawal] = integrityWithdrawal();
    $admin = User::factory()->administrator()->create();
    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $withdrawal));

    $this->artisan('wallets:reconcile')->assertExitCode(0);

    // A leftover request from before the atomic-create fix: pending, but nothing was ever reserved for it.
    WithdrawalRequest::query()->create([
        'user_id' => $user->id,
        'amount_cents' => 900,
        'status' => 'pending',
        'destination_label' => 'ghost',
    ]);
    $this->artisan('wallets:reconcile')->expectsOutputToContain('open withdrawal requests total 1100')->assertExitCode(1);

    WithdrawalRequest::query()->where('destination_label', 'ghost')->delete();
    Wallet::query()->where('user_id', $user->id)->update(['available_cents' => 999]);
    $this->artisan('wallets:reconcile')->expectsOutputToContain('the ledger sums to 300')->assertExitCode(1);

    Wallet::query()->where('user_id', $user->id)->update(['available_cents' => 300, 'reserved_cents' => -5]);
    $this->artisan('wallets:reconcile')->expectsOutputToContain('reserved_cents is negative')->assertExitCode(1);
});

test('a legacy request with no reserved money cannot be approved or paid and is closed without a refund', function () {
    $user = User::factory()->create();
    $admin = User::factory()->administrator()->create();
    app(WalletLedger::class)->post($user, 500, 'test_credit', 'integrity-ghost-credit', 'Internal test credit.');

    $ghost = WithdrawalRequest::query()->create([
        'user_id' => $user->id,
        'amount_cents' => 900,
        'status' => 'pending',
        'destination_label' => 'ghost',
    ]);

    $this->actingAs($admin)->post(route('admin.withdrawals.approve', $ghost))->assertStatus(422);

    $this->actingAs($admin)->post(route('admin.withdrawals.reject', $ghost))->assertRedirect();

    $wallet = integrityWallet($user);

    expect($ghost->refresh()->status)->toBe('rejected')
        ->and($wallet->available_cents)->toBe(500)
        ->and($wallet->reserved_cents)->toBe(0);
});

test('a legacy approved request with no reserved money cannot be marked paid', function () {
    $user = User::factory()->create();
    $admin = User::factory()->administrator()->create();
    app(WalletLedger::class)->post($user, 500, 'test_credit', 'integrity-ghost-credit-2', 'Internal test credit.');

    $ghost = WithdrawalRequest::query()->create([
        'user_id' => $user->id,
        'amount_cents' => 900,
        'status' => 'approved',
        'destination_label' => 'ghost',
    ]);

    $this->actingAs($admin)->post(route('admin.withdrawals.paid', $ghost), ['external_reference' => 'tx'])->assertStatus(422);

    expect($ghost->refresh()->status)->toBe('approved')
        ->and(integrityWallet($user)->available_cents)->toBe(500);
});
