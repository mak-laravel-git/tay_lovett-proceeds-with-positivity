<?php

use App\Models\LegalDocument;
use App\Models\User;
use App\Support\LegalDefaults;

dataset('public pages', [
    'privacy' => ['/privacy', 'Privacy Policy'],
    'terms' => ['/terms', 'Terms and Conditions'],
    'cookies' => ['/cookies', 'Cookie Policy'],
    'rewards policy' => ['/rewards-policy', 'Rewards, Earnings & Withdrawal Policy'],
    'about' => ['/about', 'About Proceeds With Positivity'],
    'contact' => ['/contact', 'Contact Us'],
    'community guidelines' => ['/community-guidelines', 'Community Guidelines'],
    'how it works' => ['/how-it-works', 'How It Works'],
    'advertising disclosure' => ['/advertising-disclosure', 'Advertising and Third-Party Disclosure'],
    'faq' => ['/faq', 'Frequently Asked Questions'],
]);

test('every public page opens without logging in', function (string $path, string $title) {
    $this->get($path)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('legal/show')
            ->where('title', $title)
            ->where('isDefault', true));
})->with('public pages');

test('every public page shows real text, not a placeholder', function (string $path) {
    $html = $this->get($path)->viewData('page')['props']['html'];

    expect(strlen(strip_tags($html)))->toBeGreaterThan(800)
        ->and(strtolower($html))
        ->not->toContain('starter outline')
        ->not->toContain('lorem ipsum')
        ->not->toContain('<h1')
        ->not->toContain('<li></li>')
        ->not->toContain('<script');
})->with([
    '/privacy', '/terms', '/cookies', '/rewards-policy', '/about',
    '/contact', '/community-guidelines', '/how-it-works', '/advertising-disclosure', '/faq',
]);

test('the content pack has one file for each page', function () {
    foreach (LegalDefaults::slugs() as $slug) {
        expect(file_exists(resource_path("legal/{$slug}.md")))->toBeTrue("resources/legal/{$slug}.md is missing")
            ->and(LegalDefaults::html($slug))->not->toBe('');
    }

    expect(LegalDefaults::html('not-a-page'))->toBe('')
        ->and(LegalDefaults::slugs())->toHaveCount(10);
});

test('every link inside the pages leads somewhere that exists', function () {
    $known = array_map(fn (string $slug) => '/'.$slug, LegalDefaults::slugs());
    $found = 0;

    foreach (LegalDefaults::slugs() as $slug) {
        preg_match_all('/href="([^"]+)"/', LegalDefaults::html($slug), $matches);

        foreach ($matches[1] as $href) {
            $found++;

            if (str_starts_with($href, '/')) {
                expect(in_array($href, $known, true))->toBeTrue("{$slug} links to {$href}, which is not a public page");
            } else {
                expect($href)->toMatch('/^(https:\/\/|http:\/\/|mailto:)/');
            }
        }
    }

    expect($found)->toBeGreaterThan(20);
});

test('the contact email is a working mailto link on every page that mentions it', function () {
    foreach (LegalDefaults::slugs() as $slug) {
        $html = LegalDefaults::html($slug);

        if (str_contains($html, 'dlovett2019')) {
            expect($html)->toContain('href="mailto:dlovett2019@gmail.com"');
        }
    }

    $this->get('/contact')->assertOk();
    expect(LegalDefaults::html('contact'))->toContain('mailto:dlovett2019@gmail.com');
});

test('the earnings rules are stated without promising income', function () {
    $rewards = strtolower(strip_tags(LegalDefaults::html('rewards-policy')));
    $faq = strtolower(strip_tags(LegalDefaults::html('faq')));

    expect($rewards)->toContain('does not automatically produce a cash reward')
        ->and($rewards)->toContain('test and demo balances cannot be withdrawn')
        ->and($faq)->toContain('are rewards or income guaranteed?')
        ->and($faq)->toContain('no. provider availability');
});

test('a public page carries its own title, description and canonical address in the server HTML', function () {
    $response = $this->get('/privacy')->assertOk();

    $response->assertSee('<link rel="canonical" href="'.url('/privacy').'">', false)
        ->assertSee('<meta name="description" content="What information Proceeds With Positivity collects', false)
        ->assertSee('<meta property="og:title" content="Privacy Policy', false)
        ->assertDontSee('noindex', false);
});

test('pages that are not public information keep the site description and no canonical tag', function () {
    $this->get('/login')->assertOk()->assertDontSee('<link rel="canonical"', false);
});

test('a published page replaces the built-in text and an administrator can edit any of them', function () {
    $admin = User::factory()->administrator()->create();

    $this->actingAs($admin)->put(route('admin.legal.update', 'faq'), [
        'title' => 'Frequently Asked Questions',
        'content' => '<h2>One question</h2><p>One answer.</p>',
    ])->assertRedirect();

    auth()->logout();

    $this->get('/faq')->assertInertia(fn ($page) => $page->where('isDefault', false)->where('html', '<h2>One question</h2><p>One answer.</p>'));
    // The other pages are untouched.
    $this->get('/about')->assertInertia(fn ($page) => $page->where('isDefault', true));
});

test('a signed-in person can read the public pages too', function () {
    $this->actingAs(User::factory()->create())->get('/rewards-policy')->assertOk();
});

test('the sign-in and registration screens and the app shell link the policies', function () {
    $layout = file_get_contents(resource_path('js/layouts/auth/auth-split-layout.tsx'));
    $shell = file_get_contents(resource_path('js/layouts/user-layout.tsx'));
    $map = file_get_contents(resource_path('js/lib/public-pages.ts'));

    foreach (['/privacy', '/terms', '/cookies', '/rewards-policy', '/about', '/contact', '/community-guidelines', '/how-it-works', '/advertising-disclosure', '/faq', '/how-to-use'] as $path) {
        expect($map)->toContain("'{$path}'");
    }

    expect($layout)->toContain('authLinks')->toContain('publicPages.privacy')->toContain('publicPages.terms')
        ->and($shell)->toContain('SidebarPolicyCard')->toContain('mobilePolicyLinks');
});

test('the browser-side filter keeps text nodes', function () {
    // DOMPurify drops every word of the page unless '#text' is allowed when KEEP_CONTENT is off.
    $source = file_get_contents(resource_path('js/lib/legal-html.ts'));

    expect($source)->toContain("'#text'");
});

test('legal documents in the database never shadow an unknown page', function () {
    LegalDocument::query()->create(['slug' => 'privacy', 'title' => 'Privacy Policy', 'content_html' => '<p>Custom</p>', 'published_at' => now()]);

    $this->get('/privacy')->assertInertia(fn ($page) => $page->where('isDefault', false));
    $this->get('/refunds')->assertNotFound();
});
