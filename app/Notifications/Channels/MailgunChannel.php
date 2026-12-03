<?php

namespace App\Notifications\Channels;

use App\Notifications\Contracts\SendsThroughMailgun;
use App\Services\Mail\Data\MailPriority;
use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\MailService;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Lets a Notification use the queued Mailgun service: `via()` returns this class and `toMail()` builds the
 * message as usual. While Mailgun is not configured the notification goes through Laravel's normal mail channel,
 * so local development and tests keep working with the log/SMTP mailer.
 */
class MailgunChannel
{
    public function __construct(
        private readonly MailService $mail,
        private readonly MailChannel $fallback,
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $this->mail->isLive()) {
            $this->fallback->send($notifiable, $notification);

            return;
        }

        $to = $notifiable->routeNotificationFor('mail', $notification);

        if (blank($to)) {
            return;
        }

        /** @var MailMessage $message */
        $message = $notification->toMail($notifiable);
        $html = (string) $message->render();
        $options = $notification instanceof SendsThroughMailgun ? $notification : null;

        $this->mail->send(new OutgoingEmail(
            to: is_array($to) ? $to : (string) $to,
            subject: $message->subject ?: Str::headline(class_basename($notification)),
            html: $html,
            priority: $options?->mailPriority() ?? MailPriority::Transactional,
            sendBefore: $options?->sendBefore(),
        ));
    }
}
