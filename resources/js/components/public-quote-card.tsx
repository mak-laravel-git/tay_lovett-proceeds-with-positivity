import { router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Copy,
    Heart,
    Megaphone,
    Share2,
    Sparkle,
} from 'lucide-react';
import { motion } from 'motion/react';
import { toast } from 'sonner';
import { Reveal } from '@/components/motion/reveal';
import { QuoteVisual } from '@/components/quote-card';
import { Pill } from '@/components/ui-brand';
import { useClipboard } from '@/hooks/use-clipboard';

export type PublicQuote = {
    slug: string;
    text: string;
    category: string;
};

/**
 * A quote on the public home page. Copy and share work for everyone. Save and Generate Ad look the same as
 * the signed-in feed; visitors without an account are sent to log in when they tap those actions.
 */
export function PublicQuoteCard({
    quote,
    index,
    onShare,
    onGenerateAd,
}: {
    quote: PublicQuote;
    index: number;
    onShare: (quote: PublicQuote) => void;
    /** Starts the survey flow on this page when the visitor is signed in (see useAdBreak). */
    onGenerateAd: () => void;
}) {
    const { site, auth } = usePage().props;
    const [, copy] = useClipboard();
    const signedIn = Boolean(auth.user);

    const requireAccount = () => {
        router.visit('/login');
    };

    return (
        <Reveal>
            <article className="mb-3 overflow-hidden border-y bg-card md:mb-4 md:rounded-2xl md:border md:shadow-[0_6px_25px_rgba(6,23,35,0.08)]">
                <header className="flex items-center gap-3 px-4 pt-4 pb-3">
                    <span className="grid size-9 place-items-center rounded-full bg-sky-pale text-brand-deep">
                        <Sparkle className="size-4" aria-hidden />
                    </span>
                    <div className="min-w-0 flex-1">
                        <strong className="block text-sm">{site.name}</strong>
                        <small className="text-[11px] text-muted-foreground">
                            AI-generated · {quote.category}
                        </small>
                    </div>
                    <Pill>Quote</Pill>
                </header>

                <QuoteVisual text={quote.text} index={index} />

                <div className="flex items-center justify-between gap-1.5 px-3 py-2">
                    <ActionButton
                        onClick={() => {
                            if (!signedIn) {
                                requireAccount();
                                return;
                            }

                            router.post(
                                `/quotes/${quote.slug}/save`,
                                {},
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <Heart className="size-4" />
                        Save
                    </ActionButton>
                    <ActionButton
                        onClick={async () => {
                            if (await copy(quote.text)) {
                                toast.success('Quote copied');
                            }
                        }}
                    >
                        <Copy className="size-4" /> Copy
                    </ActionButton>
                    <ActionButton onClick={() => onShare(quote)}>
                        <Share2 className="size-4" /> Share
                    </ActionButton>
                </div>

                <footer className="flex flex-wrap items-center justify-between gap-2.5 border-t-2 border-brand-soft px-4 py-3">
                    <span className="text-xs text-muted-foreground">
                        After reading this quote, tap Generate Ad
                    </span>
                    <motion.button
                        type="button"
                        whileTap={{ scale: 0.96 }}
                        onClick={() => {
                            if (!signedIn) {
                                requireAccount();
                                return;
                            }

                            onGenerateAd();
                        }}
                        className="inline-flex min-w-[140px] items-center justify-center gap-2 rounded-[10px] bg-brand px-4 py-2.5 text-sm font-extrabold text-white shadow-[0_5px_15px_color-mix(in_srgb,var(--color-brand)_20%,transparent)] hover:bg-brand-hover"
                    >
                        <Megaphone className="size-4" /> Generate Ad{' '}
                        <ArrowRight className="size-4" />
                    </motion.button>
                </footer>
            </article>
        </Reveal>
    );
}

function ActionButton({
    children,
    ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement>) {
    return (
        <button
            type="button"
            className="flex flex-1 items-center justify-center gap-2 rounded-lg px-1 py-2.5 text-xs font-bold text-muted-foreground transition-colors hover:bg-brand-soft hover:text-brand-deep min-[361px]:text-[13px]"
            {...props}
        >
            {children}
        </button>
    );
}
