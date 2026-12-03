<?php

namespace App\Http\Controllers\Admin\GoogleAds;

use App\Enums\AdLocation;
use App\Enums\AdPlacementKind;
use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Models\AdPlacement;
use App\Models\GoogleAdSetting;
use App\Models\Quote;
use App\Services\GoogleAds\DisplayAds;
use App\Services\QuoteWorkflow\WorkflowLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every page area that can show a regular ad, each with its own on/off switch, plus the master switch.
 */
class AreaController extends Controller
{
    public function __construct(private readonly WorkflowLogger $logger) {}

    public function index(DisplayAds $ads): Response
    {
        $settings = GoogleAdSetting::current();
        $units = AdPlacement::query()
            ->where('kind', AdPlacementKind::Display->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (AdPlacement $placement): string => $placement->location->value ?? '');
        $quote = Quote::query()->where('status', QuoteStatus::Published)->latest('published_at')->first();

        $groups = [];

        foreach (AdLocation::cases() as $location) {
            $configured = $units->get($location->value, collect());
            $isQuotePage = in_array($location, [AdLocation::PublicQuoteAbove, AdLocation::PublicQuoteBelow], true);

            $groups[$location->page()][$location->value] = [
                'location' => $location->value,
                'label' => $location->label(),
                'note' => $location->note(),
                'path' => $isQuotePage && $quote !== null ? route('quotes.public', $quote, false) : $location->path(),
                'is_enabled' => $settings->allowsLocation($location),
                'status' => $ads->status($location, $configured, $settings),
                'units' => $configured->map(fn (AdPlacement $unit): array => [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'devices' => $unit->devices->value,
                    'is_enabled' => $unit->is_enabled,
                ])->values()->all(),
            ];
        }

        return Inertia::render('admin/google-ads/areas', [
            'groups' => collect($groups)->map(fn (array $areas, string $page): array => [
                'page' => $page,
                'areas' => array_values($areas),
            ])->values()->all(),
            'display_enabled' => $settings->display_enabled,
            'test_mode' => $settings->test_mode,
        ]);
    }

    public function update(Request $request, AdLocation $location): RedirectResponse
    {
        $request->validate(['is_enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('is_enabled');
        $id = GoogleAdSetting::current()->id;

        // The areas share one column, so two quick changes must not overwrite each other.
        $changed = DB::transaction(function () use ($id, $location, $enabled): bool {
            $settings = GoogleAdSetting::query()->lockForUpdate()->findOrFail($id);

            if ($settings->allowsLocation($location) === $enabled) {
                return false;
            }

            $disabled = $settings->disabled_locations ?? [];
            $settings->disabled_locations = $enabled
                ? array_values(array_diff($disabled, [$location->value]))
                : [...$disabled, $location->value];

            return $settings->save();
        });

        if ($changed) {
            $this->logger->log(WorkflowLogger::ADMIN, 'ad_area_updated', context: [
                'location' => $location->value,
                'enabled' => $enabled,
            ], userId: $request->user()->id);
        }

        return $this->done($enabled ? 'Ad area switched on.' : 'Ad area switched off.');
    }

    public function display(Request $request): RedirectResponse
    {
        $request->validate(['is_enabled' => ['required', 'boolean']]);
        $settings = GoogleAdSetting::current()->fill(['display_enabled' => $request->boolean('is_enabled')]);

        if ($settings->isDirty()) {
            $settings->save();
            $this->logger->log(WorkflowLogger::ADMIN, 'google_ads_settings_updated', context: ['changed' => ['display_enabled']], userId: $request->user()->id);
        }

        return $this->done($settings->display_enabled ? 'Regular ads switched on.' : 'Regular ads switched off.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
