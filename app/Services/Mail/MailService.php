<?php

namespace App\Services\Mail;

use App\Jobs\SendMailgunEmailJob;
use App\Services\Mail\Data\OutgoingEmail;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The one place the rest of the application sends email from:
 *
 *     app(MailService::class)->send(new OutgoingEmail(to: ..., subject: ..., html: view(...)->render()));
 *
 * Nothing is sent inside the request. The email is validated, split into Mailgun-sized chunks and put on the
 * queue; a worker sends it, with retries and a rate limit. The returned string identifies the send: the batch id
 * for a send that needed several chunks, otherwise a reference that also appears in the logs.
 */
class MailService
{
    /**
     * Mailgun accepts at most this many recipients in one API call.
     */
    public const MAX_RECIPIENTS_PER_REQUEST = 1000;

    /**
     * Mailgun rejects a message (attachments included) larger than 25 MB.
     */
    public const MAX_MESSAGE_BYTES = 25 * 1024 * 1024;

    /**
     * Validate and queue an email.
     *
     * @throws InvalidArgumentException when the email can never be sent, so the caller finds out immediately
     */
    public function send(OutgoingEmail $email): string
    {
        $email->assertValid();
        $recipients = $email->recipients();
        $this->assertAttachmentsFit($email);

        $reference = (string) Str::uuid();
        $chunks = array_chunk($recipients, self::MAX_RECIPIENTS_PER_REQUEST, true);

        if (count($chunks) === 1) {
            dispatch(new SendMailgunEmailJob($email->forRecipients($recipients), $reference));

            return $reference;
        }

        $jobs = [];

        foreach ($chunks as $index => $chunk) {
            $jobs[] = new SendMailgunEmailJob($email->forRecipients($chunk), "{$reference}-{$index}");
        }

        // One failed chunk must not stop the rest, and the batch gives progress and a way to cancel.
        return Bus::batch($jobs)
            ->name('mail: '.Str::limit($email->subject, 60))
            ->onQueue($email->priority->queue())
            ->allowFailures()
            ->dispatch()
            ->id;
    }

    /**
     * Whether emails really go to Mailgun. When false they are only logged (local development, CI).
     */
    public function isLive(): bool
    {
        return filled(config('services.mailgun.domain')) && filled(config('services.mailgun.secret'));
    }

    private function assertAttachmentsFit(OutgoingEmail $email): void
    {
        $bytes = strlen($email->html) + strlen((string) $email->text);

        foreach ($email->attachments as $attachment) {
            $bytes += $attachment->size();
        }

        if ($bytes > self::MAX_MESSAGE_BYTES) {
            throw new InvalidArgumentException('The email and its attachments are larger than Mailgun\'s 25 MB limit.');
        }
    }
}
