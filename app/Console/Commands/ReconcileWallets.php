<?php

namespace App\Console\Commands;

use App\Models\LedgerEntry;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

#[Signature('wallets:reconcile')]
#[Description('Check every wallet against the ledger and open withdrawals (read-only; exits non-zero on any mismatch)')]
class ReconcileWallets extends Command
{
    /**
     * Invariants that must always hold:
     *  - no bucket (pending, available, reserved) is negative;
     *  - available + pending equals the sum of the user's ledger rows (reserve/release move money between
     *    available and reserved on both sides, a payout writes a zero row);
     *  - reserved equals the total of the user's open (pending or approved) withdrawal requests.
     *
     * It only reports. Fixing a mismatch is a human decision, because the right correction depends on why it happened.
     */
    public function handle(): int
    {
        $problems = [];
        $checked = 0;

        Wallet::query()->chunkById(200, function (Collection $wallets) use (&$problems, &$checked): void {
            $userIds = $wallets->pluck('user_id')->all();

            $ledgerTotals = LedgerEntry::query()
                ->whereIn('user_id', $userIds)
                ->selectRaw('user_id, sum(amount_cents) as total')
                ->groupBy('user_id')
                ->pluck('total', 'user_id');

            $openTotals = WithdrawalRequest::query()
                ->whereIn('user_id', $userIds)
                ->whereIn('status', ['pending', 'approved'])
                ->selectRaw('user_id, sum(amount_cents) as total')
                ->groupBy('user_id')
                ->pluck('total', 'user_id');

            foreach ($wallets as $wallet) {
                $checked++;

                foreach (['pending_cents', 'available_cents', 'reserved_cents'] as $bucket) {
                    if ($wallet->{$bucket} < 0) {
                        $problems[] = [$wallet->user_id, "{$bucket} is negative ({$wallet->{$bucket}})"];
                    }
                }

                $ledger = (int) ($ledgerTotals[$wallet->user_id] ?? 0);
                $held = $wallet->available_cents + $wallet->pending_cents;

                if ($ledger !== $held) {
                    $problems[] = [$wallet->user_id, "available + pending is {$held} but the ledger sums to {$ledger}"];
                }

                $open = (int) ($openTotals[$wallet->user_id] ?? 0);

                if ($wallet->reserved_cents !== $open) {
                    $problems[] = [$wallet->user_id, "reserved is {$wallet->reserved_cents} but open withdrawal requests total {$open}"];
                }
            }
        });

        if ($problems === []) {
            $this->info("Checked {$checked} wallet(s): all consistent.");

            return self::SUCCESS;
        }

        $this->table(['User', 'Problem'], $problems);
        $this->error(count($problems).' problem(s) across '.$checked.' wallet(s) checked.');

        return self::FAILURE;
    }
}
