<?php

namespace App\Notifications;

use App\Notifications\Channels\MailgunChannel;
use App\Notifications\Contracts\SendsThroughMailgun;
use App\Services\Mail\Data\MailPriority;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for the account emails: sent through the queued Mailgun service on the high priority queue, with no
 * expiry unless a subclass sets one.
 */
abstract class TransactionalNotification extends Notification implements SendsThroughMailgun
{
    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [MailgunChannel::class];
    }

    public function mailPriority(): MailPriority
    {
        return MailPriority::Transactional;
    }

    public function sendBefore(): ?DateTimeInterface
    {
        return null;
    }

    abstract public function toMail(object $notifiable): MailMessage;
}
