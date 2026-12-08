<?php

namespace App\Services\GoogleAds;

use App\Enums\AdLocation;
use App\Enums\AdNetwork;
use App\Enums\AdPlacementKind;
use App\Models\AdPlacement;
use App\Models\GoogleAdSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The regular (display) ads a page may show, and the switched-on areas that have none (the page draws an empty
 * box there). These are independent of the quote workflow, and never appear on administration or sign-in screens.
 */
class DisplayAds
{
    /** Request paths that never carry ads. */
    private const EXCLUDED_PATHS = [
        'admin', 'admin/*', 'login', 'register', 'forgot-password', 'reset-password*', 'verify*', 'email/*',
        'two-factor-challenge', 'confirm-access/*', 'user/*', 'settings', 'settings/*', 'surveys/return/*',
    ];

    /**
     * @return array{client: string|null, test_mode: bool, placements: list<array<string, mixed>>, empty_areas: list<string>}|null
     */
    public function forRequest(Request $request): ?array
    {
        if ($request->is(...self::EXCLUDED_PATHS)) {
            return null;
        }

        // Read without creating the row: this runs on every page.
        $settings = GoogleAdSetting::query()->first();

        if ($settings === null || ! $settings->display_enabled) {
            return null;
        }

        $placements = array_values(AdPlacement::query()
            ->active(AdPlacementKind::Display)
            ->get()
            // A switched-off area is never sent to the browser, whatever its units say.
            ->filter(fn (AdPlacement $placement): bool => $placement->location !== null && $settings->allowsLocation($placement->location))
            ->map(fn (AdPlacement $placement): ?array => $this->present($placement, $settings))
            ->filter()
            ->all());

        $emptyAreas = $this->emptyAreas($settings, array_column($placements, 'location'));

        return $placements === [] && $emptyAreas === [] ? null : [
            'client' => $settings->publisherClientId() ?: null,
            'test_mode' => $settings->test_mode,
            'placements' => $placements,
            'empty_areas' => $emptyAreas,
        ];
    }

    /**
     * Areas that are switched on but have no ad unit to request: none added, or all disabled or incomplete.
     *
     * @param  array<int, mixed>  $served  The locations that do have a unit.
     * @return list<string>
     */
    private function emptyAreas(GoogleAdSetting $settings, array $served): array
    {
        $empty = [];

        foreach (AdLocation::cases() as $location) {
            if ($settings->allowsLocation($location) && ! in_array($location->value, $served, true)) {
                $empty[] = $location->value;
            }
        }

        return $empty;
    }

    /**
     * Why an area does or does not show ads, for the Ad placements page.
     *
     * @param  Collection<int, AdPlacement>  $units  The regular units configured for this area.
     * @return 'live'|'area_off'|'display_off'|'no_unit'|'unit_off'|'incomplete'
     */
    public function status(AdLocation $location, Collection $units, GoogleAdSetting $settings): string
    {
        $enabled = $units->where('is_enabled', true);

        return match (true) {
            ! $settings->allowsLocation($location) => 'area_off',
            ! $settings->display_enabled => 'display_off',
            $units->isEmpty() => 'no_unit',
            $enabled->isEmpty() => 'unit_off',
            $enabled->every(fn (AdPlacement $unit): bool => $this->present($unit, $settings) === null) => 'incomplete',
            default => 'live',
        };
    }

    /**
     * Null when the placement is not complete enough to request an ad.
     *
     * @return array<string, mixed>|null
     */
    private function present(AdPlacement $placement, GoogleAdSetting $settings): ?array
    {
        if ($placement->location === null) {
            return null;
        }

        $path = null;
        $slot = null;

        if ($placement->network === AdNetwork::AdSense) {
            $slot = $placement->adsense_slot_id;

            if (blank($slot) || blank($settings->publisherClientId())) {
                return null;
            }
        } else {
            $path = $settings->test_mode ? GoogleAdSetting::TEST_DISPLAY_UNIT : $placement->ad_unit_path;

            if (blank($path)) {
                return null;
            }
        }

        return [
            'id' => $placement->id,
            'location' => $placement->location->value,
            'network' => $placement->network->value,
            'ad_unit_path' => $path,
            'adsense_slot_id' => $slot,
            'sizes' => $this->sizes($placement->sizes),
            'devices' => $placement->devices->value,
            'min_height' => $placement->min_height,
            'every_n' => $placement->every_n,
        ];
    }

    /**
     * @param  list<string>|null  $sizes  Values such as "300x250".
     * @return list<array{0: int, 1: int}>
     */
    private function sizes(?array $sizes): array
    {
        $parsed = [];

        foreach ($sizes ?? [] as $size) {
            if (preg_match('/^(\d{1,4})x(\d{1,4})$/', $size, $parts) === 1) {
                $parsed[] = [(int) $parts[1], (int) $parts[2]];
            }
        }

        return $parsed;
    }
}
