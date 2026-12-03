<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The public information pages (Privacy Policy, Terms, Cookie Policy, Rewards Policy, About, Contact, Community
 * Guidelines, How It Works, Advertising Disclosure and FAQ).
 *
 * The text lives in resources/legal/{slug}.md and is shown until an administrator publishes their own version of
 * a page. It is written in Markdown, turned into HTML here and filtered again by LegalHtmlSanitizer before any
 * visitor sees it. Change the facts in a file whenever the real behaviour of the site changes, and keep the
 * effective date in the file in step.
 */
class LegalDefaults
{
    /**
     * The version label recorded when someone agrees to the Terms and Privacy Policy, until an administrator
     * publishes a new version of either page.
     */
    public const BASELINE_VERSION = '2026-12-01';

    /**
     * Every page, in the order it is listed. `group` places it in the public footer.
     *
     * @var array<string, array{title: string, group: string, description: string}>
     */
    private const PAGES = [
        'privacy' => [
            'title' => 'Privacy Policy',
            'group' => 'Legal',
            'description' => 'What information Proceeds With Positivity collects, how it is used and shared, and how to make a privacy request.',
        ],
        'terms' => [
            'title' => 'Terms and Conditions',
            'group' => 'Legal',
            'description' => 'The rules for using Proceeds With Positivity: accounts, AI quotes, advertising, rewards and withdrawals.',
        ],
        'cookies' => [
            'title' => 'Cookie Policy',
            'group' => 'Legal',
            'description' => 'How cookies and similar technologies are used for login, preferences, advertising and survey providers.',
        ],
        'rewards-policy' => [
            'title' => 'Rewards, Earnings & Withdrawal Policy',
            'group' => 'Earning',
            'description' => 'How rewards are verified, how wallet statuses work and what to expect from withdrawals.',
        ],
        'about' => [
            'title' => 'About Proceeds With Positivity',
            'group' => 'Explore',
            'description' => 'An online space for inspirational quotes, AI-assisted quote creation and optional third-party surveys.',
        ],
        'contact' => [
            'title' => 'Contact Us',
            'group' => 'Support',
            'description' => 'How to reach us for support, reward questions, privacy requests and content reports.',
        ],
        'community-guidelines' => [
            'title' => 'Community Guidelines',
            'group' => 'Support',
            'description' => 'The rules for creating, publishing and sharing content on Proceeds With Positivity.',
        ],
        'how-it-works' => [
            'title' => 'How It Works',
            'group' => 'Explore',
            'description' => 'From creating an account to quotes, surveys, the wallet and withdrawals: what happens at each step.',
        ],
        'advertising-disclosure' => [
            'title' => 'Advertising and Third-Party Disclosure',
            'group' => 'Earning',
            'description' => 'The difference between standard advertisements and provider-verified survey rewards.',
        ],
        'faq' => [
            'title' => 'Frequently Asked Questions',
            'group' => 'Explore',
            'description' => 'Short answers about quotes, advertising, rewards, withdrawals, data and support.',
        ],
    ];

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(self::PAGES);
    }

    public static function exists(string $slug): bool
    {
        return isset(self::PAGES[$slug]);
    }

    public static function title(string $slug): string
    {
        return self::PAGES[$slug]['title'] ?? ucfirst($slug);
    }

    public static function description(string $slug): string
    {
        return self::PAGES[$slug]['description'] ?? '';
    }

    public static function group(string $slug): ?string
    {
        return self::PAGES[$slug]['group'] ?? null;
    }

    /**
     * The built-in text of a page as HTML. Empty for an unknown page or a missing file.
     */
    public static function html(string $slug): string
    {
        $path = resource_path('legal/'.$slug.'.md');

        if (! self::exists($slug) || ! File::isFile($path)) {
            return '';
        }

        // Str::markdown is GitHub-flavoured already, which also turns bare web addresses into links.
        return trim(Str::markdown(File::get($path), ['html_input' => 'strip', 'allow_unsafe_links' => false]));
    }
}
