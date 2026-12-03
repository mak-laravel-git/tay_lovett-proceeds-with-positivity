<?php

use App\Jobs\SendMailgunEmailJob;
use App\Services\Mail\Contracts\MailGateway;
use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\Exceptions\MailDeliveryException;
use Illuminate\Contracts\Queue\Job;

function mail_job(?DateTimeInterface $sendBefore = null): SendMailgunEmailJob
{
    return new SendMailgunEmailJob(new OutgoingEmail(to: 'a@example.com', subject: 'Hi', html: '<p>x</p>', sendBefore: $sendBefore), 'ref-1');
}

function gateway_that(Closure $send): MailGateway
{
    return new class($send) implements MailGateway
    {
        public int $calls = 0;

        public function __construct(private Closure $send) {}

        public function send(OutgoingEmail $email): ?string
        {
            $this->calls++;

            return ($this->send)($email);
        }
    };
}

it('hands the email to the gateway', function (): void {
    $gateway = gateway_that(fn (): string => '<id@mg>');

    mail_job()->handle($gateway);

    expect($gateway->calls)->toBe(1);
});

it('does not send the same email twice when the queue hands it out again after a crash', function (): void {
    $gateway = gateway_that(fn (): string => '<id@mg>');
    $job = mail_job();

    $job->handle($gateway);
    $job->handle($gateway);

    expect($gateway->calls)->toBe(1);
});

it('does not mark an email as sent when Mailgun refused it', function (): void {
    $job = mail_job();

    expect(fn () => $job->handle(gateway_that(fn () => throw MailDeliveryException::retryable('down', 503))))
        ->toThrow(MailDeliveryException::class);

    $gateway = gateway_that(fn (): string => '<id@mg>');
    $job->handle($gateway);

    expect($gateway->calls)->toBe(1);
});

it('drops an email that expired while it waited', function (): void {
    $gateway = gateway_that(fn (): string => 'x');

    mail_job(now()->subMinute())->handle($gateway);

    expect($gateway->calls)->toBe(0);
});

it('gives up at once on a failure that retrying cannot fix', function (): void {
    $queueJob = Mockery::mock(Job::class);
    $queueJob->shouldReceive('fail')->once();

    $job = mail_job();
    $job->setJob($queueJob);

    $job->handle(gateway_that(fn () => throw MailDeliveryException::permanent('Your credentials are incorrect.', 401)));
});

it('goes back on the queue when Mailgun asks to slow down', function (): void {
    $queueJob = Mockery::mock(Job::class);
    $queueJob->shouldReceive('release')->once()->with(42);
    $queueJob->shouldReceive('fail')->never();

    $job = mail_job();
    $job->setJob($queueJob);

    $job->handle(gateway_that(fn () => throw MailDeliveryException::rateLimited(42)));
});

it('rethrows a temporary failure so the worker retries it with backoff', function (): void {
    $job = mail_job();

    expect(fn () => $job->handle(gateway_that(fn () => throw MailDeliveryException::retryable('Mailgun is down', 503))))
        ->toThrow(MailDeliveryException::class);

    expect($job->backoff())->toBe([10, 60, 300, 900])
        ->and($job->tries)->toBe(0)
        ->and($job->maxExceptions)->toBe(5);
});

it('keeps retrying a code only until it expires', function (): void {
    $expires = now()->addMinutes(10);

    expect(mail_job($expires)->retryUntil())->toEqual($expires);
});
