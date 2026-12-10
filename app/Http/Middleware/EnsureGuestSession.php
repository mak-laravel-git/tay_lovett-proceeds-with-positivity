<?php

namespace App\Http\Middleware;

use App\Services\Guest\GuestSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only a guest through. A signed-in user has their own pages; anyone else has to start a guest session or log in.
 */
class EnsureGuestSession
{
    public function __construct(private readonly GuestSession $guest) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            abort_if($request->expectsJson(), 403, 'Signed-in users create quotes in Quote Studio.');

            return redirect()->route('studio');
        }

        if (! $this->guest->active()) {
            abort_if($request->expectsJson(), 403, 'Your guest session has ended. Log in or continue as a guest again.');

            return redirect()->route('login');
        }

        return $next($request);
    }
}
