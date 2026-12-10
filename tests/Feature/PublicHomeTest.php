<?php

use App\Models\AdPlacement;
use App\Models\GoogleAdSetting;
use App\Models\Quote;
use App\Models\QuoteCategory;
use App\Models\User;

test('the home page opens without logging in and lists published quotes only', function () {
    $published = Quote::factory()->published()->create();
    Quote::factory()->approved()->create();
    Quote::factory()->create();
    Quote::factory()->rejected()->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('home/index')
            ->has('quotes', 1)
            ->where('quotes.0.slug', $published->slug)
            ->where('quotes.0.text', $published->text)
            ->where('total', 1)
            ->where('next_page', null)
            // Nothing that belongs to an account is sent to a visitor.
            ->missing('quotes.0.saved')
            ->where('auth.user', null)
            ->where('guest', false));
});

test('signed-in users and administrators see the same home page', function () {
    Quote::factory()->published()->create();

    foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $person) {
        $this->actingAs($person)->get(route('home'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('home/index')->has('quotes', 1));
    }
});

test('every published quote can be reached by loading more', function () {
    Quote::factory()->count(30)->published()->create();

    $this->get(route('home'))->assertInertia(fn ($page) => $page
        ->has('quotes', 12)
        ->where('total', 30)
        ->where('next_page', 2));

    $this->getJson(route('home.quotes', ['page' => 3]))
        ->assertOk()
        ->assertJsonCount(6, 'quotes')
        ->assertJsonPath('next_page', null);
});

test('the category filter lists only that category and only published quotes', function () {
    $hope = QuoteCategory::factory()->create(['name' => 'Hope']);
    $joy = QuoteCategory::factory()->create(['name' => 'Joy']);
    Quote::factory()->published()->for($hope, 'category')->create();
    Quote::factory()->count(2)->published()->for($joy, 'category')->create();
    Quote::factory()->approved()->for($hope, 'category')->create();

    $this->getJson(route('home.quotes', ['category' => 'Joy']))
        ->assertOk()
        ->assertJsonCount(2, 'quotes')
        ->assertJsonPath('total', 2)
        ->assertJsonPath('quotes.0.category', 'Joy');

    // A category with no published quote is not offered as a filter.
    QuoteCategory::factory()->create(['name' => 'Empty']);
    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('categories', ['Hope', 'Joy']));
});

test('a bad page number is refused', function () {
    $this->getJson(route('home.quotes', ['page' => 0]))->assertUnprocessable();
});

test('regular ads reach a visitor on the home page', function () {
    GoogleAdSetting::current()->update(['display_enabled' => true, 'adsense_client_id' => 'ca-pub-1234567890123456']);
    AdPlacement::factory()->display()->create();

    $this->get(route('home'))->assertInertia(fn ($page) => $page->where('displayAds.placements.0.location', 'feed_top'));
});

test('a signed-in user who opens the login page is sent to their own home', function () {
    $this->actingAs(User::factory()->create())->get(route('login'))->assertRedirect(route('feed', absolute: false));
    $this->actingAs(User::factory()->administrator()->create())->get(route('login'))->assertRedirect(route('admin.home', absolute: false));
});
