<?php

namespace App\Services\Mail;

use App\Services\Mail\Contracts\MailGateway;
use App\Services\Mail\Data\OutgoingEmail;
use App\Services\Mail\Exceptions\MailDeliveryException;
use App\Support\HtmlToText;
use Mailgun\Exception\HttpClientException;
use Mailgun\Exception\HttpServerException;
use Mailgun\Mailgun;
use Mailgun\Model\Message\SendResponse;
use Throwable;

/**
 * The only class that talks to Mailgun. It turns an OutgoingEmail into one API call and sorts every
 * failure into "retry later" or "give up", because the SDK wraps every error in the same RuntimeException.
 */
class MailgunGateway implements MailGateway
{
    public function __construct(
        private readonly Mailgun $client,
        private readonly string $domain,
        private readonly string $defaultFromAddress,
        private readonly string $defaultFromName,
    ) {}

    public function send(OutgoingEmail $email): ?string
    {
        try {
            $parameters = $this->parameters($email);
        } catch (Throwable $exception) {
            // Unreadable attachment, bad address: building the request failed, so nothing was sent and nothing will fix it.
            throw MailDeliveryException::permanent($exception->getMessage(), null, $exception);
        }

        try {
            $response = $this->client->messages()->send($this->domain, $parameters);
        } catch (Throwable $exception) {
            throw $this->classify($exception);
        }

        return $response instanceof SendResponse ? $response->getId() : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(OutgoingEmail $email): array
    {
        $recipients = $email->recipients();

        $parameters = [
            'from' => $this->from($email),
            'to' => array_keys($recipients),
            'subject' => $email->subject,
            'html' => $email->html,
            'text' => $email->text ?? HtmlToText::convert($email->html),
        ];

        // With more than one recipient Mailgun sends each person their own copy only when it gets variables
        // for every address, which is also what hides the other addresses from each recipient.
        if (count($recipients) > 1 || array_filter($recipients) !== []) {
            $variables = [];

            foreach ($recipients as $address => $values) {
                $variables[$address] = $values + ['email' => $address];
            }

            $parameters['recipient-variables'] = json_encode($variables, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        if ($email->replyTo !== null) {
            $parameters['h:Reply-To'] = $email->replyTo;
        }

        if ($email->tags !== []) {
            $parameters['o:tag'] = array_slice(array_values($email->tags), 0, 3);
        }

        if ($email->attachments !== []) {
            $parameters['attachment'] = array_map(fn ($attachment): array => $attachment->forMailgun(), $email->attachments);
        }

        return $parameters;
    }

    private function from(OutgoingEmail $email): string
    {
        $address = $email->fromAddress ?? $this->defaultFromAddress;
        $name = trim(str_replace(['"', "\r", "\n"], '', $email->fromName ?? $this->defaultFromName));

        return $name === '' ? $address : "{$name} <{$address}>";
    }

    private function classify(Throwable $exception): MailDeliveryException
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof HttpClientException) {
                return $this->fromClientError($cause);
            }

            if ($cause instanceof HttpServerException) {
                return MailDeliveryException::retryable($cause->getMessage(), $cause->getCode() ?: null, $exception);
            }
        }

        // Anything else is the connection itself failing (timeout, DNS, TLS): worth another try.
        return MailDeliveryException::retryable('Could not reach Mailgun: '.$exception->getMessage(), null, $exception);
    }

    private function fromClientError(HttpClientException $exception): MailDeliveryException
    {
        $status = $exception->getResponseCode();

        return match (true) {
            $status === 429 => MailDeliveryException::rateLimited(
                (int) ($exception->getResponse()?->getHeaderLine('Retry-After') ?: 60),
                $exception,
            ),
            in_array($status, [402, 408], true) => MailDeliveryException::retryable($exception->getMessage(), $status, $exception),
            default => MailDeliveryException::permanent($exception->getMessage(), $status, $exception),
        };
    }
}
