<?php

namespace App\Http\Controllers;

use App\Models\QuoteCategory;
use App\Services\Guest\GuestQuoteFlow;
use App\Services\Guest\GuestSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Temporary guest access: view quotes and create a few, with nothing saved. A guest is only a session flag.
 */
class GuestController extends Controller
{
    /**
     * Continue as a guest. A signed-in user has no use for it.
     */
    public function start(Request $request, GuestSession $guest): RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('home');
        }

        if (! $guest->active()) {
            $guest->start();
        }

        return redirect()->route('home');
    }

    public function leave(GuestSession $guest): RedirectResponse
    {
        $guest->end();

        return redirect()->route('home');
    }

    /**
     * The guest's Create quote page. The quotes listed are only those made in this session.
     */
    public function studio(GuestQuoteFlow $flow): Response
    {
        $active = $flow->active();

        return Inertia::render('guest/studio', [
            'categories' => QuoteCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'quotes' => array_map(fn (array $quote): array => [
                'id' => $quote['id'],
                'text' => $quote['text'],
                'category' => $quote['category'],
            ], $flow->quotes()),
            'remaining' => $flow->remaining(),
            'workflow' => [
                'active' => $active === null ? null : $flow->present($active),
                'disclosure' => $flow->disclosure(),
            ],
        ]);
    }
}
