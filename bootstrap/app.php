<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureGuestSession;
use App\Http\Middleware\EnsureUserIsAdministrator;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Responses\RoleHomeResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Coolify's proxy: honor X-Forwarded-* so generated og:image/canonical URLs are https.
        $middleware->trustProxies(at: '*');
        // The home page is public now, so a signed-in user who opens /login is sent to their own home instead.
        $middleware->redirectUsersTo(fn (Request $request): string => RoleHomeResponse::homeFor($request->user()));
        $middleware->encryptCookies(except: ['sidebar_state']);
        $middleware->alias([
            'administrator' => EnsureUserIsAdministrator::class,
            'account.active' => EnsureAccountIsActive::class,
            'guest.session' => EnsureGuestSession::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
