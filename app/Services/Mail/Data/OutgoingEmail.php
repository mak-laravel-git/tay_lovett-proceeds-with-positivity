<?php

namespace App\Services\Mail\Data;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Everything MailService needs to send one email to one or many people.
 *
 * `$to` accepts a single address, a list of addresses, or an address => variables map. Variables fill the
 * `%recipient.name%` style placeholders Mailgun replaces per recipient, so nobody sees anybody else's address.
 */
final readonly class OutgoingEmail
{
    /**
     * @param  string|array<array-key, string|array<string, scalar|null>>  $to
     * @param  list<Attachment>  $attachments
     * @param  list<string>  $tags  Mailgun tags, handy for filtering in the Mailgun dashboard.
     * @param  DateTimeInterface|null  $sendBefore  A queued email is dropped instead of sent after this moment (one-time codes).
     */
    public function __construct(
        public string|array $to,
        public string $subject,
        public string $html,
        public ?string $text = null,
        public array $attachments = [],
        public MailPriority $priority = MailPriority::Bulk,
        public ?string $fromAddress = null,
        public ?string $fromName = null,
        public ?string $replyTo = null,
        public array $tags = [],
        public ?DateTimeInterface $sendBefore = null,
    ) {}

    /**
     * Validated, lower-cased, de-duplicated recipients as address => variables.
     *
     * @return array<string, array<string, scalar|null>>
     */
    public function recipients(): array
    {
        $recipients = [];

        foreach ((array) $this->to as $key => $value) {
            [$address, $variables] = is_int($key) ? [$value, []] : [$key, $value];

            if (! is_string($address) || ! is_array($variables) && $variables !== []) {
                throw new InvalidArgumentException('Each recipient must be an address, or an address mapped to an array of variables.');
            }

            $address = strtolower(trim($address));

            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException("[{$address}] is not a valid email address.");
            }

            $recipients[$address] = (array) $variables;
        }

        if ($recipients === []) {
            throw new InvalidArgumentException('An email needs at least one recipient.');
        }

        return $recipients;
    }

    /**
     * The same email for a different set of recipients (one chunk of a bulk send).
     *
     * @param  array<string, array<string, scalar|null>>  $recipients
     */
    public function forRecipients(array $recipients): self
    {
        return new self(
            to: $recipients,
            subject: $this->subject,
            html: $this->html,
            text: $this->text,
            attachments: $this->attachments,
            priority: $this->priority,
            fromAddress: $this->fromAddress,
            fromName: $this->fromName,
            replyTo: $this->replyTo,
            tags: $this->tags,
            sendBefore: $this->sendBefore,
        );
    }

    /**
     * Reject anything that could inject extra headers or an empty message.
     */
    public function assertValid(): void
    {
        foreach (['subject' => $this->subject, 'from name' => $this->fromName, 'from address' => $this->fromAddress, 'reply-to' => $this->replyTo] as $label => $value) {
            if ($value !== null && preg_match('/[\r\n]/', $value) === 1) {
                throw new InvalidArgumentException("The {$label} may not contain line breaks.");
            }
        }

        if (trim($this->subject) === '') {
            throw new InvalidArgumentException('An email needs a subject.');
        }

        if (trim($this->html) === '' && trim((string) $this->text) === '') {
            throw new InvalidArgumentException('An email needs an html or text body.');
        }

        foreach (array_filter([$this->fromAddress, $this->replyTo]) as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException("[{$address}] is not a valid email address.");
            }
        }
    }
}
