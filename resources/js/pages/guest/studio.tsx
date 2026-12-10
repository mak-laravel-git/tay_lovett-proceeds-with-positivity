import { Head, Link, router, usePage } from '@inertiajs/react';
import { Copy, Sparkle, UserPlus } from 'lucide-react';
import { Fragment, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { DisplayAdSlot, useBetweenAds } from '@/components/ads/display-ad-slot';
import { Reveal } from '@/components/motion/reveal';
import { QuoteVisual } from '@/components/quote-card';
import { WorkflowPanel } from '@/components/quote-workflow/workflow-panel';
import { Notice, PageTitle, Panel, Pill } from '@/components/ui-brand';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useClipboard } from '@/hooks/use-clipboard';
import { workflowApi } from '@/lib/workflow-api';
import type { Workflow } from '@/lib/workflow-api';

type Category = { id: number; name: string };

type GuestQuote = { id: string; text: string; category: string };

/** A guest's Create quote page: the quotes made in this session only, kept in the session and never saved. */
export default function GuestStudio({
    categories,
    quotes,
    remaining,
    workflow,
}: {
    categories: Category[];
    quotes: GuestQuote[];
    remaining: number;
    workflow: { active: Workflow | null; disclosure: string };
}) {
    const { site } = usePage().props;
    const [, copy] = useClipboard();
    const [categoryId, setCategoryId] = useState(
        categories[0] ? String(categories[0].id) : '',
    );
    const [run, setRun] = useState<Workflow | null>(workflow.active);
    const [starting, setStarting] = useState(false);
    const [startError, setStartError] = useState<string | null>(null);
    const completed = run?.state === 'completed';
    const showAd = useBetweenAds('studio_between', quotes.length);

    // The finished quote belongs in the list below, and the count of quotes left changes.
    useEffect(() => {
        if (completed) {
            router.reload({ only: ['quotes', 'remaining'] });
        }
    }, [completed]);

    const create = async () => {
        setStarting(true);
        setStartError(null);

        try {
            setRun(
                (await workflowApi(true).start(Number(categoryId))).workflow,
            );
        } catch (caught) {
            setStartError(
                caught instanceof Error
                    ? caught.message
                    : 'Could not start. Please try again.',
            );
        } finally {
            setStarting(false);
        }
    };

    return (
        <>
            <Head title="Quote Studio (guest)" />
            <PageTitle
                icon={Sparkle}
                title="AI Quote Studio"
                pill={`${remaining} guest quote${remaining === 1 ? '' : 's'} left`}
            />
            <Reveal>
                <Panel className="p-4">
                    <p className="text-sm text-muted-foreground">
                        {workflow.disclosure}
                    </p>
                    {run ? (
                        <WorkflowPanel
                            workflow={run}
                            onChange={setRun}
                            onClose={() => {
                                setRun(null);
                                router.reload();
                            }}
                        />
                    ) : remaining === 0 ? (
                        <div className="mt-5 grid gap-3">
                            <p className="text-sm font-bold" role="status">
                                You have used all your guest quotes.
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Create a free account to keep creating quotes,
                                publish them and earn rewards.
                            </p>
                            <Button asChild className="w-fit">
                                <Link href="/register">
                                    <UserPlus /> Create a free account
                                </Link>
                            </Button>
                        </div>
                    ) : (
                        <form
                            className="mt-5 grid gap-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                void create();
                            }}
                        >
                            <div className="grid gap-2">
                                <Label htmlFor="quote_category_id">
                                    Inspiration category
                                </Label>
                                <Select
                                    value={categoryId}
                                    onValueChange={setCategoryId}
                                    disabled={
                                        starting || categories.length === 0
                                    }
                                >
                                    <SelectTrigger
                                        id="quote_category_id"
                                        className="w-full bg-white"
                                    >
                                        <SelectValue placeholder="Select category" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories.map((category) => (
                                            <SelectItem
                                                key={category.id}
                                                value={String(category.id)}
                                            >
                                                {category.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            {startError ? (
                                <p
                                    className="text-sm text-brand-deep"
                                    role="alert"
                                >
                                    {startError}
                                </p>
                            ) : null}
                            <Button
                                className="h-11 w-fit rounded-[10px] px-5 font-black"
                                disabled={starting || categories.length === 0}
                                type="submit"
                            >
                                {starting ? <Spinner /> : <Sparkle />}
                                {starting ? 'Starting…' : 'Create quote'}
                            </Button>
                        </form>
                    )}
                </Panel>
            </Reveal>

            <div className="mt-4 flex items-center justify-between gap-2 px-3.5 pb-3.5 md:px-0.5">
                <h2 className="text-[17px] font-extrabold md:text-[19px]">
                    Quotes from this visit
                </h2>
            </div>

            {quotes.length === 0 ? (
                <p className="px-4 text-sm text-muted-foreground">
                    No quotes yet. Create one to get started.
                </p>
            ) : (
                quotes.map((quote, index) => (
                    <Fragment key={quote.id}>
                        <Reveal>
                            <article className="mb-3 overflow-hidden border-y bg-card md:mb-4 md:rounded-2xl md:border md:shadow-[0_6px_25px_rgba(6,23,35,0.08)]">
                                <header className="flex items-center gap-3 px-4 pt-4 pb-3">
                                    <span className="grid size-9 place-items-center rounded-full bg-sky-pale text-brand-deep">
                                        <Sparkle
                                            className="size-4"
                                            aria-hidden
                                        />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <strong className="block text-sm">
                                            {site.name}
                                        </strong>
                                        <small className="text-[11px] text-muted-foreground">
                                            AI-generated · {quote.category}
                                        </small>
                                    </div>
                                    <Pill>Not saved</Pill>
                                </header>

                                <QuoteVisual text={quote.text} index={index} />

                                <div className="flex items-center justify-between gap-1.5 px-3 py-2">
                                    <button
                                        type="button"
                                        onClick={async () => {
                                            if (await copy(quote.text)) {
                                                toast.success('Quote copied');
                                            }
                                        }}
                                        className="flex flex-1 items-center justify-center gap-2 rounded-lg px-1 py-2.5 text-xs font-bold text-muted-foreground transition-colors hover:bg-brand-soft hover:text-brand-deep min-[361px]:text-[13px]"
                                    >
                                        <Copy className="size-4" /> Copy
                                    </button>
                                </div>
                            </article>
                        </Reveal>
                        {/* Never beside a running flow, which may be showing a rewarded ad. */}
                        {run === null && showAd(index) ? (
                            <DisplayAdSlot location="studio_between" />
                        ) : null}
                    </Fragment>
                ))
            )}

            <div className="px-3 min-[761px]:px-0">
                <Notice>
                    You are using guest mode. Quotes made here are not saved,
                    cannot be published and earn no points; they disappear when
                    your visit ends. Log in or register to keep them.
                </Notice>
            </div>

            <DisplayAdSlot location="studio_below" />
        </>
    );
}
