<?php

namespace App\Services\Ads;

use App\Models\AdActivity;
use App\Models\AdProvider;
use App\Models\AdSetting;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Services\WalletLedger;
use App\Support\Micros;

/**
 * Option B sandbox allocator: floor(1/3) of verified publisher revenue micros → user pending wallet cents.
 *
 * Credits pending only (not available), labelled SANDBOX, and only when the admin toggle is on.
 * Does not convert Google AdSense impressions into cash — only verified callback revenue on an activity.
 */
class UserRevenueShare
{
    public const ENTRY_TYPE = 'sandbox_revenue_share';

    public const REVERSAL_ENTRY_TYPE = 'sandbox_revenue_share_reversal';

    public function __construct(
        private readonly WalletLedger $wallet,
        private readonly ProviderComplianceGate $compliance,
    ) {}

    public function allocateIfEnabled(AdActivity $activity): ?LedgerEntry
    {
        if (! AdSetting::current()->user_revenue_share_enabled) {
            return null;
        }

        if ($activity->user_id === null || $activity->provider_transaction_id === null) {
            return null;
        }

        if ($activity->publisher_revenue_micros < 1 || ! $activity->earnsRewards()) {
            return null;
        }

        // GATE C2: do not create even pending cash-share without recorded cashout permission for that provider.
        $provider = AdProvider::query()->where('key', $activity->provider_key)->first();
        if ($provider === null || ! $this->compliance->allowsCashout($provider)) {
            return null;
        }

        $user = User::query()->find($activity->user_id);

        if ($user === null) {
            return null;
        }

        $shareCents = Micros::oneThirdUserShareCents($activity->publisher_revenue_micros);

        if ($shareCents < 1) {
            return null;
        }

        // Show the same floored cents the share was computed from, so the text never states a rounded-up amount
        // (e.g. 0.02) that the 1/3 calculation did not actually use (it used 0.01).
        $eligibleDollars = number_format(Micros::toCentsFloor($activity->publisher_revenue_micros) / 100, 2, '.', '');
        $shareDollars = number_format($shareCents / 100, 2, '.', '');

        return $this->wallet->creditPending(
            $user,
            $shareCents,
            self::ENTRY_TYPE,
            self::creditKey($activity),
            "SANDBOX revenue share (1/3 of {$eligibleDollars} USD publisher revenue) → \${$shareDollars} pending — not withdrawable cash.",
        );
    }

    /**
     * Take back the pending share when the provider reverses the transaction. Does nothing if no share was ever
     * allocated for it (feature off, no cashout permission, too small), and is safe to call more than once.
     */
    public function reverseIfAllocated(AdActivity $activity): ?LedgerEntry
    {
        if ($activity->user_id === null || $activity->provider_transaction_id === null) {
            return null;
        }

        // A reversal must reach the wallet even if the account was soft-deleted since the credit.
        $user = User::withTrashed()->find($activity->user_id);

        if ($user === null) {
            return null;
        }

        return $this->wallet->reversePendingCredit(
            $user,
            self::creditKey($activity),
            'revenue-share-reversal:'.$activity->provider_key.':'.$activity->provider_transaction_id,
            self::REVERSAL_ENTRY_TYPE,
            'SANDBOX revenue share reversed — the provider reversed this transaction.',
        );
    }

    private static function creditKey(AdActivity $activity): string
    {
        return 'revenue-share:'.$activity->provider_key.':'.$activity->provider_transaction_id;
    }
}
