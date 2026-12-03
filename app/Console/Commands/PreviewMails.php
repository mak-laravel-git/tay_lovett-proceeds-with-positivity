<?php

namespace App\Console\Commands;

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Notifications\AccountStatusNotification;
use App\Notifications\EmailChangedNotification;
use App\Notifications\OtpCodeNotification;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\TransactionalNotification;
use App\Notifications\WelcomeNotification;
use App\Notifications\WithdrawalStatusNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('mail:preview {--path= : Folder to write the HTML files to (default: storage/app/mail-previews)}')]
#[Description('Render every email template with sample data into HTML files you can open in a browser')]
class PreviewMails extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $directory = (string) ($this->option('path') ?: storage_path('app/mail-previews'));
        File::ensureDirectoryExists($directory);

        $user = new User(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

        foreach ($this->samples() as $name => $notification) {
            $message = $notification->toMail($user);
            $file = $directory.DIRECTORY_SEPARATOR.$name.'.html';

            File::put($file, (string) $message->render());
            $this->line("{$name}: {$message->subject}");
        }

        $this->info("Written to {$directory}. Open the .html files in a browser, and narrow the window to see the mobile layout.");

        return self::SUCCESS;
    }

    /**
     * @return array<string, TransactionalNotification>
     */
    private function samples(): array
    {
        $withdrawal = fn (string $status): WithdrawalRequest => tap(new WithdrawalRequest([
            'amount_cents' => 2500,
            'destination_label' => 'PayPal: ada@example.com',
            'status' => $status,
            'external_reference' => $status === 'paid' ? 'PAYID-8X21L' : null,
            'rejection_reason' => $status === 'rejected' ? 'The payout destination could not be verified.' : null,
            'paid_at' => $status === 'paid' ? now() : null,
        ]), function (WithdrawalRequest $request): void {
            $request->id = 1042;
            $request->created_at = now()->subDay();
        });

        return [
            'otp-email-verification' => new OtpCodeNotification('482915', OtpPurpose::EmailVerification, 10),
            'otp-password-reset' => new OtpCodeNotification('730264', OtpPurpose::PasswordReset, 10),
            'otp-email-change' => new OtpCodeNotification('915507', OtpPurpose::EmailChange, 10),
            'welcome' => new WelcomeNotification,
            'password-changed' => PasswordChangedNotification::now('203.0.113.42'),
            'email-changed' => new EmailChangedNotification('ada.new@example.com', '203.0.113.42'),
            'withdrawal-requested' => new WithdrawalStatusNotification($withdrawal('pending')),
            'withdrawal-approved' => new WithdrawalStatusNotification($withdrawal('approved')),
            'withdrawal-paid' => new WithdrawalStatusNotification($withdrawal('paid')),
            'withdrawal-rejected' => new WithdrawalStatusNotification($withdrawal('rejected')),
            'account-banned' => new AccountStatusNotification(AccountStatusNotification::BANNED, 'Repeated fake survey completions.'),
            'account-suspended' => new AccountStatusNotification(AccountStatusNotification::SUSPENDED, 'Unusual activity under review.', now()->addDays(7)->format('M j, Y')),
            'account-restored' => new AccountStatusNotification(AccountStatusNotification::RESTORED),
        ];
    }
}
