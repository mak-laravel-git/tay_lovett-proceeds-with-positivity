<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalStatusNotification;
use App\Services\WalletLedger;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WithdrawalReviewController extends Controller
{
    private const STATUSES = ['pending', 'approved', 'paid', 'rejected'];

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', self::STATUSES)],
        ]);

        $status = $validated['status'] ?? null;

        $requests = WithdrawalRequest::query()
            ->with('user:id,name,email')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (WithdrawalRequest $withdrawal): array => [
                'id' => $withdrawal->id,
                'amount_cents' => $withdrawal->amount_cents,
                'status' => $withdrawal->status,
                'destination_label' => $withdrawal->destination_label,
                'external_reference' => $withdrawal->external_reference,
                'rejection_reason' => $withdrawal->rejection_reason,
                'created_at' => $withdrawal->created_at?->toDateTimeString(),
                'user' => $withdrawal->user === null
                    ? null
                    : [
                        'id' => $withdrawal->user->id,
                        'name' => $withdrawal->user->name,
                        'email' => $withdrawal->user->email,
                        'restricted' => $withdrawal->user->isRestricted() || $withdrawal->user->trashed(),
                    ],
            ]);

        $counts = WithdrawalRequest::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('admin/withdrawals', [
            'requests' => $requests,
            'filters' => ['status' => $status],
            'stats' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'paid' => (int) ($counts['paid'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
        ]);
    }

    public function approve(Request $request, WithdrawalRequest $withdrawal): RedirectResponse
    {
        $this->transition($withdrawal, ['pending'], function (WithdrawalRequest $locked) use ($request): void {
            $this->assertOwnerCanBePaid($locked);

            $locked->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
        });

        $this->notifyOwner($withdrawal);

        return back();
    }

    /**
     * Rejecting is always allowed for an open request, even when the account is banned or deleted, because it only
     * gives the reserved money back to the owner's available balance.
     */
    public function reject(Request $request, WithdrawalRequest $withdrawal, WalletLedger $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $refunded = false;

        $this->transition($withdrawal, ['pending', 'approved'], function (WithdrawalRequest $locked) use ($request, $validated, $ledger, &$refunded): void {
            // A request created before request-and-reserve became atomic can exist without any reserved money.
            // There is nothing to give back for it; closing it must not invent a refund.
            if ($this->hasReserve($locked)) {
                $ledger->releaseReserve($locked->user, $locked->amount_cents, 'withdrawal-release:'.$locked->id);
                $refunded = true;
            }

            $locked->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'rejected_at' => now(),
                'rejection_reason' => $validated['rejection_reason'] ?? null,
            ]);
        });

        // The email only says the money came back when it really did.
        $this->notifyOwner($withdrawal, $refunded);

        return back();
    }

    public function paid(Request $request, WithdrawalRequest $withdrawal, WalletLedger $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'external_reference' => ['required', 'string', 'max:120'],
        ]);

        $this->transition($withdrawal, ['approved'], function (WithdrawalRequest $locked) use ($request, $validated, $ledger): void {
            $this->assertOwnerCanBePaid($locked);

            $ledger->settleReserve(
                $locked->user,
                $locked->amount_cents,
                'withdrawal-paid:'.$locked->id,
                'Withdrawal paid out (ref '.$validated['external_reference'].').',
            );

            $locked->update([
                'status' => 'paid',
                'external_reference' => $validated['external_reference'],
                'reviewed_by' => $request->user()->id,
                'paid_at' => now(),
            ]);
        });

        $this->notifyOwner($withdrawal);

        return back();
    }

    /**
     * Tell the owner about the new status, after the transaction committed. A closed account gets no email,
     * and a mail problem never undoes or blocks the review.
     */
    private function notifyOwner(WithdrawalRequest $withdrawal, bool $refunded = true): void
    {
        $withdrawal->refresh();
        $owner = $withdrawal->user;

        if ($owner === null || $owner->trashed()) {
            return;
        }

        rescue(fn () => $owner->notify(new WithdrawalStatusNotification($withdrawal, $refunded)));
    }

    /**
     * Run a status change under a row lock. The status is read again from the locked row, so two reviewers acting
     * at the same moment cannot both pass the check (double payout, or paying a request that was just rejected).
     *
     * @param  list<string>  $allowedFrom
     * @param  Closure(WithdrawalRequest): void  $apply
     */
    private function transition(WithdrawalRequest $withdrawal, array $allowedFrom, Closure $apply): void
    {
        DB::transaction(function () use ($withdrawal, $allowedFrom, $apply): void {
            $locked = WithdrawalRequest::query()->lockForUpdate()->findOrFail($withdrawal->id);

            abort_unless(in_array($locked->status, $allowedFrom, true), 422, 'This withdrawal can no longer be changed this way.');

            $apply($locked);
        });
    }

    /**
     * Whether the money for this request was actually set aside when it was made.
     */
    private function hasReserve(WithdrawalRequest $withdrawal): bool
    {
        return LedgerEntry::query()->where('idempotency_key', 'withdrawal:'.$withdrawal->id)->exists();
    }

    private function assertOwnerCanBePaid(WithdrawalRequest $withdrawal): void
    {
        abort_unless(
            $this->hasReserve($withdrawal),
            422,
            'No funds were reserved for this request, so it cannot be approved or paid. Reject it to close it.',
        );

        $owner = $withdrawal->user;

        abort_if(
            $owner === null || $owner->trashed() || $owner->isRestricted(),
            422,
            'The account is banned, suspended or deleted. Reject the request to return the funds instead.',
        );
    }
}
