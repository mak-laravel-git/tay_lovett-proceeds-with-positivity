<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Auth\Events\Verified;

/**
 * Greets a new member once their email address is verified. A mail problem never blocks registration.
 */
class SendWelcomeEmail
{
    public function handle(Verified $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || $user->isAdministrator()) {
            return;
        }

        rescue(fn () => $user->notify(new WelcomeNotification));
    }
}
