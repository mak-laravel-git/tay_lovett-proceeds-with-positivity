<?php

namespace App\Jobs;

use App\Services\Mail\Contracts\MailGateway;
use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\Exceptions\MailDeliveryException;
use App\Support\Redactor;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\RateLimitedWithRedis;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one Mailgun API request: one email to one person, or one chunk (at most 1000) of a bulk send.
 *
 * It is retried for as long as the failure looks temporary. Releasing the job for a rate limit does not
 * count as an attempt that can exhaust it (`$tries = 0` with a time window), only real exceptions do
 * (`$maxExceptions`).
 */
class SendMailgunEmailJob implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 0;

    public int $maxExceptions = 5;

    public int $timeout = 60;

    public function __construct(
        public OutgoingEmail $email,
        public string $reference,
    ) {
        $this->onQueue($email->priority->queue());
        // Mail queued inside a database transaction must not leave before that transaction commits.
        $this->afterCommit();
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        $limiter = config('queue.default') === 'redis'
            ? new RateLimitedWithRedis('mailgun')
            : new RateLimited('mailgun');

        return [
            $limiter,
            // The same email is never handled by two workers at once, even if the queue hands it out twice.
            (new WithoutOverlapping($this->reference))->releaseAfter(30)->expireAfter(180),
        ];
    }

    /**
     * Keep retrying for a while, but a code that has expired is not worth sending late.
     */
    public function retryUntil(): \DateTimeInterface
    {
        return $this->email->sendBefore ?? now()->addHours(6);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(MailGateway $gateway): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        if ($this->email->sendBefore !== null && now()->greaterThan($this->email->sendBefore)) {
            Log::notice('Email dropped because it expired before it could be sent.', $this->context());

            return;
        }

        // Mailgun accepted this reference already but the worker died before the queue was told (crash, deploy,
        // lost lock): running it again would send a duplicate.
        if ($this->alreadySent()) {
            Log::notice('Email skipped because Mailgun already accepted it.', $this->context());

            return;
        }

        try {
            $messageId = $gateway->send($this->email);
        } catch (MailDeliveryException $exception) {
            if (! $exception->retryable) {
                $this->fail($exception);

                return;
            }

            if ($exception->retryAfter !== null) {
                $this->release($exception->retryAfter);

                return;
            }

            throw $exception;
        }

        $this->markSent();

        Log::info('Email handed to Mailgun.', $this->context(['message_id' => $messageId]));
    }

    private function sentKey(): string
    {
        return 'mail:sent:'.$this->reference;
    }

    /**
     * The marker is only a safety net: an unavailable cache must never stop mail from being sent.
     */
    private function alreadySent(): bool
    {
        try {
            return Cache::has($this->sentKey());
        } catch (Throwable) {
            return false;
        }
    }

    private function markSent(): void
    {
        try {
            Cache::put($this->sentKey(), true, now()->addDay());
        } catch (Throwable) {
            // Sent already; losing the marker only weakens the duplicate guard.
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Email could not be sent.', $this->context([
            'error' => $exception->getMessage(),
            'status' => $exception instanceof MailDeliveryException ? $exception->status : null,
        ]));
    }

    /**
     * Log context without addresses or the body.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function context(array $extra = []): array
    {
        return Redactor::context([
            'reference' => $this->reference,
            'subject' => $this->email->subject,
            'recipients' => count((array) $this->email->to),
            'priority' => $this->email->priority->value,
            ...$extra,
        ]);
    }
}
