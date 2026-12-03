import { usePage } from '@inertiajs/react';
import {
    useEffect,
    useId,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import { enableGptServices, loadAdSense, loadGpt } from '@/lib/google-ads';
import type { GptEvent, GptSlot } from '@/lib/google-ads';
import { cn } from '@/lib/utils';

/** Where a regular ad can be mounted. Mirrors App\Enums\AdLocation. */
export type AdLocation =
    | 'feed_top'
    | 'feed_between'
    | 'saved_top'
    | 'public_quote_below'
    | 'studio_below'
    | 'sidebar_right'
    | 'earn_top'
    | 'feed_below'
    | 'saved_between'
    | 'public_quote_above'
    | 'studio_between'
    | 'earnings_top'
    | 'earnings_between'
    | 'earnings_below'
    | 'wallet_middle'
    | 'wallet_below'
    | 'help_between'
    | 'sidebar_left';

export type DisplayPlacement = {
    id: number;
    location: AdLocation;
    network: 'adsense' | 'ad_manager';
    ad_unit_path: string | null;
    adsense_slot_id: string | null;
    sizes: [number, number][];
    devices: 'all' | 'mobile' | 'desktop';
    min_height: number;
    every_n: number | null;
};

/** The shared `displayAds` prop; null when regular ads are off or the page must not carry any. */
export type DisplayAds = {
    client: string | null;
    test_mode: boolean;
    placements: DisplayPlacement[];
    /** Areas that are switched on but have no ad unit to request. */
    empty_areas: AdLocation[];
};

const PHONE = '(max-width: 760px)';
// Matches the user layout: the right sidebar only exists from this width.
const WIDE = '(min-width: 1191px)';
// The left menu is sticky: below this height an ad under it would be cut off.
const TALL_MENU = '(min-width: 761px) and (min-height: 1080px)';

// The height of an empty box when no ad unit says otherwise.
const BOX_HEIGHT = 120;
// An outline drawn inwards, so the box takes no width away from the ad inside it.
const BOX =
    'rounded-xl bg-muted/50 outline-1 -outline-offset-1 outline-muted-foreground/40 outline-dashed';

/** An ad is on screen, still being fetched, or is not going to appear. */
type AdState = 'waiting' | 'filled' | 'empty';
type ReportResult = (result: Exclude<AdState, 'waiting'>) => void;

/** Whether a media query matches, or null during server rendering where ads are never drawn. */
function useMediaQuery(query: string): boolean | null {
    return useSyncExternalStore(
        (listener) => {
            const media = window.matchMedia(query);
            media.addEventListener('change', listener);

            return () => media.removeEventListener('change', listener);
        },
        () => window.matchMedia(query).matches,
        () => null,
    );
}

/** Whether the screen has room for this area. False during server rendering. */
function useAreaFits(location: AdLocation): boolean {
    const wide = useMediaQuery(WIDE);
    const tallMenu = useMediaQuery(TALL_MENU);

    if (location === 'sidebar_right') {
        return wide === true;
    }

    if (location === 'sidebar_left') {
        return tallMenu === true;
    }

    return wide !== null;
}

export function useDisplayPlacements(location: AdLocation): DisplayPlacement[] {
    const ads = usePage().props.displayAds as DisplayAds | null | undefined;
    const phone = useMediaQuery(PHONE);
    const fits = useAreaFits(location);
    const device = phone ? 'mobile' : 'desktop';

    // A unit inside a hidden column must not be requested at all.
    if (!ads || phone === null || !fits) {
        return [];
    }

    return ads.placements.filter(
        (placement) =>
            placement.location === location &&
            (placement.devices === 'all' || placement.devices === device),
    );
}

/** Whether an ad follows the item at `index`: after every N items, never after the last. */
export function useBetweenAds(location: AdLocation, total: number) {
    const every = useDisplayPlacements(location)[0]?.every_n || 4;

    return (index: number) => (index + 1) % every === 0 && index + 1 < total;
}

/**
 * One ad area on a page. A switched-on area without an ad on screen is drawn as an outlined box; once an ad
 * shows, there is no outline. Renders nothing when the area is switched off or the screen has no room for it.
 */
export function DisplayAdSlot({
    location,
    className,
}: {
    location: AdLocation;
    className?: string;
}) {
    const ads = usePage().props.displayAds as DisplayAds | null | undefined;
    const placements = useDisplayPlacements(location);
    const fits = useAreaFits(location);
    // A new page means new ad requests, so the units are remounted on navigation.
    const { url } = usePage();

    if (fits && ads?.empty_areas.includes(location)) {
        return (
            <aside
                aria-label="Ad space"
                data-ad-area={location}
                className={cn('my-4 min-w-0 text-center', className)}
            >
                <div
                    style={{ minHeight: BOX_HEIGHT }}
                    className={cn('relative', BOX)}
                >
                    <BoxLabel />
                </div>
            </aside>
        );
    }

    return placements.map((placement) => (
        <AdUnit
            key={`${placement.id}:${url}`}
            placement={placement}
            client={ads?.client ?? null}
            testMode={ads?.test_mode ?? false}
            className={className}
        />
    ));
}

type UnitProps = {
    placement: DisplayPlacement;
    client: string | null;
    testMode: boolean;
    className?: string;
};

/** The words inside an outlined box. */
function BoxLabel() {
    return (
        <span className="pointer-events-none absolute inset-0 grid place-items-center text-[10px] tracking-wide text-muted-foreground uppercase">
            Ads may appear here when available
        </span>
    );
}

function AdUnit({ placement, client, testMode, className }: UnitProps) {
    const [state, setState] = useState<AdState>('waiting');
    const filled = state === 'filled';
    const boxHeight =
        placement.min_height || placement.sizes[0]?.[1] || BOX_HEIGHT;

    return (
        <aside
            aria-label={filled ? 'Advertisement' : 'Ad space'}
            data-ad-area={placement.location}
            className={cn('my-4 min-w-0 text-center', className)}
        >
            {/* Keeps its line while hidden, so the page does not move when the ad arrives. */}
            <span
                className={cn(
                    'mb-1 block text-[10px] tracking-wide text-muted-foreground uppercase',
                    !filled && 'invisible',
                )}
            >
                Advertisement
            </span>
            <div
                style={{
                    minHeight: filled
                        ? placement.min_height || undefined
                        : boxHeight,
                }}
                className={cn('relative overflow-hidden', !filled && BOX)}
            >
                {filled ? null : <BoxLabel />}
                {/* An empty answer removes Google's element; the box stays. */}
                {state === 'empty' ? null : (
                    <div className="relative">
                        {placement.network === 'adsense' ? (
                            <AdSenseUnit
                                slotId={placement.adsense_slot_id}
                                client={client}
                                testMode={testMode}
                                onResult={setState}
                            />
                        ) : (
                            <AdManagerUnit
                                path={placement.ad_unit_path}
                                sizes={placement.sizes}
                                onResult={setState}
                            />
                        )}
                    </div>
                )}
            </div>
        </aside>
    );
}

function AdSenseUnit({
    slotId,
    client,
    testMode,
    onResult,
}: {
    slotId: string | null;
    client: string | null;
    testMode: boolean;
    onResult: ReportResult;
}) {
    const element = useRef<HTMLModElement>(null);
    const report = useRef(onResult);

    useEffect(() => {
        const node = element.current;

        if (!node || !client || !slotId) {
            return;
        }

        // AdSense marks the element once it knows whether it could fill it.
        const status = new MutationObserver(() => {
            if (node.dataset.adStatus === 'filled') {
                report.current('filled');
            } else if (node.dataset.adStatus === 'unfilled') {
                report.current('empty');
            }
        });
        status.observe(node, { attributeFilter: ['data-ad-status'] });

        loadAdSense(client)
            .then(() => {
                // One request per element, even if this effect runs twice.
                if (!node.isConnected || node.dataset.requested) {
                    return;
                }

                node.dataset.requested = 'true';
                (window.adsbygoogle = window.adsbygoogle ?? []).push({});
            })
            .catch(() => report.current('empty'));

        return () => status.disconnect();
    }, [client, slotId]);

    return (
        <ins
            ref={element}
            className="adsbygoogle"
            style={{ display: 'block' }}
            data-ad-client={client ?? undefined}
            data-ad-slot={slotId ?? undefined}
            data-ad-format="auto"
            data-full-width-responsive="true"
            data-adtest={testMode ? 'on' : undefined}
        />
    );
}

function AdManagerUnit({
    path,
    sizes,
    onResult,
}: {
    path: string | null;
    sizes: [number, number][];
    onResult: ReportResult;
}) {
    const id = `gpt-${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`;
    const report = useRef(onResult);
    const sizeKey = JSON.stringify(sizes);

    useEffect(() => {
        if (!path) {
            return;
        }

        let cancelled = false;
        let slot: GptSlot | null = null;
        const rendered = (event: GptEvent) => {
            if (!cancelled && event.slot === slot) {
                report.current(event.isEmpty ? 'empty' : 'filled');
            }
        };

        loadGpt()
            .then((googletag) => {
                if (cancelled) {
                    return;
                }

                const requested = JSON.parse(sizeKey) as [number, number][];
                const wanted: [number, number][] =
                    requested.length > 0 ? requested : [[300, 250]];
                // Google may pick any size it is offered, so one wider than the area would be cut off.
                const room = document.getElementById(id)?.clientWidth ?? 0;
                const fitting = wanted.filter(([width]) => width <= room);

                if (fitting.length === 0) {
                    report.current('empty');

                    return;
                }

                slot = googletag.defineSlot(path, fitting, id);

                if (slot) {
                    slot.addService(googletag.pubads());
                    googletag
                        .pubads()
                        .addEventListener('slotRenderEnded', rendered);
                    enableGptServices(googletag);
                    googletag.display(id);
                }
            })
            .catch(() => report.current('empty'));

        return () => {
            cancelled = true;

            if (slot) {
                window.googletag
                    ?.pubads?.()
                    .removeEventListener('slotRenderEnded', rendered);
                window.googletag?.destroySlots?.([slot]);
            }
        };
    }, [path, sizeKey, id]);

    return <div id={id} className="mx-auto flex justify-center" />;
}
