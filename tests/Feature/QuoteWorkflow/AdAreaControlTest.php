<?php

use App\Enums\AdLocation;
use App\Models\AdPlacement;
use App\Models\GoogleAdSetting;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkflowEvent;

beforeEach(function () {
    $this->admin = User::factory()->administrator()->create();
    GoogleAdSetting::current()->update(['display_enabled' => true, 'adsense_client_id' => 'ca-pub-1234567890123456']);
});

/**
 * The locations a signed-in user's page receives.
 *
 * @return list<string>
 */
function sentAreas(): array
{
    $ads = test()->actingAs(User::factory()->create())->get(route('feed'))->viewData('page')['props']['displayAds'];

    return collect($ads['placements'] ?? [])->pluck('location')->sort()->values()->all();
}

/** The status the Ad placements page shows for one area. */
function areaStatus(AdLocation $location): string
{
    $page = test()->actingAs(test()->admin)->get(route('admin.google-ads.areas'))->viewData('page');

    return collect($page['props']['groups'])->flatMap(fn (array $group) => $group['areas'])
        ->firstWhere('location', $location->value)['status'];
}

function switchArea(AdLocation $location, bool $enabled): void
{
    test()->actingAs(test()->admin)
        ->put(route('admin.google-ads.areas.update', $location->value), ['is_enabled' => $enabled])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
}

test('only administrators reach the ad area page and its switches', function () {
    $this->get(route('admin.google-ads.areas'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('admin.google-ads.areas'))->assertForbidden();
    $this->put(route('admin.google-ads.areas.update', 'feed_top'), ['is_enabled' => false])->assertForbidden();
    $this->put(route('admin.google-ads.display.update'), ['is_enabled' => false])->assertForbidden();

    expect(GoogleAdSetting::current()->display_enabled)->toBeTrue()
        ->and(GoogleAdSetting::current()->disabled_locations)->toBeNull();
});

test('the page lists every area once, switched on to begin with', function () {
    $this->actingAs($this->admin)->get(route('admin.google-ads.areas'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('admin/google-ads/areas')->where('display_enabled', true)->has('groups', 9));

    $areas = collect($this->get(route('admin.google-ads.areas'))->viewData('page')['props']['groups'])
        ->flatMap(fn (array $group) => $group['areas']);

    expect($areas->pluck('location')->sort()->values()->all())
        ->toBe(collect(AdLocation::cases())->map->value->sort()->values()->all())
        ->and($areas->every(fn (array $area) => $area['is_enabled'] && $area['status'] === 'no_unit'))->toBeTrue();
});

test('switching one area off removes only that area, and switching it on brings it back', function (AdLocation $location) {
    foreach (AdLocation::cases() as $case) {
        AdPlacement::factory()->display($case)->create();
    }
    $all = sentAreas();

    switchArea($location, false);

    expect(sentAreas())->toBe(array_values(array_diff($all, [$location->value])))
        ->and(areaStatus($location))->toBe('area_off');

    switchArea($location, true);

    expect(sentAreas())->toBe($all)
        ->and(areaStatus($location))->toBe('live')
        ->and(GoogleAdSetting::current()->disabled_locations)->toBe([]);
})->with(AdLocation::cases());

test('with every area off no page receives ads, signed in or not', function () {
    foreach (AdLocation::cases() as $location) {
        AdPlacement::factory()->display($location)->create();
        switchArea($location, false);
    }

    expect(sentAreas())->toBe([]);
    auth()->logout();
    $this->get(route('how-to-use'))->assertInertia(fn ($page) => $page->where('displayAds', null));
});

test('an area switched back on does not enable a unit that was disabled', function () {
    $unit = AdPlacement::factory()->display(AdLocation::FeedTop)->create(['is_enabled' => false]);

    switchArea(AdLocation::FeedTop, false);
    switchArea(AdLocation::FeedTop, true);

    expect($unit->refresh()->is_enabled)->toBeFalse()
        ->and(sentAreas())->toBe([]);
});

test('each area shows why it does or does not show ads', function () {
    expect(areaStatus(AdLocation::FeedTop))->toBe('no_unit');

    $unit = AdPlacement::factory()->display(AdLocation::FeedTop)->create(['is_enabled' => false]);
    expect(areaStatus(AdLocation::FeedTop))->toBe('unit_off');

    $unit->update(['is_enabled' => true, 'adsense_slot_id' => null]);
    expect(areaStatus(AdLocation::FeedTop))->toBe('incomplete');

    // One complete unit is enough.
    AdPlacement::factory()->display(AdLocation::FeedTop)->create();
    expect(areaStatus(AdLocation::FeedTop))->toBe('live');

    GoogleAdSetting::current()->update(['display_enabled' => false]);
    expect(areaStatus(AdLocation::FeedTop))->toBe('display_off');

    switchArea(AdLocation::FeedTop, false);
    expect(areaStatus(AdLocation::FeedTop))->toBe('area_off');
});

/**
 * The switched-on areas without a unit, as a signed-in user's page receives them.
 *
 * @return list<string>
 */
function sentEmptyAreas(): array
{
    $ads = test()->actingAs(User::factory()->create())->get(route('feed'))->viewData('page')['props']['displayAds'];

    return collect($ads['empty_areas'] ?? [])->sort()->values()->all();
}

test('every switched-on area without a unit is sent as an empty area', function () {
    $everything = collect(AdLocation::cases())->map->value->sort()->values()->all();

    expect(sentEmptyAreas())->toBe($everything)
        ->and(sentAreas())->toBe([]);

    AdPlacement::factory()->display(AdLocation::FeedTop)->create();

    expect(sentAreas())->toBe(['feed_top'])
        ->and(sentEmptyAreas())->toBe(array_values(array_diff($everything, ['feed_top'])));
});

test('an area whose only unit is disabled or incomplete is an empty area', function (array $unit) {
    AdPlacement::factory()->display(AdLocation::WalletMiddle)->create($unit);

    expect(sentAreas())->toBe([])
        ->and(sentEmptyAreas())->toContain('wallet_middle');
})->with([
    'disabled' => [['is_enabled' => false]],
    'incomplete' => [['adsense_slot_id' => null]],
]);

test('a switched-off area is neither served nor drawn empty', function (bool $withUnit) {
    if ($withUnit) {
        AdPlacement::factory()->display(AdLocation::WalletBelow)->create();
    }

    switchArea(AdLocation::WalletBelow, false);

    expect(sentAreas())->not->toContain('wallet_below')
        ->and(sentEmptyAreas())->not->toContain('wallet_below')->toContain('wallet_middle');
})->with(['with a unit' => true, 'without a unit' => false]);

test('no empty areas are sent when ads are off or on pages that never carry ads', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/settings/profile')->assertInertia(fn ($page) => $page->where('displayAds', null));
    $this->actingAs($this->admin)->get(route('admin.home'))->assertInertia(fn ($page) => $page->where('displayAds', null));

    GoogleAdSetting::current()->update(['display_enabled' => false]);

    $this->actingAs($user)->get(route('feed'))->assertInertia(fn ($page) => $page->where('displayAds', null));
});

test('signed-out visitors receive empty areas too', function () {
    $this->get(route('how-to-use'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('displayAds.placements', [])
        ->has('displayAds.empty_areas', count(AdLocation::cases())));
});

test('rewarded units are not listed under any area', function () {
    AdPlacement::factory()->create();

    $areas = collect($this->actingAs($this->admin)->get(route('admin.google-ads.areas'))->viewData('page')['props']['groups'])
        ->flatMap(fn (array $group) => $group['areas']);

    expect($areas->sum(fn (array $area) => count($area['units'])))->toBe(0);
});

test('the public quote page link uses a published quote when there is one', function () {
    $path = fn () => collect($this->actingAs($this->admin)->get(route('admin.google-ads.areas'))->viewData('page')['props']['groups'])
        ->flatMap(fn (array $group) => $group['areas'])->firstWhere('location', 'public_quote_above')['path'];

    expect($path())->toBeNull();

    $quote = Quote::factory()->published()->create();

    expect($path())->toBe('/q/'.$quote->slug);
});

test('bad switch requests are refused', function () {
    $this->actingAs($this->admin);

    $this->put('/admin/google-ads/areas/nowhere', ['is_enabled' => false])->assertNotFound();
    $this->put(route('admin.google-ads.areas.update', 'feed_top'), [])->assertSessionHasErrors('is_enabled');
    $this->put(route('admin.google-ads.areas.update', 'feed_top'), ['is_enabled' => 'maybe'])->assertSessionHasErrors('is_enabled');
    $this->put(route('admin.google-ads.display.update'), [])->assertSessionHasErrors('is_enabled');

    expect(GoogleAdSetting::current()->disabled_locations)->toBeNull();
});

test('repeating a switch changes nothing, and each real change is logged once', function () {
    switchArea(AdLocation::WalletBelow, false);
    switchArea(AdLocation::WalletBelow, false);

    expect(GoogleAdSetting::current()->disabled_locations)->toBe(['wallet_below'])
        ->and(WorkflowEvent::query()->where('event', 'ad_area_updated')->sole()->user_id)->toBe($this->admin->id);

    // Switching on an area that is already on is not a change either.
    switchArea(AdLocation::FeedTop, true);

    expect(WorkflowEvent::query()->where('event', 'ad_area_updated')->count())->toBe(1);
});

test('the master switch turns every regular ad off and on', function () {
    AdPlacement::factory()->display()->create();
    switchArea(AdLocation::WalletBelow, false);

    $this->actingAs($this->admin)->put(route('admin.google-ads.display.update'), ['is_enabled' => false])->assertSessionHasNoErrors();
    expect(sentAreas())->toBe([]);

    $this->actingAs($this->admin)->put(route('admin.google-ads.display.update'), ['is_enabled' => true])->assertSessionHasNoErrors();
    expect(sentAreas())->toBe(['feed_top'])
        ->and(GoogleAdSetting::current()->disabled_locations)->toBe(['wallet_below'])
        ->and(WorkflowEvent::query()->where('event', 'google_ads_settings_updated')->count())->toBe(2);
});

test('saving the Google ads settings keeps switched-off areas off', function () {
    switchArea(AdLocation::FeedTop, false);

    $this->actingAs($this->admin)->put(route('admin.google-ads.settings.update'), [
        'rewarded_enabled' => true, 'display_enabled' => true, 'test_mode' => true,
        'adsense_client_id' => 'ca-pub-1234567890123456', 'gam_network_code' => '1234567', 'ads_txt' => '',
    ])->assertSessionHasNoErrors();

    expect(GoogleAdSetting::current()->disabled_locations)->toBe(['feed_top']);
});

test('the Add unit link preselects only a real area', function () {
    $this->actingAs($this->admin);

    $this->get(route('admin.google-ads.placements', ['add' => 'wallet_middle']))
        ->assertInertia(fn ($page) => $page->where('add_location', 'wallet_middle'));
    $this->get(route('admin.google-ads.placements', ['add' => '<script>']))
        ->assertInertia(fn ($page) => $page->where('add_location', null));
    $this->get(route('admin.google-ads.placements').'?add[]=x')
        ->assertOk()->assertInertia(fn ($page) => $page->where('add_location', null));
    $this->get(route('admin.google-ads.placements'))
        ->assertInertia(fn ($page) => $page->where('add_location', null));
});
