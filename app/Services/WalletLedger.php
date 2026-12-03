<?php

namespace App\Services;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletLedger
{
    public const TYPE_WITHDRAWAL_RESERVED = 'withdrawal_reserved';

    public const TYPE_WITHDRAWAL_RELEASED = 'withdrawal_released';

    public const TYPE_WITHDRAWAL_PAID = 'withdrawal_paid';

    /**
     * Rows that only move money between a wallet's own buckets (or record a payout). They are never earnings and
     * must not be counted as credited or debited income in totals.
     *
     * @var list<string>
     */
    public const WITHDRAWAL_TYPES = [
        self::TYPE_WITHDRAWAL_RESERVED,
        self::TYPE_WITHDRAWAL_RELEASED,
        self::TYPE_WITHDRAWAL_PAID,
    ];

    /**
     * Post an immutable ledger row and update the available balance.
     */
    public function post(User $user, int $amountCents, string $type, string $idempotencyKey, string $description): LedgerEntry
    {
        return $this->once($idempotencyKey, function () use ($user, $amountCents, $type, $idempotencyKey, $description): LedgerEntry {
            $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing;
            }

            $wallet = Wallet::query()->lockForUpdate()->firstOrCreate(
                ['user_id' => $user->id],
                ['pending_cents' => 0, 'available_cents' => 0, 'reserved_cents' => 0],
            );

            $next = $wallet->available_cents + $amountCents;

            if ($next < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'The wallet does not have enough available balance.',
                ]);
            }

            $wallet->update(['available_cents' => $next]);

            return LedgerEntry::query()->create([
                'user_id' => $user->id,
                'entry_type' => $type,
                'amount_cents' => $amountCents,
                'idempotency_key' => $idempotencyKey,
                'description' => $description,
            ]);
        });
    }

    /**
     * Credit pending (not withdrawable) balance. Used for sandbox revenue-share allocations that must
     * never look like settled cash until an explicit confirmation path moves them to available.
     */
    public function creditPending(User $user, int $amountCents, string $type, string $idempotencyKey, string $description): LedgerEntry
    {
        return $this->once($idempotencyKey, function () use ($user, $amountCents, $type, $idempotencyKey, $description): LedgerEntry {
            $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($amountCents < 1) {
                throw ValidationException::withMessages([
                    'amount' => 'Pending credits must be at least one cent.',
                ]);
            }

            $wallet = Wallet::query()->lockForUpdate()->firstOrCreate(
                ['user_id' => $user->id],
                ['pending_cents' => 0, 'available_cents' => 0, 'reserved_cents' => 0],
            );

            $wallet->update(['pending_cents' => $wallet->pending_cents + $amountCents]);

            return LedgerEntry::query()->create([
                'user_id' => $user->id,
                'entry_type' => $type,
                'amount_cents' => $amountCents,
                'idempotency_key' => $idempotencyKey,
                'description' => $description,
            ]);
        });
    }

    /**
     * Take back a pending credit that the provider later reversed. Only pending money can be taken back here;
     * it never touches available or reserved, so a payout already in flight is not disturbed. Returns null when
     * the original credit does not exist (nothing was ever allocated, so there is nothing to reverse).
     *
     * The wallet is never driven below zero: if less than the original amount is still pending, only that part is
     * taken back and the description says so.
     */
    public function reversePendingCredit(User $user, string $originalKey, string $idempotencyKey, string $type, string $description): ?LedgerEntry
    {
        $original = LedgerEntry::query()->where('idempotency_key', $originalKey)->first();

        if ($original === null || $original->amount_cents < 1) {
            return null;
        }

        return $this->once($idempotencyKey, function () use ($user, $original, $idempotencyKey, $type, $description): LedgerEntry {
            $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing;
            }

            $wallet = Wallet::query()->lockForUpdate()->where('user_id', $user->id)->firstOrFail();

            $take = min($original->amount_cents, max(0, $wallet->pending_cents));

            $wallet->update(['pending_cents' => $wallet->pending_cents - $take]);

            return LedgerEntry::query()->create([
                'user_id' => $user->id,
                'entry_type' => $type,
                'amount_cents' => -$take,
                'idempotency_key' => $idempotencyKey,
                'description' => $take < $original->amount_cents
                    ? "{$description} Only {$take} of {$original->amount_cents} cents was still pending."
                    : $description,
            ]);
        });
    }

    /**
     * Move available funds into a withdrawal reserve.
     */
    public function reserve(User $user, int $amountCents, string $idempotencyKey): LedgerEntry
    {
        return $this->once($idempotencyKey, function () use ($user, $amountCents, $idempotencyKey): LedgerEntry {
            $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing;
            }

            $wallet = Wallet::query()->lockForUpdate()->firstOrCreate(
                ['user_id' => $user->id],
                ['pending_cents' => 0, 'available_cents' => 0, 'reserved_cents' => 0],
            );

            if ($amountCents < 1 || $wallet->available_cents < $amountCents) {
                throw ValidationException::withMessages([
                    'amount' => 'The wallet does not have enough available balance.',
                ]);
            }

            $wallet->update([
                'available_cents' => $wallet->available_cents - $amountCents,
                'reserved_cents' => $wallet->reserved_cents + $amountCents,
            ]);

            return LedgerEntry::query()->create([
                'user_id' => $user->id,
                'entry_type' => self::TYPE_WITHDRAWAL_RESERVED,
                'amount_cents' => -$amountCents,
                'idempotency_key' => $idempotencyKey,
                'description' => 'Withdrawal reserved.',
            ]);
        });
    }

    /**
     * Return a reserved withdrawal to the available balance.
     */
    public function releaseReserve(User $user, int $amountCents, string $idempotencyKey): LedgerEntry
    {
        return $this->once($idempotencyKey, function () use ($user, $amountCents, $idempotencyKey): LedgerEntry {
            $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing;
            }

            $wallet = $this->lockedWalletHolding($user, $amountCents);

            $wallet->update([
                'available_cents' => $wallet->available_cents + $amountCents,
                'reserved_cents' => $wallet->reserved_cents - $amountCents,
            ]);

            return LedgerEntry::query()->create([
                'user_id' => $user->id,
                'entry_type' => self::TYPE_WITHDRAWAL_RELEASED,
                'amount_cents' => $amountCents,
                'idempotency_key' => $idempotencyKey,
                'description' => 'Withdrawal reserve released.',
            ]);
        });
    }

    /**
     * Pay out a reserved withdrawal: the reserve leaves the wallet for good. Available and pending are untouched,
     * so the ledger sum (available + pending) stays correct; the zero-amount row is the audit record of the payout.
     */
    public function settleReserve(User $user, int $amountCents, string $idempotencyKey, string $description): LedgerEntry
    {
        return $this->once($idempotencyKey, function () use ($user, $amountCents, $idempotencyKey, $description): LedgerEntry {
            $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing;
            }

            $wallet = $this->lockedWalletHolding($user, $amountCents);

            $wallet->update(['reserved_cents' => $wallet->reserved_cents - $amountCents]);

            return LedgerEntry::query()->create([
                'user_id' => $user->id,
                'entry_type' => self::TYPE_WITHDRAWAL_PAID,
                'amount_cents' => 0,
                'idempotency_key' => $idempotencyKey,
                'description' => $description,
            ]);
        });
    }

    /**
     * Lock the user's wallet and make sure it really holds at least this much in reserve. A reserve can never go
     * negative: that would mean paying out or releasing money that was never set aside.
     */
    private function lockedWalletHolding(User $user, int $amountCents): Wallet
    {
        if ($amountCents < 1) {
            throw ValidationException::withMessages([
                'amount' => 'The amount must be at least one cent.',
            ]);
        }

        $wallet = Wallet::query()->lockForUpdate()->where('user_id', $user->id)->firstOrFail();

        if ($wallet->reserved_cents < $amountCents) {
            throw ValidationException::withMessages([
                'amount' => 'The wallet does not hold that much in reserve.',
            ]);
        }

        return $wallet;
    }

    /**
     * Run a ledger write in a transaction. If two requests with the same idempotency key race past the existence
     * check, the unique index rejects the second; return the winner's row instead of failing, so the operation
     * stays idempotent under concurrency.
     *
     * @param  Closure(): LedgerEntry  $callback
     */
    private function once(string $idempotencyKey, Closure $callback): LedgerEntry
    {
        try {
            return DB::transaction($callback, 5);
        } catch (UniqueConstraintViolationException $exception) {
            return LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first() ?? throw $exception;
        }
    }
}
