<?php

namespace App\Http\Controllers;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\QuoteCategory;
use App\Services\Guest\GuestQuoteFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public home page: every published quote, open to visitors, guests and signed-in users alike.
 */
class HomeController extends Controller
{
    private const PAGE_SIZE = 12;

    public function index(Request $request): Response
    {
        $page = $this->page(null, 1);

        return Inertia::render('home/index', [
            'quotes' => $page['quotes'],
            'next_page' => $page['next_page'],
            'total' => $page['total'],
            // Only categories that have a published quote are worth filtering by.
            'categories' => QuoteCategory::query()
                ->whereHas('quotes', fn ($quotes) => $quotes->where('status', QuoteStatus::Published->value))
                ->orderBy('name')
                ->pluck('name'),
            'guest_limit' => GuestQuoteFlow::SESSION_LIMIT,
        ]);
    }

    /**
     * The next batch of quotes, for the "Load more" button and the category filter.
     */
    public function more(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json($this->page($validated['category'] ?? null, (int) ($validated['page'] ?? 1)));
    }

    /**
     * @return array{quotes: list<array{slug: string, text: string, category: string}>, next_page: int|null, total: int}
     */
    private function page(?string $category, int $page): array
    {
        $query = Quote::query()
            ->with('category')
            ->where('status', QuoteStatus::Published->value)
            ->when($category !== null && $category !== '', fn ($quotes) => $quotes->whereHas(
                'category',
                fn ($categories) => $categories->where('name', $category),
            ))
            ->latest('published_at')
            ->latest('id');

        $paginated = $query->paginate(self::PAGE_SIZE, ['*'], 'page', $page);

        return [
            'quotes' => array_values($paginated->getCollection()
                ->map(fn (Quote $quote): array => [
                    'slug' => $quote->slug,
                    'text' => $quote->text,
                    'category' => $quote->category->name,
                ])
                ->all()),
            'next_page' => $paginated->hasMorePages() ? $page + 1 : null,
            'total' => $paginated->total(),
        ];
    }
}
