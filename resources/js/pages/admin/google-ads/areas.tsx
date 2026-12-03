import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    AdminNotice,
    AdminPage,
    AdminSectionCard,
    StatusBadge,
} from '@/components/admin/admin-page';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';

/** Mirrors App\Services\GoogleAds\DisplayAds::status(). */
type Status =
    | 'live'
    | 'area_off'
    | 'display_off'
    | 'no_unit'
    | 'unit_off'
    | 'incomplete';

type Area = {
    location: string;
    label: string;
    note: string | null;
    path: string | null;
    is_enabled: boolean;
    status: Status;
    units: {
        id: number;
        name: string;
        devices: 'all' | 'mobile' | 'desktop';
        is_enabled: boolean;
    }[];
};

type Props = {
    groups: { page: string; areas: Area[] }[];
    display_enabled: boolean;
    test_mode: boolean;
};

/** Badge colour (a StatusBadge value) and wording for each status. */
const statuses: Record<Status, { tone: string; label: string }> = {
    live: { tone: 'success', label: 'Live' },
    area_off: { tone: 'skipped', label: 'Off' },
    display_off: { tone: 'skipped', label: 'Ads off' },
    no_unit: { tone: 'empty', label: 'No ad unit' },
    unit_off: { tone: 'empty', label: 'Unit disabled' },
    incomplete: { tone: 'error', label: 'Incomplete' },
};

const devices = {
    all: '',
    mobile: ' (phones only)',
    desktop: ' (desktop only)',
};

export default function GoogleAdAreas({
    groups,
    display_enabled,
    test_mode,
}: Props) {
    // One change at a time: a second request would cancel the first, and that change could be lost.
    const [saving, setSaving] = useState(false);
    const save = (url: string, enabled: boolean) => {
        setSaving(true);
        router.put(
            url,
            { is_enabled: enabled },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    return (
        <>
            <Head title="Ad placements" />
            <AdminPage
                title="Ad placements"
                description="Every area of the site that can show a regular ad. Rewarded ads are set under Quote workflow."
                actions={
                    <Button variant="outline" asChild>
                        <Link href="/admin/google-ads/placements">
                            Ad units
                        </Link>
                    </Button>
                }
            >
                {test_mode ? (
                    <AdminNotice>
                        Test mode is on, so Google’s sample ads are requested.
                        Change this under{' '}
                        <Link href="/admin/google-ads" className="underline">
                            Google ads
                        </Link>
                        .
                    </AdminNotice>
                ) : null}

                <AdminNotice>
                    An area that is on but has no ad to show appears to visitors
                    as an empty outlined box. Switch the area off to hide it.
                </AdminNotice>

                <AdminSectionCard
                    title="Regular ads"
                    description="The master switch. While it is off, no area shows an ad."
                    actions={
                        <AdSwitch
                            checked={display_enabled}
                            disabled={saving}
                            label="Regular ads"
                            onChange={(enabled) =>
                                save('/admin/google-ads/display', enabled)
                            }
                        />
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        {display_enabled
                            ? 'Regular ads are on.'
                            : 'Regular ads are switched off.'}
                    </p>
                </AdminSectionCard>

                {groups.map((group) => (
                    <AdminSectionCard key={group.page} title={group.page}>
                        <ul className="divide-y">
                            {group.areas.map((area) => (
                                <AreaRow
                                    key={area.location}
                                    area={area}
                                    saving={saving}
                                    onChange={(enabled) =>
                                        save(
                                            `/admin/google-ads/areas/${area.location}`,
                                            enabled,
                                        )
                                    }
                                />
                            ))}
                        </ul>
                    </AdminSectionCard>
                ))}
            </AdminPage>
        </>
    );
}

function AreaRow({
    area,
    saving,
    onChange,
}: {
    area: Area;
    saving: boolean;
    onChange: (enabled: boolean) => void;
}) {
    const status = statuses[area.status];

    return (
        <li
            data-area={area.location}
            className="flex flex-col gap-3 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
        >
            <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2">
                    <b className="text-sm">{area.label}</b>
                    <StatusBadge value={status.tone} label={status.label} />
                </div>
                {area.note ? (
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {area.note}
                    </p>
                ) : null}
                {area.units.length > 0 ? (
                    <p className="mt-0.5 text-xs break-words text-muted-foreground">
                        {area.units
                            .map(
                                (unit) =>
                                    `${unit.name}${devices[unit.devices]}${unit.is_enabled ? '' : ' (disabled)'}`,
                            )
                            .join(', ')}
                    </p>
                ) : null}
            </div>
            <div className="flex shrink-0 flex-wrap items-center gap-3">
                {area.units.length > 0 ? (
                    <Link
                        href="/admin/google-ads/placements"
                        className="text-sm underline"
                    >
                        Manage units
                    </Link>
                ) : (
                    <Link
                        href={`/admin/google-ads/placements?add=${area.location}`}
                        className="text-sm font-medium underline"
                    >
                        Add unit
                    </Link>
                )}
                {area.path ? (
                    <a
                        href={area.path}
                        target="_blank"
                        rel="noopener"
                        className="text-sm underline"
                    >
                        View page
                    </a>
                ) : null}
                <AdSwitch
                    checked={area.is_enabled}
                    disabled={saving}
                    label={area.label}
                    onChange={onChange}
                />
            </div>
        </li>
    );
}

/** An on/off switch with its state in words. A change is saved immediately. */
function AdSwitch({
    checked,
    disabled,
    label,
    onChange,
}: {
    checked: boolean;
    disabled: boolean;
    label: string;
    onChange: (enabled: boolean) => void;
}) {
    return (
        <span className="flex items-center gap-2">
            <Switch
                checked={checked}
                disabled={disabled}
                aria-label={label}
                onCheckedChange={onChange}
            />
            <span className="w-7 text-xs font-medium text-muted-foreground">
                {checked ? 'On' : 'Off'}
            </span>
        </span>
    );
}

GoogleAdAreas.layout = {
    breadcrumbs: [
        { title: 'Administration', href: '/admin' },
        { title: 'Google ads', href: '/admin/google-ads' },
        { title: 'Ad placements', href: '/admin/google-ads/areas' },
    ],
};
