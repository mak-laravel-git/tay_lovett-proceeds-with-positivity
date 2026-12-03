<?php

namespace App\Http\Controllers;

use App\Enums\ActivityStatus;
use App\Enums\QuoteStatus;
use App\Models\AdActivity;
use App\Models\LedgerEntry;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalStatusNotification;
use App\Services\Ads\PointLedger;
use App\Services\WalletLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function wallet(Request $request): Response
    {
        $wallet = Wallet::query()->firstOrCreate(
            ['user_id' => $request->user()->id],
            ['pending_cents' => 0, 'available_cents' => 0, 'reserved_cents' => 0],
        );

        return Inertia::render('wallet/index', [
            'wallet' => [
                'pending_cents' => $wallet->pending_cents,
                'available_cents' => $wallet->available_cents,
                'reserved_cents' => $wallet->reserved_cents,
            ],
            'entries' => LedgerEntry::query()->where('user_id', $request->user()->id)->latest('id')->limit(20)->get([
                'entry_type', 'amount_cents', 'description', 'created_at',
            ]),
        ]);
    }

    /**
     * The signed-in user's own survey history and points. Every query is scoped to the authenticated user; no
     * route here accepts a user or activity id, so another user's records cannot be requested.
     */
    public function earnings(Request $request, PointLedger $points): Response
    {
        $user = $request->user();

        $validated = $request->validate([
            'provider' => ['nullable', 'string', 'in:tapresearch,wannads,theoremreach'],
        ]);

        $providerFilter = $validated['provider'] ?? null;

        $activities = AdActivity::query()
            ->with('consumedQuote:id,slug,text,status')
            ->where('user_id', $user->id)
            ->where('source', AdActivity::SOURCE_APP)
            ->when($providerFilter, fn ($query) => $query->where('provider_key', $providerFilter))
            ->latest('survey_started_at')
            ->latest('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (AdActivity $activity): array => [
                'id' => $activity->id,
                'survey' => $activity->offer_identifier,
                'provider' => $activity->provider_key,
                'started_at' => $activity->survey_started_at?->toIso8601String(),
                'completed_at' => $activity->provider_confirmed_at?->toIso8601String(),
                'status' => $activity->status->value,
                'points' => $activity->awarded_points,
                'reward_status' => $activity->reward_status->value,
                'purpose' => $activity->purpose?->label(),
                // What a completed survey paid for: the quote it unlocked, or null while it is still unspent or
                // the quote is still waiting for its last workflow step (its text must not be shown yet).
                'used_for' => $activity->consumedQuote === null || $activity->consumedQuote->status === QuoteStatus::AwaitingUnlock ? null : [
                    'slug' => $activity->consumedQuote->slug,
                    'text' => str($activity->consumedQuote->text)->limit(80)->toString(),
                ],
                'unspent' => $activity->purpose !== null
                    && $activity->status === ActivityStatus::Approved
                    && $activity->consumed_at === null,
            ]);

        return Inertia::render('earnings/index', [
            'points' => [
                'balance' => $points->balanceFor($user),
                'lifetime_earned' => $points->lifetimeEarnedFor($user),
            ],
            'activities' => $activities,
            'filters' => [
                'provider' => $providerFilter,
            ],
            'provider_options' => [
                ['value' => '', 'label' => 'All'],
                ['value' => 'tapresearch', 'label' => 'TapResearch'],
                ['value' => 'wannads', 'label' => 'Wannads'],
                ['value' => 'theoremreach', 'label' => 'TheoremReach'],
            ],
        ]);
    }

    public function withdrawals(Request $request): Response
    {
        $wallet = Wallet::query()->firstOrCreate(
            ['user_id' => $request->user()->id],
            ['pending_cents' => 0, 'available_cents' => 0, 'reserved_cents' => 0],
        );

        return Inertia::render('withdrawals/index', [
            'available_cents' => $wallet->available_cents,
            'requests' => WithdrawalRequest::query()
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->get(['id', 'amount_cents', 'status', 'destination_label', 'rejection_reason', 'created_at']),
        ]);
    }

    public function requestWithdrawal(Request $request, WalletLedger $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'destination_label' => ['required', 'string', 'max:80'],
        ]);

        $user = $request->user();

        // The request row and its balance reserve must succeed or fail together. If the reserve is refused
        // (not enough available balance) the whole transaction rolls back, so no orphan "pending" request can
        // be left behind for an administrator to approve, reject or pay.
        $withdrawal = DB::transaction(function () use ($user, $validated, $ledger): WithdrawalRequest {
            $withdrawal = WithdrawalRequest::query()->create([
                'user_id' => $user->id,
                'amount_cents' => $validated['amount_cents'],
                'destination_label' => $validated['destination_label'],
                'status' => 'pending',
            ]);

            $ledger->reserve($user, $withdrawal->amount_cents, 'withdrawal:'.$withdrawal->id);

            return $withdrawal;
        });

        // Only after the transaction is committed: a rolled-back request must never produce an email.
        rescue(fn () => $user->notify(new WithdrawalStatusNotification($withdrawal)));

        return back();
    }
}
