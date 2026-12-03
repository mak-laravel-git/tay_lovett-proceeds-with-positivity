<?php

namespace App\Services\Mail\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A send that did not go through, already sorted for the queue: retry it, or give up now.
 */
final class MailDeliveryException extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly bool $retryable,
        public readonly ?int $retryAfter = null,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Network trouble, a Mailgun 5xx, or a temporary refusal: trying again later can work.
     */
    public static function retryable(string $message, ?int $status = null, ?Throwable $previous = null): self
    {
        return new self($message, true, null, $status, $previous);
    }

    /**
     * Mailgun asked us to slow down. Not a failure: the job goes back to the queue for `$seconds`.
     */
    public static function rateLimited(int $seconds, ?Throwable $previous = null): self
    {
        return new self('Mailgun rate limit reached.', true, max(1, $seconds), 429, $previous);
    }

    /**
     * A wrong key or domain, an invalid address, an oversized message: retrying cannot help.
     */
    public static function permanent(string $message, ?int $status = null, ?Throwable $previous = null): self
    {
        return new self($message, false, null, $status, $previous);
    }
}
