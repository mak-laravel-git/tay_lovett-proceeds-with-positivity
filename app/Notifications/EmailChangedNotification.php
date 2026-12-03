<?php

namespace App\Notifications;

use App\Support\MailBrand;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the OLD address after an account's email was changed, so a hijacked account cannot be quietly
 * moved to a new address without the real owner hearing about it.
 */
class EmailChangedNotification extends TransactionalNotification
{
    public function __construct(
        public string $newEmail,
        public ?string $ipAddress = null,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');

        return (new MailMessage)
            ->subject("The email address of your {$site} account was changed")
            ->view('emails.email-changed', [
                'site' => $site,
                'newEmail' => MailBrand::maskEmail($this->newEmail),
                'ipAddress' => $this->ipAddress,
                'changedAt' => now()->format('M j, Y \a\t H:i T'),
            ]);
    }
}
