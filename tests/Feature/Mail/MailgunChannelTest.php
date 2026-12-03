<?php

use App\Enums\OtpPurpose;
use App\Jobs\SendMailgunEmailJob;
use App\Notifications\OtpCodeNotification;
use App\Support\HtmlToText;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

function send_otp(string $to = 'visitor@example.com'): void
{
    Notification::route('mail', $to)->notify(new OtpCodeNotification('123456', OtpPurpose::EmailVerification, 10));
}

it('queues the one-time code on the high priority queue when Mailgun is configured', function (): void {
    config(['services.mailgun.domain' => 'mg.example.com', 'services.mailgun.secret' => 'key-123']);
    Queue::fake();

    send_otp();

    Queue::assertPushedOn('mail-high', SendMailgunEmailJob::class, function (SendMailgunEmailJob $job): bool {
        return array_keys($job->email->recipients()) === ['visitor@example.com']
            && str_contains($job->email->subject, '123456')
            && str_contains($job->email->html, '123456')
            && $job->email->sendBefore !== null
            && $job->email->sendBefore->getTimestamp() > now()->addMinutes(9)->getTimestamp();
    });
});

it('falls back to the normal mailer while Mailgun is not configured', function (): void {
    config(['services.mailgun.domain' => null, 'services.mailgun.secret' => null, 'mail.default' => 'array']);
    Queue::fake();
    Mail::mailer('array');

    send_otp();

    Queue::assertNothingPushed();
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('renders the code email from the shared layout', function (): void {
    $html = (string) (new OtpCodeNotification('654321', OtpPurpose::PasswordReset, 15))->toMail((object) [])->render();

    expect($html)->toContain('654321')->toContain('15 minutes')->toContain('<html');
    expect(HtmlToText::convert($html))->toContain('654321');
});

it('turns html into readable text and keeps link targets', function (): void {
    $text = HtmlToText::convert('<style>p{color:red}</style><h1>Welcome</h1><p>Hi&nbsp;Ann,<br>click <a href="https://example.com/a?b=1&amp;c=2">here</a>.</p>');

    expect($text)->toBe("Welcome\nHi Ann,\nclick here (https://example.com/a?b=1&c=2).");
});
