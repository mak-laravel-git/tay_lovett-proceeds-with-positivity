<?php

use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Models\AdActivity;
use App\Models\AdProvider;
use App\Models\AdRewardRule;
use App\Models\PointBalance;
use App\Models\PointLedgerEntry;
use App\Models\ProviderIdentity;
use App\Models\User;
use App\Services\Ads\Providers\TheoremReach\TheoremReachSignature;
use Tests\Support\TheoremReachFixtures;

/*
 * Requests shaped the way TheoremReach documents them: the hash covers the full URL (scheme, host, path and
 * query in the order sent) up to &hash=, and the event webhook nests its fields under "data".
 */
beforeEach(function () {
    AdProvider::factory()->create([
        'key' => 'theoremreach',
        'label' => 'TheoremReach (Surveys / Offerwall)',
        'is_enabled' => true,
        'settings' => [
            'api_token' => TheoremReachFixtures::API_KEY,
            'api_secret' => TheoremReachFixtures::SECRET,
        ],
        'config' => [
            'partner_id' => TheoremReachFixtures::PARTNER_ID,
            'currency_name_plural' => 'Points',
            'exchange_rate' => '100',
            'sandbox_mode' => true,
        ],
    ]);

    AdRewardRule::query()->create([
        'provider_key' => 'theoremreach',
        'activity_type' => ActivityType::Survey->value,
        'points' => 20,
        'is_enabled' => true,
    ]);

    $this->user = User::factory()->create();
    ProviderIdentity::query()->create([
        'user_id' => $this->user->id,
        'provider_key' => 'theoremreach',
        'external_user_id' => 'utheorem1',
    ]);
});

function theoremReachSigned(string $pathAndQuery): string
{
    $url = url('/').$pathAndQuery;

    return $url.'&hash='.TheoremReachSignature::signEntryUrl($url, TheoremReachFixtures::SECRET);
}

function theoremReachReward(string $txId, string $extra = ''): string
{
    // Deliberately not in alphabetical order.
    return theoremReachSigned("/api/webhooks/theoremreach/reward?user_id=utheorem1&tx_id={$txId}&reward=50&currency=0.50{$extra}");
}

test('a reward signed over the full URL in the sent order is accepted', function () {
    $this->getJson(theoremReachReward('r-1'))->assertOk()->assertJson(['status' => 'credited']);
});

test('two rewards from one wall session are each credited', function () {
    // Same entry transaction_id, different reward tx_id: TheoremReach says to de-duplicate on tx_id.
    $this->getJson(theoremReachReward('r-1', '&transaction_id=entry-1'))->assertJson(['status' => 'credited']);
    $this->getJson(theoremReachReward('r-2', '&transaction_id=entry-1'))->assertJson(['status' => 'credited']);

    expect(PointLedgerEntry::query()->count())->toBe(2);
});

test('the documented event webhook body reverses the reward', function () {
    $this->getJson(theoremReachReward('r-1'))->assertJson(['status' => 'credited']);

    $this->postJson(theoremReachSigned('/api/webhooks/theoremreach/events?enc_salt=evt-1'), [
        'data' => [
            'user_id' => 'utheorem1',
            'event_type' => 'reversal',
            'reversed_transactions' => [['transaction_id' => 'r-1', 'amount_in_dollars' => '0.50']],
        ],
    ])->assertOk()->assertJsonPath('results.0.result', 'reversed');

    expect(PointBalance::query()->where('user_id', $this->user->id)->value('balance'))->toBe(0)
        ->and(AdActivity::query()->where('provider_transaction_id', 'r-1')->sole()->status)->toBe(ActivityStatus::Reversed);
});

test('a signed redirect marks the survey as returned', function () {
    $activity = AdActivity::query()->create([
        'user_id' => $this->user->id,
        'source' => AdActivity::SOURCE_APP,
        'provider_key' => 'theoremreach',
        'provider_user_id' => 'utheorem1',
        'activity_type' => ActivityType::Survey,
        'status' => ActivityStatus::Started,
        'reward_status' => 'pending',
        'callback_verification_status' => 'none',
    ]);

    $this->get(theoremReachSigned("/surveys/return/theoremreach?external_transaction_id={$activity->id}&term_reason=quota_full"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('state', 'returned')->where('activityId', $activity->id));

    expect($activity->fresh()->status)->toBe(ActivityStatus::Returned)
        ->and(PointLedgerEntry::query()->count())->toBe(0);
});

test('an unsigned redirect changes nothing', function () {
    $this->get('/surveys/return/theoremreach?external_transaction_id=01hzzzzzzzzzzzzzzzzzzzzzzz')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('state', 'unverified'));
});

test('a users own survey entry link cannot be replayed as a reward', function () {
    // Live mode: no debug=true on the entry link.
    AdProvider::query()->where('key', 'theoremreach')->firstOrFail()->update(['config' => [
        'partner_id' => TheoremReachFixtures::PARTNER_ID,
        'currency_name_plural' => 'Points',
        'exchange_rate' => '100',
        'concurrent_provider_permission' => true,
        'production_enabled' => true,
    ]]);

    $offers = $this->actingAs($this->user)->postJson('/surveys/offers', ['provider' => 'theoremreach'])->json();
    $entry = $this->actingAs($this->user)->postJson('/surveys/start', [
        'request_id' => $offers['request_id'],
        'offer_identifier' => 'theoremreach-wall',
    ])->json('url');

    // The whole signed entry link, pasted in as the query string of the reward endpoint.
    $this->getJson('/api/webhooks/theoremreach/reward?'.$entry)->assertUnauthorized();

    expect(PointLedgerEntry::query()->count())->toBe(0);
});

test('parameters added after the hash are not accepted', function () {
    $this->getJson(theoremReachReward('r-1').'&tx_id=r-2')->assertUnauthorized();

    expect(PointLedgerEntry::query()->count())->toBe(0);
});

test('a reversal sent on the reward callback takes the points back', function () {
    $this->getJson(theoremReachReward('r-1'))->assertJson(['status' => 'credited']);

    $this->getJson(theoremReachSigned('/api/webhooks/theoremreach/reward?user_id=utheorem1&tx_id=r-1&reward=-50&currency=-0.50&reversal=true'))
        ->assertOk()
        ->assertJson(['status' => 'reversed']);

    expect(PointBalance::query()->where('user_id', $this->user->id)->value('balance'))->toBe(0);
});
