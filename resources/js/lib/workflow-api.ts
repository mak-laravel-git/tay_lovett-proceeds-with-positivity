import { getJson, postJson } from '@/lib/ads-api';
import type { OffersResponse } from '@/lib/ads-api';

export type WorkflowState =
    | 'ad_before_survey'
    | 'survey'
    | 'generate'
    | 'generating'
    | 'ad_before_publish'
    | 'completed'
    | 'cancelled'
    | 'expired';

export type WorkflowStep = {
    key: string;
    label: string;
    status: 'done' | 'skipped' | 'current' | 'upcoming';
};

/** One run of the quote flow, as the server sees it. Mirrors App\Services\QuoteWorkflow\WorkflowPresenter. */
export type Workflow = {
    id: string;
    state: WorkflowState;
    active: boolean;
    /** True for a guest's run, which is kept in the session and never saved. */
    guest?: boolean;
    category: { id: number; name: string | null };
    steps: WorkflowStep[];
    survey: { awards_points: boolean; pending: boolean };
    /** Only present once the run is complete. */
    quote: { slug: string; text: string; status: string } | null;
    notice: string | null;
    can_cancel: boolean;
};

export type AdUnit = {
    attempt_id: string;
    ad_unit_path: string;
    load_timeout_seconds: number;
    min_watch_seconds: number;
};

export type AdEventName =
    | 'ready'
    | 'shown'
    | 'granted'
    | 'closed'
    | 'declined'
    | 'unavailable'
    | 'error';

type WorkflowResponse = { workflow: Workflow };

function createApi(prefix: string) {
    const base = (id: string) => `${prefix}/${id}`;

    return {
        start: (categoryId: number): Promise<WorkflowResponse> =>
            postJson<WorkflowResponse>(prefix, {
                quote_category_id: categoryId,
            }),
        fetch: (id: string): Promise<WorkflowResponse> =>
            getJson<WorkflowResponse>(base(id)),
        issueAd: (
            id: string,
        ): Promise<
            WorkflowResponse & { ad: AdUnit | null; message: string | null }
        > => postJson(`${base(id)}/ads/attempts`),
        reportAdEvent: (
            id: string,
            attemptId: string,
            event: AdEventName,
            detail?: string,
        ): Promise<WorkflowResponse & { message: string | null }> =>
            postJson(`${base(id)}/ads/attempts/${attemptId}/events`, {
                event,
                detail,
            }),
        generate: (id: string): Promise<WorkflowResponse> =>
            postJson<WorkflowResponse>(`${base(id)}/generate`),
        cancel: (id: string): Promise<WorkflowResponse> =>
            postJson<WorkflowResponse>(`${base(id)}/cancel`),
        offers: (
            id: string,
        ): Promise<
            OffersResponse & WorkflowResponse & { message: string | null }
        > => postJson(`${base(id)}/survey/offers`),
    };
}

const signedIn = createApi('/studio/workflow');
const guest = createApi('/guest/workflow');

/** The endpoints for a run: a guest's run lives in the session, a signed-in user's in the database. */
export const workflowApi = (isGuest?: boolean) => (isGuest ? guest : signedIn);

export const startWorkflow = signedIn.start;
export const fetchWorkflow = signedIn.fetch;
export const fetchWorkflowOffers = signedIn.offers;
