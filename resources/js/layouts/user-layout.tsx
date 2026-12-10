import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Bookmark,
    ChevronDown,
    CircleDollarSign,
    ClipboardList,
    Globe,
    House,
    LogIn,
    LogOut,
    type LucideIcon,
    Menu,
    PenLine,
    Share2,
    ShieldCheck,
    Sparkle,
    UserPlus,
    UserRound,
    Wallet,
} from 'lucide-react';
import { motion } from 'motion/react';
import { useState } from 'react';
import { DisplayAdSlot } from '@/components/ads/display-ad-slot';
import { BrandMark } from '@/components/brand-mark';
import {
    MotionProvider,
    Stagger,
    StaggerItem,
} from '@/components/motion/reveal';
import { PageFade } from '@/components/motion/page-fade';
import {
    mobilePolicyLinks,
    SidebarPolicyCard,
} from '@/components/policy-links';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { UserMenuContent } from '@/components/user-menu-content';
import { WebsiteShareDialog } from '@/components/website-share-dialog';
import { cn } from '@/lib/utils';

type UserNavItem = {
    title: string;
    short: string;
    href: string;
    icon: LucideIcon;
};

const items: UserNavItem[] = [
    { title: 'Inspiration Feed', short: 'Feed', href: '/feed', icon: House },
    { title: 'Quote Studio', short: 'Create', href: '/studio', icon: PenLine },
    {
        title: 'Surveys',
        short: 'Surveys',
        href: '/surveys',
        icon: ClipboardList,
    },
    { title: 'My Wallet', short: 'Wallet', href: '/wallet', icon: Wallet },
    {
        title: 'My Earnings',
        short: 'Earnings',
        href: '/earnings',
        icon: CircleDollarSign,
    },
    { title: 'Saved Quotes', short: 'Saved', href: '/saved', icon: Bookmark },
    {
        title: 'Withdrawals',
        short: 'Withdraw',
        href: '/withdrawals',
        icon: ArrowLeftRight,
    },
];

// The public home, open to everyone.
const homeItem: UserNavItem = {
    title: 'Home',
    short: 'Home',
    href: '/',
    icon: Globe,
};

// What a guest can use: the public home and their own temporary Create quote page.
const guestStudioItem: UserNavItem = {
    title: 'Quote Studio',
    short: 'Create',
    href: '/guest/studio',
    icon: PenLine,
};

// Bottom bar: Feed, Create, Surveys, Saved. Everything else lives under "More".
const mobileItems = [items[0], items[1], items[2], items[5]];
const moreItems = [homeItem, items[3], items[4], items[6]];

export default function UserLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { name, auth, guest } = usePage().props;
    const current = usePage().url;
    // The home page is "/", which every address starts with, so it only matches itself.
    const isActive = (href: string) =>
        href === '/'
            ? current === '/' || current.startsWith('/?')
            : current.startsWith(href);
    // These pages can have a survey list or a rewarded ad open, which must not sit next to an ad.
    const surveyPage =
        isActive('/surveys') ||
        isActive('/studio') ||
        isActive('/guest/studio');
    const signedIn = Boolean(auth.user);
    // Visitors and guests have no account, so they only get the pages that need none.
    const sideItems = signedIn
        ? [homeItem, ...items]
        : guest
          ? [homeItem, guestStudioItem]
          : [homeItem];
    const barItems = signedIn ? mobileItems : sideItems;
    const [sharingSite, setSharingSite] = useState(false);

    return (
        <MotionProvider>
            <div className="min-h-dvh bg-background text-foreground">
                <header className="sticky top-0 z-20 flex h-[59px] items-center justify-between gap-3.5 border-b-[3px] border-brand bg-ink px-4 text-white md:h-[66px] md:px-8">
                    <BrandMark name={String(name)} />
                    {auth.user && (
                        <div className="flex items-center gap-2">
                            <Button
                                variant="secondary"
                                size="sm"
                                className="hidden rounded-full border border-ink-line bg-ink-soft text-sky-light hover:bg-ink-line min-[480px]:inline-flex"
                                onClick={() => setSharingSite(true)}
                            >
                                <Share2 className="size-4" />
                                Share website
                            </Button>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="secondary"
                                        size="sm"
                                        className="rounded-full border border-ink-line bg-ink-soft text-sky-light hover:bg-ink-line"
                                    >
                                        {auth.user.name.split(' ')[0]}
                                        <ChevronDown />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-56"
                                >
                                    <UserMenuContent user={auth.user} />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    )}
                    {!auth.user && (
                        <div className="flex items-center gap-2">
                            {guest ? (
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    className="hidden rounded-full border border-ink-line bg-ink-soft text-sky-light hover:bg-ink-line min-[480px]:inline-flex"
                                    onClick={() => router.post('/guest/leave')}
                                >
                                    <LogOut className="size-4" />
                                    Leave guest mode
                                </Button>
                            ) : null}
                            <Button
                                asChild
                                variant="secondary"
                                size="sm"
                                className="rounded-full border border-ink-line bg-ink-soft text-sky-light hover:bg-ink-line"
                            >
                                <Link href="/login">
                                    <LogIn className="size-4" />
                                    Log in
                                </Link>
                            </Button>
                            <Button
                                asChild
                                size="sm"
                                className="hidden rounded-full min-[480px]:inline-flex"
                            >
                                <Link href="/register">
                                    <UserPlus className="size-4" />
                                    Register
                                </Link>
                            </Button>
                        </div>
                    )}
                </header>

                <div className="mx-auto grid w-full max-w-[520px] items-start gap-[26px] pt-3.5 pb-24 min-[761px]:max-w-[1020px] min-[761px]:grid-cols-[210px_minmax(0,1fr)] min-[761px]:px-6 min-[761px]:pt-6 min-[761px]:pb-20 min-[1191px]:max-w-[1480px] min-[1191px]:grid-cols-[248px_minmax(0,690px)_286px]">
                    <aside className="sticky top-[90px] hidden min-[761px]:block">
                        <nav
                            aria-label="Primary"
                            className="rounded-2xl border bg-card p-3.5 shadow-[0_6px_25px_rgba(6,23,35,0.08)]"
                        >
                            <div className="mx-3 mt-1 mb-2 text-[10px] font-extrabold tracking-[1.7px] text-muted-foreground uppercase">
                                {signedIn
                                    ? 'User workspace'
                                    : guest
                                      ? 'Guest mode'
                                      : 'Welcome'}
                            </div>
                            {sideItems.map((item) => (
                                <SideLink
                                    key={item.href}
                                    item={item}
                                    active={isActive(item.href)}
                                />
                            ))}
                            <button
                                type="button"
                                onClick={() => setSharingSite(true)}
                                className="my-0.5 flex w-full items-center gap-3 rounded-xl px-3 py-[13px] text-left text-[15px] leading-[30px] font-bold text-muted-ink transition-colors hover:bg-brand-soft/70"
                            >
                                <Share2 className="size-5" />
                                Share Website
                            </button>
                        </nav>
                        <div className="mt-4 rounded-2xl bg-gradient-to-br from-ink via-night-warm to-brand-deep p-4 text-white">
                            <b className="flex items-center gap-2 text-sm">
                                <Sparkle className="size-4 text-sky-light" />
                                A little positivity goes a long way.
                            </b>
                            <p className="mt-1.5 text-xs text-sky-wash/80">
                                {signedIn
                                    ? 'Complete partner surveys to earn points. Points are added only after the survey provider confirms your completion.'
                                    : 'Create a free account to save quotes, take partner surveys and earn points. Points are added only after the survey provider confirms your completion.'}
                            </p>
                        </div>
                        {/* Below 1191px the right column is hidden, so the links stay here. */}
                        <SidebarPolicyCard className="mt-4 min-[1191px]:hidden" />
                        {surveyPage ? null : (
                            <DisplayAdSlot
                                location="sidebar_left"
                                className="mt-4 mb-0"
                            />
                        )}
                    </aside>

                    <main className="min-w-0">
                        <PageFade>{children}</PageFade>
                    </main>

                    <aside className="sticky top-[90px] hidden min-[1191px]:block">
                        <Stagger className="grid gap-4">
                            <StaggerItem>
                                <DisplayAdSlot
                                    location="sidebar_right"
                                    className="my-0"
                                />
                            </StaggerItem>
                            <StaggerItem>
                                <RailCard title="Platform purpose">
                                    <p className="text-xs text-muted-foreground">
                                        Explore positive quotes, view in-website
                                        advertisements, and follow your eligible
                                        earnings once a compliant provider is
                                        connected.
                                    </p>
                                </RailCard>
                            </StaggerItem>
                            <StaggerItem>
                                <SidebarPolicyCard />
                            </StaggerItem>
                        </Stagger>
                    </aside>
                </div>

                <nav
                    aria-label="Mobile"
                    className="fixed inset-x-0 bottom-0 z-30 flex h-[calc(62px+env(safe-area-inset-bottom))] items-stretch justify-around border-t-[3px] border-brand bg-ink pb-[env(safe-area-inset-bottom)] text-mist shadow-[0_-5px_22px_rgba(0,26,49,0.05)] min-[761px]:hidden"
                >
                    {barItems.map((item) => {
                        const active = isActive(item.href);

                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                className={cn(
                                    'relative flex flex-1 flex-col items-center justify-center gap-0.5 text-[10px] font-extrabold',
                                    active && 'text-sky',
                                )}
                            >
                                {active && (
                                    <motion.span
                                        layoutId="mobile-nav-indicator"
                                        className="absolute top-0 h-0.5 w-8 rounded-full bg-sky"
                                    />
                                )}
                                <item.icon className="size-[22px]" />
                                {item.short}
                            </Link>
                        );
                    })}
                    <Sheet>
                        <SheetTrigger className="flex flex-1 flex-col items-center justify-center gap-0.5 text-[10px] font-extrabold">
                            <Menu className="size-[22px]" />
                            More
                        </SheetTrigger>
                        <SheetContent side="bottom">
                            <SheetHeader>
                                <SheetTitle>More</SheetTitle>
                            </SheetHeader>
                            <div className="grid max-h-[75dvh] gap-1 overflow-y-auto p-4 pb-8">
                                {signedIn ? (
                                    <>
                                        {moreItems.map((item) => (
                                            <Link
                                                key={item.href}
                                                href={item.href}
                                                className="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-bold hover:bg-brand-soft"
                                            >
                                                <item.icon className="size-4" />
                                                {item.title}
                                            </Link>
                                        ))}
                                        <button
                                            type="button"
                                            onClick={() => setSharingSite(true)}
                                            className="flex items-center gap-3 rounded-xl px-3 py-3 text-left text-sm font-bold hover:bg-brand-soft"
                                        >
                                            <Share2 className="size-4" />
                                            Share Website
                                        </button>
                                        <Link
                                            href="/settings/profile"
                                            className="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-bold hover:bg-brand-soft"
                                        >
                                            <UserRound className="size-4" />
                                            Profile
                                        </Link>
                                        <Link
                                            href="/settings/security"
                                            className="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-bold hover:bg-brand-soft"
                                        >
                                            <ShieldCheck className="size-4" />
                                            Security
                                        </Link>
                                    </>
                                ) : (
                                    <>
                                        <button
                                            type="button"
                                            onClick={() => setSharingSite(true)}
                                            className="flex items-center gap-3 rounded-xl px-3 py-3 text-left text-sm font-bold hover:bg-brand-soft"
                                        >
                                            <Share2 className="size-4" />
                                            Share Website
                                        </button>
                                        {guest ? (
                                            <>
                                                <Link
                                                    href="/guest/studio"
                                                    className="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-bold hover:bg-brand-soft"
                                                >
                                                    <PenLine className="size-4" />
                                                    Quote Studio
                                                </Link>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.post(
                                                            '/guest/leave',
                                                        )
                                                    }
                                                    className="flex items-center gap-3 rounded-xl px-3 py-3 text-left text-sm font-bold hover:bg-brand-soft"
                                                >
                                                    <LogOut className="size-4" />
                                                    Leave guest mode
                                                </button>
                                            </>
                                        ) : null}
                                        <Link
                                            href="/login"
                                            className="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-bold hover:bg-brand-soft"
                                        >
                                            <LogIn className="size-4" />
                                            Log in
                                        </Link>
                                        <Link
                                            href="/register"
                                            className="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-bold hover:bg-brand-soft"
                                        >
                                            <UserPlus className="size-4" />
                                            Register
                                        </Link>
                                    </>
                                )}
                                <div className="mt-2 border-t pt-3">
                                    <p className="px-3 pb-1 text-[10px] font-extrabold tracking-[1.7px] text-muted-foreground uppercase">
                                        Help &amp; policies
                                    </p>
                                    <div className="grid grid-cols-2 gap-x-2">
                                        {mobilePolicyLinks.map((link) => (
                                            <Link
                                                key={link.href}
                                                href={link.href}
                                                className="rounded-xl px-3 py-2.5 text-sm font-semibold text-muted-ink hover:bg-brand-soft"
                                            >
                                                {link.short}
                                            </Link>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        </SheetContent>
                    </Sheet>
                </nav>

                <WebsiteShareDialog
                    open={sharingSite}
                    onClose={() => setSharingSite(false)}
                />
            </div>
        </MotionProvider>
    );
}

function SideLink({ item, active }: { item: UserNavItem; active: boolean }) {
    return (
        <Link
            href={item.href}
            className={cn(
                'my-0.5 flex items-center gap-3 rounded-xl px-3 py-[13px] text-[15px] leading-[30px] font-bold transition-colors',
                active
                    ? 'bg-brand-soft text-brand-deep shadow-[inset_4px_0_0_var(--color-brand)]'
                    : 'text-muted-ink hover:bg-brand-soft/70',
            )}
        >
            <item.icon className="size-5" />
            {item.title}
        </Link>
    );
}

function RailCard({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-2xl border bg-card p-4 shadow-[0_6px_25px_rgba(6,23,35,0.08)]">
            <h3 className="mb-2.5 text-[15px] font-bold">{title}</h3>
            {children}
        </section>
    );
}
