<?php

namespace App\Notifications\Contracts;

use App\Services\Mail\Data\MailPriority;
use DateTimeInterface;

/**
 * Optional extras for a notification that goes out through MailgunChannel.
 */
interface SendsThroughMailgun
{
    public function mailPriority(): MailPriority;

    /**
     * After this moment the queued email is dropped instead of sent late. Null means no limit.
     */
    public function sendBefore(): ?DateTimeInterface;
}
