import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { BrandMark } from '@/components/brand-mark';
import { Reveal } from '@/components/motion/reveal';
import { PublicFooter } from '@/components/public-footer';
import { publicPages } from '@/lib/public-pages';

const headerLinks = [
    publicPages.howItWorks,
    publicPages.about,
    publicPages.faq,
    publicPages.contact,
];

/**
 * The frame of every public information page: header, title, content and the shared footer. These pages are
 * readable without logging in.
 */
export function LegalDocument({
    title,
    updatedAt = null,
    framed = true,
    children,
}: {
    title: string;
    updatedAt?: string | null;
    /** Turn off when the content brings its own cards. */
    framed?: boolean;
    children: React.ReactNode;
}) {
    const { auth } = usePage().props;
    const signedIn = Boolean(auth?.user);

    return (
        <div className="flex min-h-dvh flex-col bg-canvas text-ink">
            <Head title={title} />
            <header className="flex h-17.5 items-center justify-between gap-4 border-b-2 border-brand bg-night-1 px-4.5 text-white min-[761px]:h-19.5 min-[761px]:px-[3vw]">
                <BrandMark />
                <div className="flex items-center gap-5">
                    <nav
                        aria-label="Information"
                        className="hidden items-center gap-5 text-sm font-semibold text-sky min-[761px]:flex"
                    >
                        {headerLinks.map((link) => (
                            <Link
                                key={link.href}
                                href={link.href}
                                className="underline-offset-4 hover:underline"
                            >
                                {link.short}
                            </Link>
                        ))}
                    </nav>
                    <Link
                        href={signedIn ? '/' : '/login'}
                        className="rounded-xl bg-brand px-4 py-2.5 text-sm font-extrabold text-white hover:bg-brand-hover"
                    >
                        {signedIn ? 'Open app' : 'Log in'}
                    </Link>
                </div>
            </header>
            <main className="mx-auto w-full max-w-242.5 flex-1 px-5.5 pt-16 pb-24">
                <Reveal>
                    <p className="text-xs font-black tracking-[2.3px] text-brand-deep uppercase">
                        Information
                    </p>
                    <h1 className="mt-2 text-[clamp(32px,4vw,48px)] font-black">
                        {title}
                    </h1>
                    {updatedAt ? (
                        <p className="mt-1 text-sm text-muted-ink">
                            Last updated{' '}
                            {new Date(updatedAt).toLocaleDateString(undefined, {
                                dateStyle: 'long',
                            })}
                        </p>
                    ) : null}
                    <div
                        className={
                            framed
                                ? 'mt-6 rounded-2xl border bg-white p-7 leading-7 text-muted-ink'
                                : 'mt-6 leading-7 text-muted-ink'
                        }
                    >
                        {children}
                    </div>
                    <Link
                        className="mt-6 inline-flex items-center gap-2 text-sm font-bold text-brand-deep underline"
                        href={signedIn ? '/' : '/login'}
                    >
                        <ArrowLeft className="size-4" />{' '}
                        {signedIn ? 'Back to the app' : 'Return to login'}
                    </Link>
                </Reveal>
            </main>
            <PublicFooter />
        </div>
    );
}
