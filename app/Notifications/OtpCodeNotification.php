<?php

namespace App\Notifications;

use App\Enums\OtpPurpose;
use DateTimeInterface;
use Illuminate\Notifications\Messages\MailMessage;

class OtpCodeNotification extends TransactionalNotification
{
    public function __construct(
        public string $code,
        public OtpPurpose $purpose,
        public int $expiresInMinutes,
    ) {}

    /**
     * A code that has expired is useless, so a queued email is dropped rather than sent late.
     */
    public function sendBefore(): ?DateTimeInterface
    {
        return now()->addMinutes($this->expiresInMinutes);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');

        return (new MailMessage)
            ->subject("Your {$site} code: {$this->code}")
            ->view('emails.otp', [
                'site' => $site,
                'code' => $this->code,
                'purpose' => $this->purpose,
                'expiresInMinutes' => $this->expiresInMinutes,
            ]);
    }
}
