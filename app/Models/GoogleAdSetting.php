<?php

namespace App\Models;

use App\Enums\AdLocation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Single-row settings for Google ads (same pattern as AdSetting).
 *
 * @property bool $rewarded_enabled
 * @property bool $display_enabled
 * @property bool $test_mode
 * @property string|null $adsense_client_id
 * @property string|null $gam_network_code
 * @property string|null $ads_txt
 * @property list<string>|null $disabled_locations
 */
#[Fillable(['rewarded_enabled', 'display_enabled', 'adsense_client_id', 'gam_network_code', 'test_mode', 'ads_txt'])]
class GoogleAdSetting extends Model
{
    /** Google's own sample units, used while test mode is on. */
    public const TEST_REWARDED_UNIT = '/22639388115/rewarded_web_example';

    public const TEST_DISPLAY_UNIT = '/6355419/Travel';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rewarded_enabled' => 'boolean',
            'display_enabled' => 'boolean',
            'test_mode' => 'boolean',
            'disabled_locations' => 'array',
        ];
    }

    /** Whether an administrator has left this page area switched on. Areas are on unless switched off. */
    public function allowsLocation(AdLocation $location): bool
    {
        return ! in_array($location->value, $this->disabled_locations ?? [], true);
    }

    public static function current(): self
    {
        $settings = self::query()->firstOrCreate([]);

        return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;
    }

    /**
     * Publisher id for the page head and ad units. A stored id wins; otherwise the built-in publisher in config.
     */
    public function publisherClientId(): string
    {
        return self::validClientId($this->adsense_client_id) ?? self::fallbackClientId();
    }

    /** Publisher id without loading a settings row. A stored id wins; otherwise the built-in publisher. */
    public static function resolvedClientId(): string
    {
        return self::validClientId(self::query()->value('adsense_client_id')) ?? self::fallbackClientId();
    }

    /**
     * ads.txt body. Stored lines win; an empty field publishes the built-in line.
     */
    public static function resolvedAdsTxt(): string
    {
        $stored = trim((string) self::query()->value('ads_txt'));

        return $stored !== '' ? $stored : trim((string) config('adsense.ads_txt'));
    }

    public static function fallbackClientId(): string
    {
        return self::validClientId(config('adsense.client_id')) ?? '';
    }

    private static function validClientId(mixed $clientId): ?string
    {
        $clientId = trim((string) $clientId);

        return preg_match('/^ca-pub-\d{10,20}$/', $clientId) === 1 ? $clientId : null;
    }
}
