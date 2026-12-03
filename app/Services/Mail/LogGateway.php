<?php

namespace App\Services\Mail;

use App\Services\Mail\Contracts\MailGateway;
use App\Services\Mail\Data\OutgoingEmail;
use App\Support\Redactor;
use Illuminate\Support\Facades\Log;

/**
 * Stands in while Mailgun is not configured (local development, CI): the email is written to the log
 * instead of being sent, and addresses are counted, not printed.
 */
class LogGateway implements MailGateway
{
    public function send(OutgoingEmail $email): ?string
    {
        Log::info('Mailgun is not configured, email logged instead of sent.', Redactor::context([
            'subject' => $email->subject,
            'recipients' => count($email->recipients()),
            'attachments' => count($email->attachments),
            'priority' => $email->priority->value,
        ]));

        return null;
    }
}
