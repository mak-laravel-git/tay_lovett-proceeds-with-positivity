<?php

namespace App\Console\Commands;

use App\Services\Mail\Data\MailPriority;
use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\MailService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('mail:test {to : Address to send the test email to} {--bulk : Use the bulk queue instead of the transactional one}')]
#[Description('Queue one test email through the Mailgun service (a queue worker must be running to send it)')]
class SendTestMail extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(MailService $mail): int
    {
        if (! $mail->isLive()) {
            $this->warn('MAILGUN_DOMAIN / MAILGUN_SECRET are not set: the email will only be written to the log.');
        }

        if (config('queue.default') === 'sync') {
            $this->warn('QUEUE_CONNECTION is "sync": the email is sent immediately, not queued.');
        }

        $site = (string) config('app.name');
        $priority = $this->option('bulk') ? MailPriority::Bulk : MailPriority::Transactional;

        try {
            $reference = $mail->send(new OutgoingEmail(
                to: (string) $this->argument('to'),
                subject: "Mailgun test from {$site}",
                html: view('emails.test', ['site' => $site])->render(),
                priority: $priority,
                tags: ['test'],
            ));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Queued on [{$priority->queue()}] as {$reference}.");
        $this->line('Start a worker with: php artisan queue:work --queue=mail-high,mail,default');

        return self::SUCCESS;
    }
}
