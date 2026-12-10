<?php

namespace App\Providers;

use App\Services\Guest\GuestSession;
use App\Services\Mail\Contracts\MailGateway;
use App\Services\Mail\LogGateway;
use App\Services\Mail\MailgunGateway;
use App\Services\Mail\MailService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Container\Container;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Mailgun\HttpClient\HttpClientConfigurator;
use Mailgun\Mailgun;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MailGateway::class, function (Container $app): MailGateway {
            if (! $app->make(MailService::class)->isLive()) {
                return new LogGateway;
            }

            $config = (array) config('services.mailgun');
            $configurator = (new HttpClientConfigurator)
                ->setApiKey((string) $config['secret'])
                ->setEndpoint((string) $config['endpoint'])
                ->setHttpClient(new Psr18Client(HttpClient::create(['timeout' => (float) $config['timeout']])));

            return new MailgunGateway(
                new Mailgun($configurator),
                (string) $config['domain'],
                (string) config('mail.from.address'),
                (string) config('mail.from.name'),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGuestSessions();
        $this->configureMaintenanceMode();
        $this->configureMailRateLimit();
        $this->configureDevQueueWorker();
    }

    /**
     * Signing in ends guest mode. Without this the guest values would stay in the session of the account that
     * just logged in.
     */
    protected function configureGuestSessions(): void
    {
        Event::listen(Login::class, fn () => app(GuestSession::class)->end());
    }

    /**
     * `php artisan dev` starts a queue worker that only reads the "default" queue, so every email (queued on
     * "mail-high" and "mail") would wait forever. Replace it with one that reads the mail queues first.
     */
    protected function configureDevQueueWorker(): void
    {
        DevCommands::artisan('queue:listen --queue=mail-high,mail,default --tries=1 --timeout=0', 'queue');
    }

    /**
     * One shared budget of Mailgun API requests per minute, whichever worker sends them.
     */
    protected function configureMailRateLimit(): void
    {
        RateLimiter::for('mailgun', fn (): Limit => Limit::perMinute(max(1, (int) config('services.mailgun.requests_per_minute')))->by('mailgun'));
    }

    /**
     * Administrators and the authentication pages stay reachable while the site is in maintenance mode, so an
     * administrator never has to know the bypass secret just to sign in and turn maintenance mode back off.
     * Everything else still requires either the secret URL or its bypass cookie, exactly like a normal
     * `php artisan down`.
     */
    protected function configureMaintenanceMode(): void
    {
        PreventRequestsDuringMaintenance::except([
            'admin', 'admin/*',
            'login', 'logout',
            'two-factor-challenge', 'confirm-access/*', 'user/confirm-password',
            'up',
            // Provider confirmations are retried for a limited time; a missed one would lose a reward.
            'api/webhooks/*',
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Social crawlers need absolute https share/OG URLs when the site is served over https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
