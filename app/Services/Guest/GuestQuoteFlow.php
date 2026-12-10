<?php

namespace App\Services\Guest;

use App\Enums\AdAttemptStatus;
use App\Enums\AdStep;
use App\Enums\FallbackReason;
use App\Enums\WorkflowState;
use App\Models\QuoteCategory;
use App\Models\QuoteWorkflowSetting;
use App\Services\QuoteRouter;
use App\Services\QuoteWorkflow\RewardedAdService;
use App\Services\QuoteWorkflow\StepPolicy;
use App\Services\QuoteWorkflow\WorkflowPresenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The "Create quote" flow for a guest: rewarded ad -> quote -> rewarded ad -> the quote is shown.
 *
 * It follows the administrator's quote workflow rules for the two ads, but there is no survey (a survey is
 * confirmed by a provider against an account, and a guest has none), no points and nothing stored for review.
 * The whole run lives in the session, and the quote's text stays on the server until the last ad is done.
 */
class GuestQuoteFlow
{
    /** Quotes one guest session may create. */
    public const SESSION_LIMIT = 3;

    /** Generation attempts one address may make per hour, across all guest sessions. */
    public const HOURLY_LIMIT = 10;

    /**
     * Generation attempts all guests together may make per hour. The address limit alone is not enough: an
     * address is only as trustworthy as the proxy in front of the site, and this keeps guests from using up the
     * daily AI budget that signed-in users share.
     */
    public const GLOBAL_HOURLY_LIMIT = 120;

    public const LIMIT_MESSAGE = 'Guests can create a few quotes. Create a free account to keep creating quotes.';

    public const BUSY_MESSAGE = 'Guest quotes are busy right now. Please try again later, or log in to create quotes.';

    private const AD_LIFETIME_MINUTES = 30;

    private const GLOBAL_KEY = 'guest-generate:all';

    public function __construct(
        private readonly GuestSession $guest,
        private readonly RewardedAdService $ads,
        private readonly StepPolicy $policy,
        private readonly QuoteRouter $router,
        private readonly WorkflowPresenter $presenter,
    ) {}

    /**
     * The administrator's rules as they apply to a guest: no survey, and no ads when the whole flow is off.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = QuoteWorkflowSetting::current()->snapshot();
        $rules['survey_enabled'] = false;
        $rules['disclosure_text'] = null;

        if (! $rules['enabled']) {
            $rules['ad1_enabled'] = false;
            $rules['ad2_enabled'] = false;
        }

        return $rules;
    }

    /**
     * What a guest is told before starting.
     */
    public function disclosure(): string
    {
        return $this->presenter->disclosure($this->rules()).' Quotes created as a guest are not saved and earn no points.';
    }

    /**
     * Quotes still allowed in this session.
     */
    public function remaining(): int
    {
        return max(0, self::SESSION_LIMIT - $this->guest->generated());
    }

    /**
     * @return list<array{id: string, text: string, category: string}>
     */
    public function quotes(): array
    {
        /** @var list<array{id: string, text: string, category: string}> $quotes */
        $quotes = array_values((array) $this->guest->get('quotes', []));

        return $quotes;
    }

    /**
     * The unfinished run, brought up to date, or null.
     *
     * @return array<string, mixed>|null
     */
    public function active(): ?array
    {
        $run = $this->load();

        if ($run === null) {
            return null;
        }

        $run = $this->settle($run);

        return WorkflowState::from($run['state'])->isActive() ? $run : null;
    }

    /**
     * The run with this id, in whatever state it is in, or null.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        $run = $this->load();

        return $run !== null && $run['id'] === $id ? $this->settle($run) : null;
    }

    /**
     * Start a run, or resume the one already in progress.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException when the guest has used up their quotes
     */
    public function start(QuoteCategory $category, string $ip): array
    {
        $existing = $this->active();

        if ($existing !== null) {
            return $existing;
        }

        $this->ensureWithinLimits($ip, 'workflow');

        $rules = $this->rules();

        $run = $this->save([
            'id' => (string) Str::ulid(),
            'category_id' => $category->id,
            'category' => $category->name,
            'state' => WorkflowState::AdBeforeSurvey->value,
            'rules' => $rules,
            'ad1' => null,
            'ad2' => null,
            'text' => null,
            'attempt' => null,
            'expires_at' => now()->addHours((int) $rules['expires_after_hours'])->timestamp,
        ]);

        return $this->settle($run);
    }

    /**
     * Prepare the rewarded ad for the current step. With no ad unit configured the administrator's rule decides.
     *
     * @param  array<string, mixed>  $run
     * @return array{run: array<string, mixed>, ad: array<string, mixed>|null, message: string|null}
     */
    public function prepareAd(array $run): array
    {
        $run = $this->settle($run);
        $step = AdStep::forState(WorkflowState::from($run['state']));

        if ($step === null) {
            return ['run' => $run, 'ad' => null, 'message' => null];
        }

        $unit = $this->ads->unitForRules($run['rules'], $step);

        if ($unit === null) {
            // A missing unit is a setup problem, so it does not use up the guest's skips.
            if (! $this->policy->allows($run['rules'], FallbackReason::AdUnavailable, $step)) {
                return ['run' => $run, 'ad' => null, 'message' => FallbackReason::AdUnavailable->blockedMessage()];
            }

            $run = $this->settle($this->completeAdStep($run, $step, 'skipped_not_configured'));

            return ['run' => $run, 'ad' => null, 'message' => null];
        }

        $attempt = [
            'id' => (string) Str::ulid(),
            'step' => $step->value,
            'status' => AdAttemptStatus::Issued->value,
            'min_watch' => $unit['min_watch_seconds'],
            'shown_at' => null,
            'created_at' => now()->timestamp,
        ];
        $run['attempt'] = $attempt;

        return [
            'run' => $this->save($run),
            'ad' => [
                'attempt_id' => $attempt['id'],
                'ad_unit_path' => $unit['ad_unit_path'],
                'load_timeout_seconds' => $unit['load_timeout_seconds'],
                'min_watch_seconds' => $unit['min_watch_seconds'],
            ],
            'message' => null,
        ];
    }

    /**
     * Apply one browser-reported ad event.
     *
     * @param  array<string, mixed>  $run
     * @return array{run: array<string, mixed>, message: string|null}
     *
     * @throws ValidationException when the event is not acceptable
     */
    public function handleAdEvent(array $run, string $attemptId, string $event, string $ip): array
    {
        $attempt = $run['attempt'] ?? null;

        abort_unless(is_array($attempt) && $attempt['id'] === $attemptId, 404);

        $status = AdAttemptStatus::from($attempt['status']);

        // Closing after the reward is the normal end of an ad.
        if ($status === AdAttemptStatus::Granted && $event === 'closed') {
            return ['run' => $run, 'message' => null];
        }

        if ($attempt['created_at'] < now()->subMinutes(self::AD_LIFETIME_MINUTES)->timestamp) {
            throw ValidationException::withMessages(['ad' => 'This ad session has expired. Please try again.']);
        }

        $shownAt = $attempt['shown_at'] === null ? null : Carbon::createFromTimestamp($attempt['shown_at']);
        $changes = $this->ads->transition($status, $event, $shownAt, (int) $attempt['min_watch']);

        /** @var AdAttemptStatus $next */
        $next = $changes['status'];
        $attempt['status'] = $next->value;

        if (isset($changes['shown_at'])) {
            $attempt['shown_at'] = now()->timestamp;
        }

        $run['attempt'] = $attempt;
        $run = $this->save($run);
        $step = AdStep::from($attempt['step']);

        // The run may already have moved on, for example "closed" arriving after the reward.
        if ($run['state'] !== $step->state()->value) {
            return ['run' => $run, 'message' => null];
        }

        $reason = match ($next) {
            AdAttemptStatus::Dismissed => FallbackReason::AdDismissed,
            AdAttemptStatus::Unavailable => FallbackReason::AdUnavailable,
            AdAttemptStatus::Error => FallbackReason::AdError,
            default => null,
        };

        $message = null;

        if ($next === AdAttemptStatus::Granted) {
            $run = $this->completeAdStep($run, $step, 'completed');
        } elseif ($reason !== null) {
            [$run, $message] = $this->fallBack($run, $reason, $step, $ip);
        }

        return ['run' => $this->settle($run), 'message' => $message];
    }

    /**
     * Create the quote. Its text stays in the session until the last ad is done; nothing is stored for review.
     *
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     *
     * @throws ValidationException when the run is not ready, the limits are reached or generation fails
     */
    public function generate(array $run, string $ip): array
    {
        $run = $this->settle($run);

        if ($run['state'] !== WorkflowState::Generate->value) {
            throw ValidationException::withMessages(['generation' => 'This run is not ready to create a quote.']);
        }

        $this->ensureWithinLimits($ip, 'generation');

        // One generation per run, decided by a single atomic write: two tabs (or a replayed request) sharing a
        // session cannot both pass, whatever each had loaded.
        $marker = 'guest:generated:'.$run['id'];

        if (! Cache::add($marker, true, now()->addDay())) {
            throw ValidationException::withMessages(['generation' => 'Your quote is already being created.']);
        }

        try {
            // Every attempt counts, so failing requests cannot be repeated without end.
            RateLimiter::hit($this->ipKey($ip), 3600);
            RateLimiter::hit(self::GLOBAL_KEY, 3600);

            $category = QuoteCategory::query()->whereKey($run['category_id'])->firstOrFail();
            $text = $this->router->generateText($category);
        } catch (Throwable $exception) {
            // Nothing was made, so the guest may try again.
            Cache::forget($marker);

            throw $exception;
        }

        $run['text'] = $text;
        $run['state'] = WorkflowState::AdBeforePublish->value;
        $run['expires_at'] = null;
        $this->guest->put('generated', $this->guest->generated() + 1);

        return $this->settle($this->save($run));
    }

    /**
     * Give up on a run that has no quote yet.
     *
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     *
     * @throws ValidationException once a quote exists
     */
    public function cancel(array $run): array
    {
        if (! WorkflowState::from($run['state'])->isBeforeGeneration()) {
            throw ValidationException::withMessages(['workflow' => 'This run can no longer be cancelled.']);
        }

        $run['state'] = WorkflowState::Cancelled->value;

        return $this->save($run);
    }

    /**
     * What the browser is allowed to know about a run. Same shape as a signed-in user's run.
     *
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    public function present(array $run): array
    {
        $state = WorkflowState::from($run['state']);
        $first = $this->ads->stepActive($run['rules'], AdStep::BeforeSurvey);
        $last = $this->ads->stepActive($run['rules'], AdStep::BeforePublish);

        return [
            'id' => $run['id'],
            'state' => $state->value,
            'active' => $state->isActive(),
            'guest' => true,
            'category' => ['id' => $run['category_id'], 'name' => $run['category']],
            'steps' => array_values(array_filter([
                $this->step('ad_before_survey', 'Watch an ad', $run['ad1'], $first, $state === WorkflowState::AdBeforeSurvey),
                $this->step('generate', 'Create the quote', $run['text'] === null ? null : 'completed', true, $state === WorkflowState::Generate),
                $this->step('ad_before_publish', 'Watch an ad', $run['ad2'], $last, $state === WorkflowState::AdBeforePublish),
            ])),
            'survey' => ['awards_points' => false, 'pending' => false],
            // The text is only included once the run is complete.
            'quote' => $state === WorkflowState::Completed && $run['text'] !== null
                ? ['slug' => '', 'text' => $run['text'], 'status' => 'guest']
                : null,
            'notice' => null,
            'can_cancel' => $state->isBeforeGeneration(),
        ];
    }

    /**
     * Move a run past every step that is switched off. Safe to call at any time.
     *
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    private function settle(array $run): array
    {
        $state = WorkflowState::from($run['state']);

        if ($state->isBeforeGeneration() && ($run['expires_at'] ?? null) !== null && $run['expires_at'] < now()->timestamp) {
            $run['state'] = WorkflowState::Expired->value;

            return $this->save($run);
        }

        // Each pass moves forward at most one state, and there are fewer states than passes.
        for ($pass = 0; $pass < 3; $pass++) {
            $state = $run['state'];

            if ($state === WorkflowState::AdBeforeSurvey->value && ! $this->ads->stepActive($run['rules'], AdStep::BeforeSurvey)) {
                $run = $this->completeAdStep($run, AdStep::BeforeSurvey, 'disabled');
            } elseif ($state === WorkflowState::AdBeforePublish->value && ! $this->ads->stepActive($run['rules'], AdStep::BeforePublish)) {
                $run = $this->completeAdStep($run, AdStep::BeforePublish, 'disabled');
            } else {
                break;
            }
        }

        return $run;
    }

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    private function completeAdStep(array $run, AdStep $step, string $result): array
    {
        if ($step === AdStep::BeforeSurvey) {
            $run['ad1'] = $result;
            $run['state'] = WorkflowState::Generate->value;

            return $this->save($run);
        }

        $run['ad2'] = $result;
        $run['state'] = WorkflowState::Completed->value;

        if ($run['text'] !== null) {
            $quotes = $this->quotes();
            array_unshift($quotes, ['id' => $run['id'], 'text' => $run['text'], 'category' => $run['category']]);
            $this->guest->put('quotes', array_slice($quotes, 0, self::SESSION_LIMIT));
        }

        return $this->save($run);
    }

    /**
     * Move on when the rules allow it, or explain why the guest stays on this step.
     *
     * @param  array<string, mixed>  $run
     * @return array{0: array<string, mixed>, 1: string|null}
     */
    private function fallBack(array $run, FallbackReason $reason, AdStep $step, string $ip): array
    {
        if (! $this->policy->allows($run['rules'], $reason, $step)) {
            return [$run, $reason->blockedMessage()];
        }

        $limit = (int) ($run['rules']['max_fallback_skips_per_day'] ?? 0);
        $key = 'guest:skips:'.$ip.':'.today()->toDateString();

        if ($limit > 0 && (int) Cache::get($key, 0) >= $limit) {
            return [$run, 'You have reached today\'s limit for skipping steps. '.$reason->blockedMessage()];
        }

        Cache::add($key, 0, now()->endOfDay());
        Cache::increment($key);

        return [$this->completeAdStep($run, $step, $reason->skippedResult()), null];
    }

    /**
     * @throws ValidationException when this session or this address has had its share
     */
    private function ensureWithinLimits(string $ip, string $field): void
    {
        if (RateLimiter::tooManyAttempts(self::GLOBAL_KEY, self::GLOBAL_HOURLY_LIMIT)) {
            throw ValidationException::withMessages([$field => self::BUSY_MESSAGE]);
        }

        if ($this->remaining() === 0 || RateLimiter::tooManyAttempts($this->ipKey($ip), self::HOURLY_LIMIT)) {
            throw ValidationException::withMessages([$field => self::LIMIT_MESSAGE]);
        }
    }

    private function ipKey(string $ip): string
    {
        return 'guest-generate:'.$ip;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function load(): ?array
    {
        $run = $this->guest->get('run');

        return is_array($run) ? $run : null;
    }

    /**
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    private function save(array $run): array
    {
        $this->guest->put('run', $run);

        return $run;
    }

    /**
     * @return array{key: string, label: string, status: string}|null Null for a step that is switched off.
     */
    private function step(string $key, string $label, ?string $result, bool $active, bool $current): ?array
    {
        if ($result === 'disabled' || ($result === null && ! $active)) {
            return null;
        }

        $status = match (true) {
            $result !== null && str_starts_with($result, 'skipped') => 'skipped',
            $result !== null => 'done',
            $current => 'current',
            default => 'upcoming',
        };

        return ['key' => $key, 'label' => $label, 'status' => $status];
    }
}
