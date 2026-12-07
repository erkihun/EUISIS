import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Button from '@/Components/Button';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import { Select } from '@/Components/ui';
import SearchableSelect from '@/Components/ui/SearchableSelect';

interface OrganizationOption {
    id: string;
    name: string;
    code: string;
    logo_url?: string | null;
}

/** The institution's logo, or its first letter on a tinted disc when it has none. */
function OrganizationLogo({ organization }: { organization: OrganizationOption }) {
    const [broken, setBroken] = useState(false);

    if (organization.logo_url && !broken) {
        return (
            <img
                src={organization.logo_url}
                alt=""
                loading="lazy"
                onError={() => setBroken(true)}
                className="size-6 shrink-0 object-contain"
            />
        );
    }

    return (
        <span aria-hidden="true" className="flex size-6 shrink-0 items-center justify-center text-sm font-semibold text-primary">
            {Array.from(organization.name.trim())[0] ?? '?'}
        </span>
    );
}

interface Props {
    filters: {
        dateRange: string;
        dateFrom: string;
        dateTo: string;
        organizationId: string | null;
        organizationOptions: OrganizationOption[];
    };
    t: (key: string) => string;
}

const PERIODS = [
    ['today', 'dashboard.filters.today'],
    ['7d', 'dashboard.filters.last7Days'],
    ['30d', 'dashboard.filters.last30Days'],
    ['90d', 'dashboard.filters.last90Days'],
    ['custom', 'dashboard.filters.customRange'],
] as const;

const controlCls = 'h-(--control-h-md) pointer-coarse:h-11 rounded-control border-(--app-border-strong) bg-(--app-surface) text-sm text-(--app-foreground) focus:border-primary focus:ring-primary disabled:cursor-wait disabled:opacity-60';

/**
 * Scope controls for the dashboard: how far back, and whose data.
 *
 * The period is a segmented control — five choices, all visible, one tap —
 * and applies immediately; the organization stays a select because the list
 * is long. "Custom" alone waits for its two dates and the one button that is
 * genuinely required, because a half-typed range must not fire a query.
 */
export default function DateRangeFilter({ filters, t }: Props) {
    const [applying, setApplying] = useState(false);
    const form = useForm({
        date_range: filters.dateRange,
        date_from: filters.dateFrom,
        date_to: filters.dateTo,
        organization_id: filters.organizationId ?? '',
    });
    const isCustom = form.data.date_range === 'custom';

    const apply = (data = form.data) => {
        router.get(route('dashboard'), data, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setApplying(true),
            onFinish: () => setApplying(false),
        });
    };

    const applyNow = (patch: Partial<typeof form.data>) => {
        const next = { ...form.data, ...patch };
        form.setData(next);
        if (next.date_range !== 'custom') {
            // A preset counts back from today: never send the dates left over
            // from an earlier custom range, or the server anchors on them.
            apply({ date_range: next.date_range, organization_id: next.organization_id } as typeof form.data);
        }
    };

    return (
        <div className="flex min-w-0 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center" aria-busy={applying}>
            {/* Phones: the five periods as one select, so nothing scrolls sideways in the heading band. */}
            <div className="w-full sm:hidden">
                <Select
                    aria-label={t('dashboard.dateRange')}
                    value={form.data.date_range}
                    disabled={applying}
                    onChange={(event) => applyNow({ date_range: event.target.value })}
                >
                    {PERIODS.map(([value, labelKey]) => (
                        <option key={value} value={value}>{t(labelKey)}</option>
                    ))}
                </Select>
            </div>
            <div role="group" aria-label={t('dashboard.dateRange')} className="hidden h-(--control-h-md) pointer-coarse:h-11 max-w-full items-center rounded-control border border-(--app-border) bg-(--app-surface-muted) p-0.5 sm:inline-flex">
                {PERIODS.map(([value, labelKey]) => {
                    const active = form.data.date_range === value;
                    return (
                        <Button
                            key={value}
                            type="button"
                            size="sm"
                            variant={active ? 'primary' : 'ghost'}
                            aria-pressed={active}
                            disabled={applying}
                            onClick={() => applyNow({ date_range: value })}
                            className="shrink-0 whitespace-nowrap"
                        >
                            {t(labelKey)}
                        </Button>
                    );
                })}
            </div>

            {/* Hidden entirely when the viewer is scoped to one organization — a dropdown with a single choice is not a choice. */}
            {filters.organizationOptions.length > 1 && (
                <div className="w-full sm:w-72">
                    <SearchableSelect
                        value={form.data.organization_id}
                        disabled={applying}
                        placeholder={t('dashboard.filters.allOrganizations')}
                        clearLabel={t('dashboard.filters.allOrganizations')}
                        onChange={(value) => applyNow({ organization_id: value })}
                        options={filters.organizationOptions.map((organization) => ({
                            value: organization.id,
                            label: organization.name,
                            keywords: organization.code,
                            icon: <OrganizationLogo organization={organization} />,
                        }))}
                    />
                </div>
            )}

            {/* The custom period: from, to and the button side by side, the same height as the controls above.
                The picker's own wrapper is full width, so each one gets a sized box. */}
            {isCustom && (
                <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-nowrap sm:items-center">
                    <div className="w-full sm:w-44">
                        <LocalizedDatePicker value={form.data.date_from} onChange={(iso) => form.setData('date_from', iso)} disabled={applying} className={`${controlCls} gap-2 whitespace-nowrap`} />
                    </div>
                    <span aria-hidden="true" className="hidden text-sm text-(--app-muted-foreground) sm:inline">–</span>
                    <div className="w-full sm:w-44">
                        <LocalizedDatePicker value={form.data.date_to} onChange={(iso) => form.setData('date_to', iso)} disabled={applying} className={`${controlCls} gap-2 whitespace-nowrap`} />
                    </div>
                    <Button type="button" size="md" loading={applying} disabled={applying} onClick={() => apply()} className="shrink-0">
                        {t('common.filter')}
                    </Button>
                </div>
            )}
        </div>
    );
}
