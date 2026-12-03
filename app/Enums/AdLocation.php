<?php

namespace App\Enums;

/**
 * Where a regular (display) ad can be mounted. Each location exists in the front end, so adding a new one needs
 * code. Admin, sign-in, dialog and survey-frame screens deliberately have none.
 */
enum AdLocation: string
{
    case FeedTop = 'feed_top';
    case FeedBetween = 'feed_between';
    case SavedTop = 'saved_top';
    case PublicQuoteBelow = 'public_quote_below';
    case StudioBelow = 'studio_below';
    case SidebarRight = 'sidebar_right';
    case EarnTop = 'earn_top';
    case FeedBelow = 'feed_below';
    case SavedBetween = 'saved_between';
    case PublicQuoteAbove = 'public_quote_above';
    case StudioBetween = 'studio_between';
    case EarningsTop = 'earnings_top';
    case EarningsBetween = 'earnings_between';
    case EarningsBelow = 'earnings_below';
    case WalletMiddle = 'wallet_middle';
    case WalletBelow = 'wallet_below';
    case HelpBetween = 'help_between';
    case SidebarLeft = 'sidebar_left';

    public function label(): string
    {
        return match ($this) {
            self::FeedTop => 'Feed: top of the page',
            self::FeedBetween => 'Feed: between quotes',
            self::SavedTop => 'Saved quotes: top of the page',
            self::PublicQuoteBelow => 'Public quote page: below the quote',
            self::StudioBelow => 'Quote Studio: bottom of the page',
            self::SidebarRight => 'Right sidebar (wide screens)',
            self::EarnTop => 'Earn Rewards: top of the page (check Google policy first)',
            self::FeedBelow => 'Feed: after the last quote',
            self::SavedBetween => 'Saved quotes: between quotes',
            self::PublicQuoteAbove => 'Public quote page: above the quote',
            self::StudioBetween => 'Quote Studio: between your quotes',
            self::EarningsTop => 'My Earnings: above the history',
            self::EarningsBetween => 'My Earnings: between history rows',
            self::EarningsBelow => 'My Earnings: bottom of the page',
            self::WalletMiddle => 'Wallet: between balances and activity',
            self::WalletBelow => 'Wallet: bottom of the page',
            self::HelpBetween => 'How to Use: between sections',
            self::SidebarLeft => 'Left menu (tall screens only, max 200x200)',
        };
    }

    /** The heading this area is listed under on the Ad placements page. */
    public function page(): string
    {
        return match ($this) {
            self::FeedTop, self::FeedBetween, self::FeedBelow => 'Feed',
            self::SavedTop, self::SavedBetween => 'Saved quotes',
            self::StudioBetween, self::StudioBelow => 'Quote Studio',
            self::PublicQuoteAbove, self::PublicQuoteBelow => 'Public quote page',
            self::EarnTop => 'Earn Rewards',
            self::EarningsTop, self::EarningsBetween, self::EarningsBelow => 'My Earnings',
            self::WalletMiddle, self::WalletBelow => 'Wallet',
            self::HelpBetween => 'How to Use',
            self::SidebarLeft, self::SidebarRight => 'Side menus',
        };
    }

    /** When the front end draws this area, if not always. Mirrors the conditions on each page. */
    public function note(): ?string
    {
        return match ($this) {
            self::FeedBetween, self::SavedBetween, self::HelpBetween => 'Repeats down the list; each unit sets how often.',
            self::FeedBelow => 'Only when the feed has quotes.',
            self::StudioBetween => 'Repeats down the list. Hidden while a quote is being created.',
            self::EarnTop => 'Only on the provider list. Check Google policy first.',
            self::EarningsTop, self::EarningsBelow => 'Only when there is earning history.',
            self::EarningsBetween => 'Repeats between history rows; each unit sets how often.',
            self::SidebarRight => 'Screens at least 1191px wide.',
            self::SidebarLeft => 'Screens at least 761px wide and 1080px tall. Never on Surveys or Quote Studio.',
            default => null,
        };
    }

    /** A page where the area can be seen. Null for the public quote page, whose address depends on the quote. */
    public function path(): ?string
    {
        return match ($this) {
            self::FeedTop, self::FeedBetween, self::FeedBelow, self::SidebarRight => '/feed',
            self::SavedTop, self::SavedBetween => '/saved',
            self::StudioBetween, self::StudioBelow => '/studio',
            self::PublicQuoteAbove, self::PublicQuoteBelow => null,
            self::EarnTop => '/surveys',
            self::EarningsTop, self::EarningsBetween, self::EarningsBelow => '/earnings',
            self::WalletMiddle, self::WalletBelow, self::SidebarLeft => '/wallet',
            self::HelpBetween => '/how-to-use',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $location): array => ['value' => $location->value, 'label' => $location->label()], self::cases());
    }
}
