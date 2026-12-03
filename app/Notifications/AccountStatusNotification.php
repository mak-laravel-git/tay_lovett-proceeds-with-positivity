<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * A moderation decision about the account: banned, suspended, or access restored.
 */
class AccountStatusNotification extends TransactionalNotification
{
    public const BANNED = 'banned';

    public const SUSPENDED = 'suspended';

    public const RESTORED = 'restored';

    public function __construct(
        public string $kind,
        public ?string $reason = null,
        public ?string $until = null,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');

        $subject = match ($this->kind) {
            self::BANNED => "Your {$site} account was banned",
            self::SUSPENDED => "Your {$site} account was suspended",
            default => "Your {$site} account access was restored",
        };

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.account-status', [
                'site' => $site,
                'kind' => $this->kind,
                'reason' => $this->reason,
                'until' => $this->until,
                'loginUrl' => route('login'),
            ]);
    }
}
