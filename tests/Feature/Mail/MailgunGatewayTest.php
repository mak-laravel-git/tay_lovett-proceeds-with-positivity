<?php

use App\Services\Mail\Data\Attachment;
use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\Exceptions\MailDeliveryException;
use App\Services\Mail\MailgunGateway;
use Illuminate\Support\Facades\Storage;
use Mailgun\Api\Message;
use Mailgun\Exception\HttpClientException;
use Mailgun\Exception\HttpServerException;
use Mailgun\Mailgun;
use Mailgun\Message\Exceptions\RuntimeException as MailgunRuntimeException;
use Mailgun\Model\Message\SendResponse;
use Nyholm\Psr7\Response;

function gateway_with(?Closure $send = null, ?array &$captured = null): MailgunGateway
{
    $messages = Mockery::mock(Message::class);
    $messages->shouldReceive('send')->andReturnUsing(function (string $domain, array $parameters) use ($send, &$captured) {
        $captured = ['domain' => $domain, 'parameters' => $parameters];

        return $send ? $send() : SendResponse::create(['id' => '<20260101@mg.example.com>', 'message' => 'Queued. Thank you.']);
    });

    $client = Mockery::mock(Mailgun::class);
    $client->shouldReceive('messages')->andReturn($messages);

    return new MailgunGateway($client, 'mg.example.com', 'hello@example.com', 'Positivity');
}

/**
 * The SDK wraps every failure like this.
 */
function sdk_failure(Throwable $cause): MailgunRuntimeException
{
    return new MailgunRuntimeException($cause->getMessage(), 0, $cause);
}

it('sends one recipient without recipient variables', function (): void {
    $gateway = gateway_with(captured: $captured);

    $id = $gateway->send(new OutgoingEmail(to: 'ada@example.com', subject: 'Hello', html: '<p>Hi <a href="https://example.com/go">there</a></p>', replyTo: 'support@example.com', tags: ['welcome']));

    expect($id)->toBe('<20260101@mg.example.com>')
        ->and($captured['domain'])->toBe('mg.example.com')
        ->and($captured['parameters'])->toMatchArray([
            'from' => 'Positivity <hello@example.com>',
            'to' => ['ada@example.com'],
            'subject' => 'Hello',
            'h:Reply-To' => 'support@example.com',
            'o:tag' => ['welcome'],
        ])
        ->and($captured['parameters']['text'])->toContain('there (https://example.com/go)')
        ->and($captured['parameters'])->not->toHaveKey('recipient-variables');
});

it('gives every recipient their own copy through recipient variables', function (): void {
    $gateway = gateway_with(captured: $captured);

    $gateway->send(new OutgoingEmail(
        to: ['a@example.com' => ['name' => 'Ann'], 'b@example.com' => []],
        subject: 'News', html: '<p>Hi %recipient.name%</p>',
    ));

    expect($captured['parameters']['to'])->toBe(['a@example.com', 'b@example.com'])
        ->and(json_decode($captured['parameters']['recipient-variables'], true))->toBe([
            'a@example.com' => ['name' => 'Ann', 'email' => 'a@example.com'],
            'b@example.com' => ['email' => 'b@example.com'],
        ]);
});

it('attaches files read from a storage disk', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('reports/jan.pdf', 'pdf-bytes');
    $gateway = gateway_with(captured: $captured);

    $gateway->send(new OutgoingEmail(
        to: 'a@example.com', subject: 'Report', html: 'x',
        attachments: [Attachment::fromStorage('local', 'reports/jan.pdf', 'Jan "report".pdf')],
    ));

    expect($captured['parameters']['attachment'])->toHaveCount(1)
        ->and($captured['parameters']['attachment'][0]['filename'])->toBe('Jan _report_.pdf')
        ->and(file_get_contents($captured['parameters']['attachment'][0]['filePath']))->toBe('pdf-bytes');
});

it('sorts Mailgun failures into retry or give up', function (Throwable $cause, bool $retryable, ?int $retryAfter): void {
    $gateway = gateway_with(fn () => throw sdk_failure($cause));

    try {
        $gateway->send(new OutgoingEmail(to: 'a@example.com', subject: 'x', html: 'x'));
        $this->fail('Expected a MailDeliveryException.');
    } catch (MailDeliveryException $exception) {
        expect($exception->retryable)->toBe($retryable)
            ->and($exception->retryAfter)->toBe($retryAfter);
    }
})->with([
    'wrong key (401)' => [fn () => HttpClientException::unauthorized(new Response(401)), false, null],
    'bad request (400)' => [fn () => HttpClientException::badRequest(new Response(400, [], 'invalid')), false, null],
    'wrong domain (404)' => [fn () => HttpClientException::notFound(new Response(404)), false, null],
    'too large (413)' => [fn () => HttpClientException::payloadTooLarge(new Response(413)), false, null],
    'rate limit (429)' => [fn () => HttpClientException::tooManyRequests(new Response(429, ['Retry-After' => '17'])), true, 17],
    'rate limit without header' => [fn () => HttpClientException::tooManyRequests(new Response(429)), true, 60],
    'request failed (402)' => [fn () => HttpClientException::requestFailed(new Response(402)), true, null],
    'server error (500)' => [fn () => HttpServerException::serverError(500), true, null],
    'network down' => [fn () => new RuntimeException('timeout'), true, null],
]);

it('does not retry an attachment that vanished before sending', function (): void {
    Storage::fake('local');
    $gateway = gateway_with();

    expect(fn () => $gateway->send(new OutgoingEmail(
        to: 'a@example.com', subject: 'x', html: 'x',
        attachments: [Attachment::fromStorage('local', 'gone.pdf')],
    )))->toThrow(function (MailDeliveryException $exception): void {
        expect($exception->retryable)->toBeFalse();
    });
});
