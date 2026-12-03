<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Tells the owner that the password changed after a "forgot password" reset.
 */
class SendPasswordChangedEmail
{
    public function handle(PasswordReset $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        rescue(fn () => $user->notify(PasswordChangedNotification::now(request()->ip())));
    }
}
