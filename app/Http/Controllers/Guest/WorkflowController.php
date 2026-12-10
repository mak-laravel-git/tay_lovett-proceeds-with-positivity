<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Models\QuoteCategory;
use App\Services\Guest\GuestQuoteFlow;
use App\Services\QuoteWorkflow\RewardedAdService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The JSON endpoints behind a guest's "Create quote" flow. They answer in the same shape as the signed-in flow so
 * the same page components run it. The run lives in the session; nothing here touches the database except the
 * AI cost records.
 */
class WorkflowController extends Controller
{
    public function __construct(private readonly GuestQuoteFlow $flow) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'quote_category_id' => ['required', 'integer', Rule::exists('quote_categories', 'id')->where('is_active', true)],
        ]);

        $category = QuoteCategory::query()->whereKey($validated['quote_category_id'])->firstOrFail();

        return $this->respond($this->flow->start($category, (string) $request->ip()));
    }

    public function show(string $workflow): JsonResponse
    {
        return $this->respond($this->run($workflow));
    }

    /**
     * Get the ad to show for the current step.
     */
    public function issueAd(string $workflow): JsonResponse
    {
        $prepared = $this->flow->prepareAd($this->run($workflow));

        return $this->respond($prepared['run'], ['ad' => $prepared['ad'], 'message' => $prepared['message']]);
    }

    /**
     * The page reports what happened to the ad it was given.
     */
    public function adEvent(Request $request, string $workflow, string $attempt): JsonResponse
    {
        $validated = $request->validate([
            'event' => ['required', Rule::in(RewardedAdService::EVENTS)],
            'detail' => ['nullable', 'string', 'max:191'],
        ]);

        $result = $this->flow->handleAdEvent($this->run($workflow), $attempt, $validated['event'], (string) $request->ip());

        return $this->respond($result['run'], ['message' => $result['message']]);
    }

    public function generate(Request $request, string $workflow): JsonResponse
    {
        return $this->respond($this->flow->generate($this->run($workflow), (string) $request->ip()));
    }

    public function cancel(string $workflow): JsonResponse
    {
        return $this->respond($this->flow->cancel($this->run($workflow)));
    }

    /**
     * @return array<string, mixed>
     */
    private function run(string $id): array
    {
        $run = $this->flow->find($id);

        abort_if($run === null, 404);

        return $run;
    }

    /**
     * @param  array<string, mixed>  $run
     * @param  array<string, mixed>  $extra
     */
    private function respond(array $run, array $extra = []): JsonResponse
    {
        return response()->json([...$extra, 'workflow' => $this->flow->present($run)]);
    }
}
