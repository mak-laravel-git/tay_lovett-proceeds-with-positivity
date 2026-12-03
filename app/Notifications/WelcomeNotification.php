<?php

namespace App\Notifications;

use App\Http\Responses\RoleHomeResponse;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Sent once, right after a new member verifies their email address.
 */
class WelcomeNotification extends TransactionalNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');

        return (new MailMessage)
            ->subject("Welcome to {$site}")
            ->view('emails.welcome', [
                'site' => $site,
                'firstName' => $notifiable instanceof User ? Str::before(trim($notifiable->name), ' ') : '',
                'url' => url(RoleHomeResponse::homeFor($notifiable instanceof User ? $notifiable : null)),
                'walletUrl' => route('wallet'),
            ]);
    }
}
