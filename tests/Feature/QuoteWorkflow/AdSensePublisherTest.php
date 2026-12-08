<?php

use App\Enums\AdLocation;
use App\Models\AdPlacement;
use App\Models\GoogleAdSetting;
use App\Models\User;

test('the page head uses the built-in publisher until one is stored', function () {
    $this->get('/privacy')
        ->assertOk()
        ->assertSee('<meta name="google-adsense-account" content="ca-pub-1869506239933132">', false)
        ->assertSee('https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-1869506239933132', false)
        ->assertSee('crossorigin="anonymous"', false);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('name="google-adsense-account" content="ca-pub-1869506239933132"', false);
});

test('a stored publisher replaces the built-in one in the head and in ads.txt', function () {
    GoogleAdSetting::current()->update([
        'adsense_client_id' => 'ca-pub-1234567890123456',
        'ads_txt' => "other.com, pub-9, DIRECT, f08c47fec0942fa0\n",
    ]);

    $this->get('/privacy')
        ->assertOk()
        ->assertSee('content="ca-pub-1234567890123456"', false)
        ->assertDontSee('ca-pub-1869506239933132', false);

    $this->get('/ads.txt')
        ->assertOk()
        ->assertSee('other.com, pub-9, DIRECT, f08c47fec0942fa0')
        ->assertDontSee('pub-1869506239933132');
});

test('adsense:connect replaces the stored publisher and ads.txt', function () {
    GoogleAdSetting::current()->update([
        'adsense_client_id' => 'ca-pub-1234567890123456',
        'ads_txt' => 'example.com, pub-1, DIRECT, f08c47fec0942fa0',
        'display_enabled' => true,
    ]);

    $this->artisan('adsense:connect')->assertSuccessful();

    $settings = GoogleAdSetting::query()->first();

    expect($settings->adsense_client_id)->toBe('ca-pub-1869506239933132')
        ->and($settings->ads_txt)->toBe('google.com, pub-1869506239933132, DIRECT, f08c47fec0942fa0')
        ->and($settings->display_enabled)->toBeTrue();

    $this->get('/ads.txt')->assertOk()->assertSee('pub-1869506239933132');
});

test('regular ads use the built-in publisher when no client id is stored', function () {
    AdPlacement::factory()->display(AdLocation::FeedTop)->create();
    GoogleAdSetting::current()->update(['display_enabled' => true, 'adsense_client_id' => null]);

    $this->actingAs(User::factory()->create())->get(route('feed'))->assertInertia(fn ($page) => $page
        ->where('displayAds.client', 'ca-pub-1869506239933132')
        ->where('displayAds.placements.0.location', 'feed_top'));
});
