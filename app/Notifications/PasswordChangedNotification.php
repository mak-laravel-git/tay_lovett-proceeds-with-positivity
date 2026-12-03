<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * A security alert: the password of the account was changed (reset or changed in settings).
 */
class PasswordChangedNotification extends TransactionalNotification
{
    public function __construct(
        public ?string $ipAddress = null,
        public ?string $changedAt = null,
    ) {}

    public static function now(?string $ip): self
    {
        return new self($ip, now()->format('M j, Y \a\t H:i T'));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');

        return (new MailMessage)
            ->subject("Your {$site} password was changed")
            ->view('emails.password-changed', [
                'site' => $site,
                'ipAddress' => $this->ipAddress,
                'changedAt' => $this->changedAt,
                'resetUrl' => route('password.request'),
            ]);
    }
}
