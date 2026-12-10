import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, LogIn, PenLine, Sparkle } from 'lucide-react';
import { motion } from 'motion/react';
import { Fragment, useState } from 'react';
import { DisplayAdSlot, useBetweenAds } from '@/components/ads/display-ad-slot';
import { PublicQuoteCard } from '@/components/public-quote-card';
import type { PublicQuote } from '@/components/public-quote-card';
import { ShareDialog } from '@/components/share-dialog';
import { Pill } from '@/components/ui-brand';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAdBreak } from '@/hooks/use-ad-break';
import { getJson } from '@/lib/ads-api';
import { cn } from '@/lib/utils';

type QuotePage = {
    quotes: PublicQuote[];
    next_page: number | null;
    total: number;
};

type Props = QuotePage & {
    categories: string[];
    guest_limit: number;
};

const heroButton =
    'inline-flex items-center gap-2 rounded-[10px] px-4 py-2.5 text-sm font-black shadow-[0_4px_12px_rgba(0,0,0,0.1)]';

/** Every published quote, open to anyone. Save and Generate Ad match the signed-in feed; guests are sent to log in when they tap them. */
export default function Home({
    quotes,
    next_page,
    total,
    categories,
    guest_limit,
}: Props) {
    const { auth, guest } = usePage().props;
    const [list, setList] = useState(quotes);
    const [nextPage, setNextPage] = useState(next_page);
    const [count, setCount] = useState(total);
    const [category, setCategory] = useState('All');
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [sharing, setSharing] = useState<PublicQuote | null>(null);
    const showAd = useBetweenAds('feed_between', list.length);
    const signedIn = Boolean(auth.user);
    // Same survey break as the signed-in feed; guests never reach start() — the card sends them to log in first.
    const adBreak = useAdBreak();

    const load = async (nextCategory: string, page: number) => {
        setLoading(true);
        setFailed(false);

        try {
            const query = new URLSearchParams({ page: String(page) });

            if (nextCategory !== 'All') {
                query.set('category', nextCategory);
            }

            const result = await getJson<QuotePage>(
                `/home/quotes?${query.toString()}`,
            );

            setList((current) =>
                page === 1 ? result.quotes : [...current, ...result.quotes],
            );
            setNextPage(result.next_page);
            setCount(result.total);
        } catch {
            setFailed(true);
        } finally {
            setLoading(false);
        }
    };

    const choose = (value: string) => {
        setCategory(value);
        void load(value, 1);
    };

    return (
        <>
            <Head title="Home" />

            <motion.section
                className="relative mx-3 mb-4 overflow-hidden rounded-2xl border-l-4 border-brand bg-hero p-5 text-white md:mx-0 md:px-7 md:py-6"
                initial={{ opacity: 0, transform: 'translateY(20px)' }}
                animate={{ opacity: 1, transform: 'translateY(0px)' }}
                transition={{ duration: 0.5, ease: 'easeOut' }}
            >
                <span
                    aria-hidden
                    className="pointer-events-none absolute -top-8 right-4 text-white/10"
                >
                    <Sparkle className="size-44 fill-current stroke-0" />
                </span>
                <div className="text-[10px] font-black tracking-[2px] text-brand-glow uppercase">
                    A better thought, a brighter day
                </div>
                <h1 className="my-2 text-[25px] leading-[1.16] font-extrabold md:text-[28px]">
                    Good words.
                    <br />
                    <em className="text-sky-light not-italic">Bright minds.</em>
                    <br />
                    Real impact.
                </h1>
                <p className="mb-4 max-w-[460px] text-xs text-sky-wash md:text-[13px]">
                    Read thoughtful, AI-generated inspiration. No account is
                    needed to look around.
                </p>
                <div className="flex flex-wrap gap-2">
                    {signedIn ? (
                        <Link
                            href={auth.is_administrator ? '/admin' : '/feed'}
                            className={cn(
                                heroButton,
                                'bg-brand text-white hover:bg-brand-hover',
                            )}
                        >
                            {auth.is_administrator
                                ? 'Go to admin'
                                : 'Go to my feed'}{' '}
                            <ArrowRight className="size-4" />
                        </Link>
                    ) : guest ? (
                        <Link
                            href="/guest/studio"
                            className={cn(
                                heroButton,
                                'bg-brand text-white hover:bg-brand-hover',
                            )}
                        >
                            <PenLine className="size-4" /> Create a quote
                        </Link>
                    ) : (
                        <>
                            <Link
                                href="/login"
                                className={cn(
                                    heroButton,
                                    'bg-brand text-white hover:bg-brand-hover',
                                )}
                            >
                                <LogIn className="size-4" /> Log in
                            </Link>
                            <button
                                type="button"
                                onClick={() => router.post('/guest')}
                                className={cn(
                                    heroButton,
                                    'border border-white/30 bg-white/10 text-white hover:bg-white/20',
                                )}
                            >
                                <PenLine className="size-4" /> Continue as guest
                            </button>
                        </>
                    )}
                </div>
                {!signedIn ? (
                    <p className="mt-3 max-w-[460px] text-[11px] text-sky-wash/80">
                        Guests can create up to {guest_limit} quotes. They are
                        not saved and earn no points.
                    </p>
                ) : null}
            </motion.section>

            <DisplayAdSlot location="feed_top" />

            <div className="flex flex-wrap items-center justify-between gap-2 px-3.5 pb-3.5 md:px-0.5">
                <div className="flex items-center gap-2">
                    <h2 className="text-[17px] font-extrabold md:text-[19px]">
                        Inspiration for everyone
                    </h2>
                    <Pill>
                        {count.toLocaleString()} quote{count === 1 ? '' : 's'}
                    </Pill>
                </div>
                {categories.length > 0 ? (
                    <div className="flex max-w-full gap-1.5 overflow-x-auto">
                        {['All', ...categories].map((name) => (
                            <button
                                key={name}
                                type="button"
                                disabled={loading}
                                onClick={() => choose(name)}
                                className={cn(
                                    'shrink-0 rounded-full border px-3 py-1.5 text-xs font-bold transition-colors max-[360px]:px-2.5',
                                    category === name
                                        ? 'border-brand bg-brand text-white'
                                        : 'border-line bg-card text-muted-foreground hover:bg-brand-soft',
                                )}
                            >
                                {name}
                            </button>
                        ))}
                    </div>
                ) : null}
            </div>

            {list.length === 0 && !loading ? (
                <p className="px-4 text-sm text-muted-foreground">
                    No published quotes yet.
                </p>
            ) : null}

            {list.map((quote, index) => (
                <Fragment key={quote.slug}>
                    <PublicQuoteCard
                        quote={quote}
                        index={index}
                        onShare={setSharing}
                        onGenerateAd={adBreak.start}
                    />
                    {showAd(index) ? (
                        <DisplayAdSlot location="feed_between" />
                    ) : null}
                </Fragment>
            ))}

            {failed ? (
                <p className="px-4 pb-3 text-sm text-brand-deep" role="alert">
                    Quotes could not be loaded. Please try again.
                </p>
            ) : null}

            {loading || nextPage !== null ? (
                <div className="flex justify-center px-4 pb-4">
                    <Button
                        variant="outline"
                        disabled={loading}
                        onClick={() =>
                            void load(
                                category,
                                nextPage === null ? 1 : nextPage,
                            )
                        }
                    >
                        {loading ? <Spinner /> : null}
                        {loading ? 'Loading…' : 'Load more quotes'}
                    </Button>
                </div>
            ) : null}

            {list.length > 0 ? <DisplayAdSlot location="feed_below" /> : null}

            {adBreak.element}

            <ShareDialog quote={sharing} onClose={() => setSharing(null)} />
        </>
    );
}
