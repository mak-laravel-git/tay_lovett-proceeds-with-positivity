<?php

use App\Ai\Agents\QuoteAgent;
use App\Models\AiGenerationLog;
use App\Models\LedgerEntry;
use App\Models\PointLedgerEntry;
use App\Models\Quote;
use App\Models\QuoteCategory;
use App\Models\QuoteWorkflow;
use App\Models\RewardedAdAttempt;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Services\Guest\GuestQuoteFlow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Support\WorkflowFixtures;

beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    $this->category = QuoteCategory::factory()->create();
});

function becomeGuest(): void
{
    test()->post(route('guest.start'))->assertRedirect(route('home'));
}

function guestStart(): TestResponse
{
    return test()->postJson(route('guest.workflow.store'), ['quote_category_id' => test()->category->id]);
}

function guestRunId(): string
{
    return (string) guestStart()->assertOk()->json('workflow.id');
}

function guestIssue(string $run): string
{
    return (string) test()->postJson(route('guest.workflow.ads.issue', $run))->assertOk()->json('ad.attempt_id');
}

function guestEvent(string $run, string $attempt, string $event): TestResponse
{
    return test()->postJson(route('guest.workflow.ads.event', [$run, $attempt]), ['event' => $event]);
}

/** Watch the current step's ad to the end, the way the page reports it. */
function guestWatch(string $run): void
{
    $attempt = guestIssue($run);
    guestEvent($run, $attempt, 'ready')->assertOk();
    guestEvent($run, $attempt, 'shown')->assertOk();
    test()->travel(6)->seconds();
    guestEvent($run, $attempt, 'granted')->assertOk();
    guestEvent($run, $attempt, 'closed')->assertOk();
}

/** One whole guest quote: ad, quote, ad. Returns the finished run as the page sees it. */
function guestQuote(): array
{
    $run = guestRunId();
    guestWatch($run);
    test()->postJson(route('guest.workflow.generate', $run))->assertOk();
    guestWatch($run);

    return test()->getJson(route('guest.workflow.show', $run))->assertOk()->json('workflow');
}

beforeEach(function () {
    WorkflowFixtures::aiRoute();
    WorkflowFixtures::rewardedAds();
});

/*
|--------------------------------------------------------------------------
| Getting in and out
|--------------------------------------------------------------------------
*/

test('the login page offers guest access and a guest session can be started and left', function () {
    $this->get(route('login'))->assertOk();

    $this->get(route('guest.studio'))->assertRedirect(route('login'));

    becomeGuest();

    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('guest', true)->where('auth.user', null));
    $this->get(route('guest.studio'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('guest/studio')
        ->where('remaining', GuestQuoteFlow::SESSION_LIMIT)
        ->where('workflow.active', null));

    $this->post(route('guest.leave'))->assertRedirect(route('home'));
    $this->get(route('guest.studio'))->assertRedirect(route('login'));
});

test('a signed-in user is not a guest and uses Quote Studio instead', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('guest.start'))->assertRedirect(route('home'));
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('guest', false));
    $this->get(route('guest.studio'))->assertRedirect(route('studio'));
    $this->postJson(route('guest.workflow.store'), ['quote_category_id' => $this->category->id])->assertForbidden();
});

test('a guest cannot open any page that needs an account', function (string $path) {
    becomeGuest();

    $this->get($path)->assertRedirect(route('login'));
})->with(['/feed', '/saved', '/studio', '/surveys', '/wallet', '/earnings', '/withdrawals', '/settings/profile', '/admin']);

test('a guest cannot use the signed-in quote flow or save a quote', function () {
    becomeGuest();
    $quote = Quote::factory()->published()->create();

    $this->postJson(route('studio.workflow.store'), ['quote_category_id' => $this->category->id])->assertUnauthorized();
    $this->post(route('quotes.save', $quote))->assertRedirect(route('login'));
    $this->post('/studio', ['quote_category_id' => $this->category->id])->assertRedirect(route('login'));
});

test('guest workflow endpoints need a guest session', function () {
    $this->postJson(route('guest.workflow.store'), ['quote_category_id' => $this->category->id])->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Creating a quote
|--------------------------------------------------------------------------
*/

test('a guest creates a quote through the ads and nothing is saved', function () {
    becomeGuest();
    $users = User::query()->count();

    $run = guestRunId();
    expect($this->getJson(route('guest.workflow.show', $run))->json('workflow.state'))->toBe('ad_before_survey');

    guestWatch($run);
    $this->getJson(route('guest.workflow.show', $run))->assertJsonPath('workflow.state', 'generate');

    $generated = $this->postJson(route('guest.workflow.generate', $run))->assertOk();
    $generated->assertJsonPath('workflow.state', 'ad_before_publish')->assertJsonPath('workflow.quote', null);
    // The text is not sent before the last ad is done.
    expect($generated->getContent())->not->toContain('Hope finds a way through.');

    guestWatch($run);
    $done = $this->getJson(route('guest.workflow.show', $run))->assertOk();
    $done->assertJsonPath('workflow.state', 'completed')
        ->assertJsonPath('workflow.guest', true)
        ->assertJsonPath('workflow.quote.text', 'Hope finds a way through.')
        ->assertJsonPath('workflow.quote.status', 'guest');

    // No account, quote, run, attempt or point exists for the guest.
    expect(User::query()->count())->toBe($users)
        ->and(Quote::query()->count())->toBe(0)
        ->and(QuoteWorkflow::query()->count())->toBe(0)
        ->and(RewardedAdAttempt::query()->count())->toBe(0)
        ->and(WorkflowEvent::query()->count())->toBe(0)
        ->and(PointLedgerEntry::query()->count())->toBe(0)
        ->and(LedgerEntry::query()->count())->toBe(0);

    // Only the cost of the AI call is recorded, with no user and no quote.
    $log = AiGenerationLog::query()->sole();
    expect($log->user_id)->toBeNull()->and($log->quote_id)->toBeNull();

    $this->get(route('guest.studio'))->assertInertia(fn ($page) => $page
        ->where('quotes.0.text', 'Hope finds a way through.')
        ->where('remaining', GuestQuoteFlow::SESSION_LIMIT - 1)
        ->where('workflow.active', null));
});

test('a guest quote never shows up on the home page or the feed', function () {
    becomeGuest();
    guestQuote();

    $this->get(route('home'))->assertInertia(fn ($page) => $page->has('quotes', 0));
    expect(Quote::query()->count())->toBe(0);
});

test('a guest run skips the survey even when surveys are on for users', function () {
    WorkflowFixtures::rules(['survey_enabled' => true]);
    becomeGuest();

    $run = guestRunId();
    $steps = collect($this->getJson(route('guest.workflow.show', $run))->json('workflow.steps'))->pluck('key')->all();

    expect($steps)->toBe(['ad_before_survey', 'generate', 'ad_before_publish']);
});

test('ads that are switched off are skipped for a guest too', function () {
    WorkflowFixtures::rules(['ad1_enabled' => false, 'ad2_enabled' => false]);
    becomeGuest();

    $run = guestRunId();
    $this->getJson(route('guest.workflow.show', $run))->assertJsonPath('workflow.state', 'generate');

    $this->postJson(route('guest.workflow.generate', $run))
        ->assertOk()
        ->assertJsonPath('workflow.state', 'completed')
        ->assertJsonPath('workflow.quote.text', 'Hope finds a way through.');
});

test('switching the whole flow off removes the ads for a guest', function () {
    WorkflowFixtures::rules(['enabled' => false]);
    becomeGuest();

    $this->getJson(route('guest.workflow.show', guestRunId()))->assertJsonPath('workflow.state', 'generate');
});

test('the administrators continue or block rule applies to a guests ad', function () {
    WorkflowFixtures::rules(['ad2_on_dismissed' => 'continue']);
    becomeGuest();

    $run = guestRunId();
    guestWatch($run);
    $this->postJson(route('guest.workflow.generate', $run))->assertOk();

    // Closing the second ad early moves on when the rule says so.
    $attempt = guestIssue($run);
    guestEvent($run, $attempt, 'ready')->assertOk();
    guestEvent($run, $attempt, 'shown')->assertOk();
    guestEvent($run, $attempt, 'closed')->assertOk()->assertJsonPath('workflow.state', 'completed');
});

test('a guest stays on the ad step when the rule blocks', function () {
    WorkflowFixtures::rules(['ad1_on_dismissed' => 'block']);
    becomeGuest();

    $run = guestRunId();
    $attempt = guestIssue($run);
    guestEvent($run, $attempt, 'ready')->assertOk();
    guestEvent($run, $attempt, 'shown')->assertOk();

    guestEvent($run, $attempt, 'closed')
        ->assertOk()
        ->assertJsonPath('workflow.state', 'ad_before_survey')
        ->assertJsonPath('message', 'The ad was closed before it finished. Watch the whole ad to continue.');
});

test('the daily limit on skipping steps holds for a guest address', function () {
    WorkflowFixtures::rules(['ad1_on_error' => 'continue', 'max_fallback_skips_per_day' => 1]);

    foreach ([true, false] as $allowed) {
        $this->flushSession();
        becomeGuest();

        $run = guestRunId();
        $attempt = guestIssue($run);
        $response = guestEvent($run, $attempt, 'error')->assertOk();

        expect($response->json('workflow.state'))->toBe($allowed ? 'generate' : 'ad_before_survey');
    }
});

test('ad events cannot be sent out of order or too early', function () {
    becomeGuest();
    $run = guestRunId();
    $attempt = guestIssue($run);

    guestEvent($run, $attempt, 'shown')->assertUnprocessable();
    guestEvent($run, $attempt, 'granted')->assertUnprocessable();
    guestEvent($run, $attempt, 'ready')->assertOk();
    guestEvent($run, $attempt, 'shown')->assertOk();
    // Not long enough yet.
    guestEvent($run, $attempt, 'granted')->assertUnprocessable();
    $this->getJson(route('guest.workflow.show', $run))->assertJsonPath('workflow.state', 'ad_before_survey');

    $this->travel(6)->seconds();
    guestEvent($run, $attempt, 'granted')->assertOk()->assertJsonPath('workflow.state', 'generate');
    // A reward cannot be claimed twice.
    guestEvent($run, $attempt, 'granted')->assertUnprocessable();
});

test('another ad attempt or run is not found', function () {
    becomeGuest();
    $run = guestRunId();
    guestIssue($run);

    guestEvent($run, 'not-my-attempt', 'ready')->assertNotFound();
    $this->getJson(route('guest.workflow.show', 'someone-elses-run'))->assertNotFound();
});

test('steps cannot be jumped', function () {
    becomeGuest();
    $run = guestRunId();

    $this->postJson(route('guest.workflow.generate', $run))->assertUnprocessable();
    expect(AiGenerationLog::query()->count())->toBe(0);
});

test('a quote is generated only once per run', function () {
    becomeGuest();
    $run = guestRunId();
    guestWatch($run);

    $this->postJson(route('guest.workflow.generate', $run))->assertOk();
    $this->postJson(route('guest.workflow.generate', $run))->assertUnprocessable();
    expect(AiGenerationLog::query()->count())->toBe(1);
});

test('a run can be cancelled before a quote exists and not after', function () {
    becomeGuest();
    $run = guestRunId();
    $this->postJson(route('guest.workflow.cancel', $run))->assertOk()->assertJsonPath('workflow.state', 'cancelled');

    $run = guestRunId();
    guestWatch($run);
    $this->postJson(route('guest.workflow.generate', $run))->assertOk();
    $this->postJson(route('guest.workflow.cancel', $run))->assertUnprocessable();
});

test('refreshing resumes the run in progress', function () {
    becomeGuest();
    $run = guestRunId();
    guestWatch($run);

    expect(guestRunId())->toBe($run);
    $this->get(route('guest.studio'))->assertInertia(fn ($page) => $page->where('workflow.active.id', $run)->where('workflow.active.state', 'generate'));
});

test('a failed generation can be tried again and does not use up a guest quote', function () {
    QuoteAgent::fake([fn () => throw new RuntimeException('provider down')]);
    becomeGuest();
    $run = guestRunId();
    guestWatch($run);

    $this->postJson(route('guest.workflow.generate', $run))->assertUnprocessable();
    $this->get(route('guest.studio'))->assertInertia(fn ($page) => $page
        ->where('remaining', GuestQuoteFlow::SESSION_LIMIT)
        ->where('workflow.active.state', 'generate'));
});

/*
|--------------------------------------------------------------------------
| Limits
|--------------------------------------------------------------------------
*/

test('a guest session may create three quotes and no more', function () {
    QuoteAgent::fake([
        ['text' => 'First quote here.', 'category' => 'Hope'],
        ['text' => 'Second quote here.', 'category' => 'Hope'],
        ['text' => 'Third quote here.', 'category' => 'Hope'],
        ['text' => 'Fourth quote here.', 'category' => 'Hope'],
    ]);
    becomeGuest();

    foreach (['First', 'Second', 'Third'] as $word) {
        expect(guestQuote()['quote']['text'])->toBe($word.' quote here.');
    }

    guestStart()
        ->assertUnprocessable()
        ->assertJsonPath('errors.workflow.0', GuestQuoteFlow::LIMIT_MESSAGE);

    $this->get(route('guest.studio'))->assertInertia(fn ($page) => $page
        ->where('remaining', 0)
        ->has('quotes', 3));
    expect(AiGenerationLog::query()->count())->toBe(3);
});

test('one address cannot make more than ten attempts an hour with fresh guest sessions', function () {
    becomeGuest();

    for ($attempt = 0; $attempt < GuestQuoteFlow::HOURLY_LIMIT; $attempt++) {
        RateLimiter::hit('guest-generate:127.0.0.1', 3600);
    }

    guestStart()->assertUnprocessable()->assertJsonPath('errors.workflow.0', GuestQuoteFlow::LIMIT_MESSAGE);

    $this->travel(61)->minutes();
    guestStart()->assertOk();
});

test('the limit is also checked at the moment of generating', function () {
    becomeGuest();
    $run = guestRunId();
    guestWatch($run);

    for ($attempt = 0; $attempt < GuestQuoteFlow::HOURLY_LIMIT; $attempt++) {
        RateLimiter::hit('guest-generate:127.0.0.1', 3600);
    }

    $this->postJson(route('guest.workflow.generate', $run))->assertUnprocessable();
    expect(AiGenerationLog::query()->count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Safety
|--------------------------------------------------------------------------
*/

test('logging in ends guest mode', function () {
    $user = User::factory()->create();
    becomeGuest();
    expect(session()->has('guest'))->toBeTrue();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect(session()->has('guest'))->toBeFalse();
    $this->post(route('logout'));
    $this->get(route('guest.studio'))->assertRedirect(route('login'));
});

test('guests together cannot use up the AI budget even from many addresses', function () {
    becomeGuest();
    $run = guestRunId();
    guestWatch($run);

    for ($attempt = 0; $attempt < GuestQuoteFlow::GLOBAL_HOURLY_LIMIT; $attempt++) {
        RateLimiter::hit('guest-generate:all', 3600);
    }

    $this->postJson(route('guest.workflow.generate', $run))
        ->assertUnprocessable()
        ->assertJsonPath('errors.generation.0', GuestQuoteFlow::BUSY_MESSAGE);
    $this->flushSession();
    becomeGuest();
    guestStart()->assertUnprocessable()->assertJsonPath('errors.workflow.0', GuestQuoteFlow::BUSY_MESSAGE);
    expect(AiGenerationLog::query()->count())->toBe(0);
});

test('a run cannot generate twice even if both requests loaded the same session', function () {
    becomeGuest();
    $run = guestRunId();
    guestWatch($run);

    // The first request is still working when the second arrives with the old session.
    Cache::put('guest:generated:'.$run, true, now()->addDay());

    $this->postJson(route('guest.workflow.generate', $run))->assertUnprocessable();
    expect(AiGenerationLog::query()->count())->toBe(0);
});
