import { Link } from '@inertiajs/react';
import { CircleHelp } from 'lucide-react';
import { publicPages, type PublicPage } from '@/lib/public-pages';
import { cn } from '@/lib/utils';

const sidebarLinks: PublicPage[] = [
    publicPages.howToUse,
    publicPages.faq,
    publicPages.rewards,
    publicPages.advertising,
    publicPages.privacy,
    publicPages.terms,
    publicPages.cookies,
    publicPages.guidelines,
    publicPages.about,
    publicPages.contact,
];

/** The full list, for the mobile "More" menu. */
export const mobilePolicyLinks = sidebarLinks;

/**
 * Help and policy links under the left menu. Compact on purpose: the menu is sticky, so a long list would
 * be cut off on a short screen.
 */
export function SidebarPolicyCard({ className }: { className?: string }) {
    return (
        <nav
            aria-label="Help and policies"
            className={cn(
                'rounded-2xl border bg-card p-3.5 shadow-[0_6px_25px_rgba(6,23,35,0.08)]',
                className,
            )}
        >
            <div className="mx-1 mb-2 flex items-center gap-1.5 text-[10px] font-extrabold tracking-[1.7px] text-muted-foreground uppercase">
                <CircleHelp className="size-3.5" aria-hidden />
                Help &amp; policies
            </div>
            <ul className="flex flex-wrap gap-x-3 gap-y-1.5 px-1 text-xs font-semibold">
                {sidebarLinks.map((link) => (
                    <li key={link.href}>
                        <Link
                            href={link.href}
                            className="text-muted-ink underline-offset-4 hover:text-brand-deep hover:underline"
                        >
                            {link.short}
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

/**
 * A short line of related links, placed where a person is about to earn, withdraw or read about money.
 * Pass the pages that explain what happens on that screen.
 */
export function PolicyLinks({
    pages,
    className,
    lead = 'Read more:',
}: {
    pages: PublicPage[];
    className?: string;
    lead?: string;
}) {
    return (
        <p className={cn('text-xs text-muted-foreground', className)}>
            {lead}{' '}
            {pages.map((page, index) => (
                <span key={page.href}>
                    {index > 0
                        ? index === pages.length - 1
                            ? ' and '
                            : ', '
                        : ''}
                    <Link
                        href={page.href}
                        className="font-semibold text-brand-deep underline underline-offset-4"
                    >
                        {page.title}
                    </Link>
                </span>
            ))}
            .
        </p>
    );
}
