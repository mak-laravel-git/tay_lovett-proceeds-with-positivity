<?php

use App\Jobs\SendMailgunEmailJob;
use App\Services\Mail\Data\Attachment;
use App\Services\Mail\Data\MailPriority;
use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\MailService;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function mail_html(): string
{
    return '<p>Hello <a href="https://example.com/verify?token=1">verify</a></p>';
}

it('queues one email on the bulk queue by default', function (): void {
    Queue::fake();

    $reference = app(MailService::class)->send(new OutgoingEmail(to: 'Ada@Example.com', subject: 'Hi', html: mail_html()));

    Queue::assertPushedOn('mail', SendMailgunEmailJob::class, fn (SendMailgunEmailJob $job): bool => $job->reference === $reference
        && array_keys($job->email->recipients()) === ['ada@example.com']);
});

it('puts transactional email on the high priority queue', function (): void {
    Queue::fake();

    app(MailService::class)->send(new OutgoingEmail(
        to: 'a@example.com', subject: 'Code', html: mail_html(), priority: MailPriority::Transactional,
    ));

    Queue::assertPushedOn('mail-high', SendMailgunEmailJob::class);
});

it('waits for the database transaction before the email may leave', function (): void {
    expect((new SendMailgunEmailJob(new OutgoingEmail(to: 'a@example.com', subject: 'x', html: 'x'), 'ref'))->afterCommit)->toBeTrue();
});

it('splits a large send into batches of at most 1000 recipients', function (): void {
    Bus::fake();

    $recipients = [];

    foreach (range(1, 2500) as $number) {
        $recipients["user{$number}@example.com"] = ['name' => "User {$number}"];
    }

    app(MailService::class)->send(new OutgoingEmail(to: $recipients, subject: 'News', html: '<p>Hi %recipient.name%</p>'));

    Bus::assertBatched(function (PendingBatch $batch): bool {
        $sizes = $batch->jobs->map(fn (SendMailgunEmailJob $job): int => count($job->email->recipients()))->all();

        return $sizes === [1000, 1000, 500] && $batch->queue() === 'mail' && $batch->allowsFailures();
    });
});

it('removes duplicate recipients and lower-cases them', function (): void {
    $email = new OutgoingEmail(to: ['A@x.com', 'a@x.com ', 'b@x.com'], subject: 'x', html: 'x');

    expect(array_keys($email->recipients()))->toBe(['a@x.com', 'b@x.com']);
});

it('rejects emails that can never be sent', function (array $arguments): void {
    Queue::fake();

    expect(fn () => app(MailService::class)->send(new OutgoingEmail(...$arguments)))
        ->toThrow(InvalidArgumentException::class);

    Queue::assertNothingPushed();
})->with([
    'bad address' => [['to' => 'not-an-address', 'subject' => 'x', 'html' => 'x']],
    'no recipient' => [['to' => [], 'subject' => 'x', 'html' => 'x']],
    'header injection' => [['to' => 'a@x.com', 'subject' => "x\r\nBcc: evil@x.com", 'html' => 'x']],
    'empty body' => [['to' => 'a@x.com', 'subject' => 'x', 'html' => ' ']],
]);

it('checks attachments before anything is queued', function (): void {
    Queue::fake();
    Storage::fake('local');
    Storage::disk('local')->put('reports/jan.pdf', 'pdf-bytes');

    app(MailService::class)->send(new OutgoingEmail(
        to: 'a@example.com', subject: 'Report', html: 'x',
        attachments: [Attachment::fromStorage('local', 'reports/jan.pdf', 'January.pdf')],
    ));

    Queue::assertPushed(SendMailgunEmailJob::class, 1);

    expect(fn () => app(MailService::class)->send(new OutgoingEmail(
        to: 'a@example.com', subject: 'Report', html: 'x',
        attachments: [Attachment::fromStorage('local', 'reports/missing.pdf')],
    )))->toThrow(InvalidArgumentException::class, 'does not exist');
});

it('refuses a message over the 25 MB limit', function (): void {
    Queue::fake();
    Storage::fake('local');
    Storage::disk('local')->put('big.bin', str_repeat('a', MailService::MAX_MESSAGE_BYTES));

    expect(fn () => app(MailService::class)->send(new OutgoingEmail(
        to: 'a@example.com', subject: 'Big', html: 'x',
        attachments: [Attachment::fromStorage('local', 'big.bin')],
    )))->toThrow(InvalidArgumentException::class, '25 MB');

    Queue::assertNothingPushed();
});

it('only goes live when both the domain and the key are set', function (): void {
    config(['services.mailgun.domain' => 'mg.example.com', 'services.mailgun.secret' => null]);
    expect(app(MailService::class)->isLive())->toBeFalse();

    config(['services.mailgun.secret' => 'key-123']);
    expect(app(MailService::class)->isLive())->toBeTrue();
});
