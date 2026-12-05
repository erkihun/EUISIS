import { useEffect, useState, type ReactNode } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import StatusBadge from '@/Components/StatusBadge';
import { AlertTriangle, Briefcase, CheckCircle, ClockIcon, LockIcon, EyeIcon, Inbox, PencilIcon, Plus, TrashIcon, UserIcon, X as XIcon } from '@/Components/Icons';
import AppMetricCard from '@/Components/ui/AppMetricCard';
import { useLocale } from '@/hooks/useLocale';
import { useConfirm } from '@/hooks/useConfirm';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import { toast } from '@/lib/toast';
import { localizedName } from '@/utils/localizedName';
import type { OrganizationSummary } from '@/types/organizationUnit';

import { FilterField, FilterPanel, Input, ListPagination, Select, badgeClassName, buttonClassName, cx, tableBodyClassName, tableCellClampClassName, tableCellClassName, tableClassName, tableContainerClassName, tableHeadClassName, tableRowClassName, TableTools } from '@/Components/ui';
import AppActionMenu from '@/Components/ui/AppActionMenu';

type EstablishmentSummary = {
    id: string;
    status: 'draft' | 'approved' | 'archived';
    approved_slots: number;
    establishment_number: string;
} | null;

type Holder = {
    id: string;
    employee_number: string;
    first_name?: string | null;
    last_name?: string | null;
    full_name: string;
} | null;

type PositionRow = {
    id: string;
    job_position_code: string;
    old_code: string | null;
    bpr_name: string | null;
    title_en: string;
    title_am: string | null;
    organization?: { id: string; name_en: string; name_am?: string | null } | null;
    organization_unit?: { id: string; name_en: string; name_am?: string | null } | null;
    occupation?: { id: string; isco_code: string | null; name_en: string; name_am?: string | null } | null;
    grade_level: string | null;
    job_family: string | null;
    is_active: boolean;
    /** Approved positions are locked for assignment until a user with the unlock authority opens them (ADR 0055). */
    is_locked: boolean;
    establishment: EstablishmentSummary;
    holder: Holder;
    /** Positions anywhere in the system with this old code (1 = unique, 0 = no old code). */
    old_code_count: number;
    can: { view: boolean; update: boolean; move: boolean; archive: boolean; restore: boolean; unlock: boolean };
};

type Option = { id: string; code?: string | null; name_en: string; name_am?: string | null };

type Pagination = { current_page: number; last_page: number; per_page: number; total: number };

/** Counted over every position the current filters match, not just this page. */
type Summary = {
    total: number;
    held: number;
    vacant: number;
    occupancy_rate: number;
    repeated_old_code: number;
    not_approved: number;
};

type Filters = {
    search?: string;
    organization_id?: string;
    organization_unit_id?: string;
    job_family?: string;
    grade_level?: string;
    is_active?: string;
    occupancy?: string;
    old_code?: string;
    repeated_old_code?: string;
};

/** One old code that more than one position carries, anywhere in the system. */
type RepeatedOldCode = {
    old_code: string;
    /** Every position in the system with this code. */
    total: number;
    /** Positions with this code in institutions the user may not see. */
    hidden: number;
    /** The positions with this code that the user may see. */
    positions: {
        id: string;
        job_position_code: string;
        title_en: string;
        title_am: string | null;
        is_active: boolean;
        organization_id: string | null;
        organization_name_en: string | null;
        organization_name_am: string | null;
        unit_name_en: string | null;
        unit_name_am: string | null;
    }[];
};

interface Props {
    isOrganizationScoped: boolean;
    showOrganizationColumn: boolean;
    organizations: Option[];
    organizationUnits: Option[];
    jobFamilies: string[];
    selectedOrganization: OrganizationSummary | null;
    selectedUnit: Option | null;
    positions: PositionRow[];
    positions_pagination?: Pagination;
    summary: Summary;
    /** Most repeated first, capped; `total` is how many repeated codes the filters match. */
    repeatedOldCodes: { items: RepeatedOldCode[]; total: number };
    filters: Filters;
    can: { create: boolean; approve_establishment: boolean };
}

export default function PositionsIndex({
    isOrganizationScoped,
    showOrganizationColumn,
    organizations,
    organizationUnits,
    jobFamilies,
    selectedOrganization,
    selectedUnit,
    positions,
    positions_pagination,
    summary,
    repeatedOldCodes,
    filters,
    can,
}: Props) {
    const { t, locale } = useLocale();
    const { confirm } = useConfirm();
    const { organizationName } = useDisplayFormat();
    const [loading, setLoading] = useState(false);

    const filterForm = useForm({
        search: filters.search ?? '',
        organization_id: filters.organization_id ?? '',
        organization_unit_id: filters.organization_unit_id ?? '',
        job_family: filters.job_family ?? '',
        grade_level: filters.grade_level ?? '',
        is_active: filters.is_active ?? '',
        occupancy: filters.occupancy ?? '',
        old_code: filters.old_code ?? '',
        repeated_old_code: filters.repeated_old_code ?? '',
    });
    useEffect(() => {
        filterForm.setData({
            search: filters.search ?? '', organization_id: filters.organization_id ?? '',
            organization_unit_id: filters.organization_unit_id ?? '', job_family: filters.job_family ?? '',
            grade_level: filters.grade_level ?? '', is_active: filters.is_active ?? '', occupancy: filters.occupancy ?? '',
            old_code: filters.old_code ?? '', repeated_old_code: filters.repeated_old_code ?? '',
        });
    }, [filters]);

    /* A repeat is system-wide, so opening one shows every institution the user may see. */
    function showOldCode(oldCode: string) {
        router.get(route('positions.index'), { old_code: oldCode }, visitOptions);
    }

    function showRepeatedCode(item: RepeatedOldCode) {
        showOldCode(item.old_code);
    }

    function showAllRepeated() {
        router.get(route('positions.index'), { ...filterForm.data, old_code: '', repeated_old_code: '1' }, visitOptions);
    }

    /* The Flags column opens every position that shares this old code. */
    function showOldCodeRepeats(position: PositionRow) {
        if (!position.old_code) return;
        showOldCode(position.old_code);
    }

    function clearOldCode() {
        router.get(route('positions.index'), { ...filterForm.data, old_code: '' }, visitOptions);
    }

    /* As on the employee list: filters apply with the Filter button (or Enter);
     * organization and unit reload at once because the unit options come from the server. */
    const visitOptions = {
        preserveState: true, preserveScroll: true,
        onStart: () => setLoading(true), onFinish: () => setLoading(false),
        onError: () => toast.error(t('common.error')),
    };

    function submitFilters() {
        router.get(route('positions.index'), filterForm.data, visitOptions);
    }

    function updateScopeFilter(key: 'organization_id' | 'organization_unit_id', value: string) {
        const next = key === 'organization_id'
            ? { ...filterForm.data, organization_id: value, organization_unit_id: '' }
            : { ...filterForm.data, organization_unit_id: value };
        filterForm.setData(next);
        router.get(route('positions.index'), next, visitOptions);
    }

    function goToPage(page: number) {
        router.get(route('positions.index'), { ...filters, page }, visitOptions);
    }

    function resetFilters() {
        router.get(route('positions.index'), {}, { ...visitOptions, preserveState: false });
    }

    const hasActiveFilters = Object.entries(filterForm.data).some(([key, value]) => value !== ''
        && !(key === 'organization_id' && isOrganizationScoped && value === organizations[0]?.id));
    const filtersChanged = Object.entries(filterForm.data).some(([key, value]) => value !== (filters[key as keyof Filters] ?? ''));

    const createParams = new URLSearchParams();
    if (filters.organization_id) createParams.set('organization_id', filters.organization_id);
    if (filters.organization_unit_id) createParams.set('organization_unit_id', filters.organization_unit_id);
    const createHref = `${route('positions.create')}${createParams.toString() ? `?${createParams.toString()}` : ''}`;

    function statusLabel(status: string): string | undefined {
        const key = `common.${status}`;
        const translated = t(key);
        return translated === key ? undefined : translated;
    }

    // Row selection for approving several establishments at once; cleared whenever the list changes.
    const approvable = can.approve_establishment ? positions.filter((position) => position.establishment?.status !== 'approved') : [];
    const [selected, setSelected] = useState<string[]>([]);
    const positionKey = positions.map((position) => position.id).join(',');
    useEffect(() => { setSelected([]); }, [positionKey]);
    const allSelected = approvable.length > 0 && approvable.every((position) => selected.includes(position.id));
    const toggleAll = () => setSelected(allSelected ? [] : approvable.map((position) => position.id));
    const toggleOne = (id: string) => setSelected((current) => (current.includes(id) ? current.filter((value) => value !== id) : [...current, id]));

    async function handleApproveSelected() {
        const { confirmed } = await confirm({
            title: t('positionEstablishments.approveSelected').replace(':count', String(selected.length)),
            description: t('positionEstablishments.approveSelectedConfirm').replace(':count', String(selected.length)),
            confirmLabel: t('positionEstablishments.approve'),
            cancelLabel: t('common.cancel'),
            variant: 'default',
        });
        if (confirmed) router.post(route('positions.approve-establishments'), { position_ids: selected }, { preserveScroll: true, onSuccess: () => setSelected([]) });
    }

    async function handleApproveEstablishment(position: PositionRow) {
        const { confirmed } = await confirm({
            title: t('positionEstablishments.approve'),
            description: `${localizedName(position.title_en, position.title_am, locale)} · ${position.job_position_code}`,
            confirmLabel: t('positionEstablishments.approve'),
            cancelLabel: t('common.cancel'),
            variant: 'default',
        });
        if (confirmed) router.post(route('positions.approve-establishment', position.id), {}, { preserveScroll: true });
    }

    async function handleUnlock(position: PositionRow) {
        const { confirmed, reason } = await confirm({
            title: t('positions.unlockConfirmTitle'),
            description: t('positions.unlockConfirmBody').replace(':code', position.job_position_code),
            confirmLabel: t('positions.unlock'),
            cancelLabel: t('common.cancel'),
            variant: 'default',
            requireReason: true,
            reasonLabel: t('positions.unlockReason'),
        });
        if (confirmed) router.post(route('positions.unlock', position.id), { reason }, { preserveScroll: true });
    }

    function handleLock(position: PositionRow) {
        router.post(route('positions.lock', position.id), {}, { preserveScroll: true });
    }

    async function handleArchive(position: PositionRow) {
        const { confirmed } = await confirm({
            title: t('confirmations.confirmDeleteTitle'),
            description: t('confirmations.thisRecordWillMoveToRecycleBin'),
            confirmLabel: t('confirmations.delete'),
            cancelLabel: t('confirmations.cancel'),
            variant: 'danger',
        });
        if (confirmed) router.delete(route('positions.archive', position.id), { preserveScroll: true });
    }

    async function handleRestore(position: PositionRow) {
        const { confirmed } = await confirm({
            title: t('confirmations.confirmRestoreTitle'),
            description: t('confirmations.thisActionCannotBeUndone'),
            confirmLabel: t('confirmations.restore'),
            cancelLabel: t('confirmations.cancel'),
            variant: 'default',
        });
        if (confirmed) router.post(route('positions.restore', position.id), {}, { preserveScroll: true });
    }

    function actionItems(position: PositionRow) {
        return [
            { label: t('common.view'), href: route('positions.show', position.id), show: position.can.view, icon: <EyeIcon className="h-4 w-4" /> },
            { label: t('common.edit'), href: route('positions.edit', position.id), show: position.can.update, icon: <PencilIcon className="h-4 w-4" /> },
            { label: t('positions.move'), href: route('positions.move', position.id), show: position.can.move },
            { label: t('common.delete'), onClick: () => handleArchive(position), variant: 'danger' as const, show: position.can.archive && position.is_active, icon: <TrashIcon className="h-4 w-4" /> },
            { label: t('common.restore'), onClick: () => handleRestore(position), show: position.can.restore && !position.is_active },
        ];
    }

    const tableColumns: { label: string; align?: string; header?: ReactNode }[] = [
        {
            label: t('positionEstablishments.selectAll'),
            header: can.approve_establishment
                ? <input type="checkbox" className="h-4 w-4 rounded border-(--app-border)" checked={allSelected} disabled={approvable.length === 0} onChange={toggleAll} aria-label={t('positionEstablishments.selectAll')} />
                : <span className="sr-only">{t('positionEstablishments.statusApproved')}</span>,
        },
        { label: t('positions.columnPositionNumber') },
        { label: t('positions.columnOldPositionNumber') },
        { label: t('positions.standardName') },
        { label: t('positions.occupation') },
        ...(showOrganizationColumn ? [{ label: t('positions.organization') }] : []),
        { label: t('positions.organizationUnit') },
        { label: t('positions.gradeLevel') },
        { label: t('positions.occupancyFilter') },
        { label: t('common.status') },
        { label: t('positionEstablishments.establishment') },
        { label: t('positions.columnFlags') },
        { label: t('common.actions'), align: 'text-right' },
    ];

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('positions.title')}
                    description={selectedOrganization ? organizationName(selectedOrganization.name_en, selectedOrganization.name_am) : undefined}
                    actions={can.create ? (
                        <div className="flex flex-wrap gap-2">
                            <Link href={route('positions.import.create')} className={buttonClassName({ variant: 'outline' })}>
                                {t('positions.import.open')}
                            </Link>
                            <Link href={createHref} className={buttonClassName({ variant: 'primary' })}>
                                <Plus className="h-4 w-4" />
                                {t('positions.createPosition')}
                            </Link>
                        </div>
                    ) : undefined}
                />
            }
        >
            <Head title={t('positions.title')} />

            <div className="min-w-0 space-y-4">
                {/* Headline figures for whatever the filters below select. */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                    <AppMetricCard
                        label={t('positions.totalJobPositions')}
                        value={summary.total.toLocaleString()}
                        variant="primary"
                        icon={<Briefcase className="h-5 w-5" />}
                    />
                    <AppMetricCard
                        label={t('positions.filledPositions')}
                        value={summary.held.toLocaleString()}
                        detail={t('positions.occupancyRateDetail').replace(':rate', summary.occupancy_rate.toLocaleString())}
                        variant="success"
                        icon={<UserIcon className="h-5 w-5" />}
                    />
                    <AppMetricCard
                        label={t('positions.vacantPositions')}
                        value={summary.vacant.toLocaleString()}
                        variant={summary.vacant > 0 ? 'warning' : 'neutral'}
                        icon={<Inbox className="h-5 w-5" />}
                    />
                    <AppMetricCard
                        label={t('positions.repeatedOldCodePositions')}
                        value={summary.repeated_old_code.toLocaleString()}
                        variant={summary.repeated_old_code > 0 ? 'danger' : 'neutral'}
                        icon={<AlertTriangle className="h-5 w-5" />}
                    />
                    <AppMetricCard
                        label={t('positions.notApprovedPositions')}
                        value={summary.not_approved.toLocaleString()}
                        detail={t('positions.notApprovedDetail')}
                        variant={summary.not_approved > 0 ? 'accent' : 'neutral'}
                        icon={<ClockIcon className="h-5 w-5" />}
                    />
                </div>

                {/* Which old codes repeat, not just how many positions carry one. */}
                {repeatedOldCodes.total > 0 && (
                    <details className="group rounded-card border border-red-200 bg-(--app-surface) dark:border-red-900/50" open={filters.repeated_old_code === '1'}>
                        <summary className="flex cursor-pointer list-none flex-wrap items-center gap-2 px-4 py-3 text-sm font-semibold text-(--app-foreground) focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary">
                            <AlertTriangle className="h-4 w-4 text-red-600 dark:text-red-400" aria-hidden="true" />
                            {t('positions.repeatedOldCodesTitle')}
                            {/* Codes and positions together: the card above counts positions, this list counts codes. */}
                            <span className={badgeClassName('danger')}>
                                {t('positions.repeatedOldCodesCount')
                                    .replace(':codes', repeatedOldCodes.total.toLocaleString())
                                    .replace(':positions', summary.repeated_old_code.toLocaleString())}
                            </span>
                            <span className="ml-auto text-xs font-normal text-(--app-muted-foreground) group-open:hidden">{t('positions.repeatedOldCodesOpen')}</span>
                        </summary>
                        <div className="space-y-3 border-t border-(--app-border) px-4 py-3">
                            <p className="text-sm text-(--app-muted-foreground)">
                                {t('positions.repeatedOldCodesSummary').replace(':count', repeatedOldCodes.total.toLocaleString())}
                                {repeatedOldCodes.items.length < repeatedOldCodes.total && (
                                    <> {t('positions.repeatedOldCodesShowing')
                                        .replace(':shown', repeatedOldCodes.items.length.toLocaleString())
                                        .replace(':total', repeatedOldCodes.total.toLocaleString())}</>
                                )}
                            </p>
                            {/* One group of rows per code: the code once, then every position that carries it. */}
                            <div className="max-h-[28rem] overflow-auto rounded-md border border-(--app-border)">
                                <table className="min-w-full text-left text-sm">
                                    <caption className="sr-only">{t('positions.repeatedOldCodesTitle')}</caption>
                                    <thead className="sticky top-0 z-10 bg-(--app-surface-muted)">
                                        <tr>
                                            <th scope="col" className="px-3 py-2 text-xs font-semibold text-(--app-muted-foreground)">{t('positions.columnOldPositionNumber')}</th>
                                            <th scope="col" className="px-3 py-2 text-xs font-semibold text-(--app-muted-foreground)">{t('positions.standardName')}</th>
                                            <th scope="col" className="px-3 py-2 text-xs font-semibold text-(--app-muted-foreground)">{t('positions.organizationUnit')}</th>
                                            <th scope="col" className="px-3 py-2 text-xs font-semibold text-(--app-muted-foreground)">{t('positions.organization')}</th>
                                        </tr>
                                    </thead>
                                    {repeatedOldCodes.items.map((item) => {
                                        const selected = filters.old_code === item.old_code;
                                        // A last row says how many carry the code outside the user's institutions.
                                        const rows = [...item.positions, ...(item.hidden > 0 || item.positions.length === 0 ? [null] : [])];

                                        return (
                                            <tbody key={item.old_code} className={cx('border-t border-(--app-border)', selected && 'bg-red-50/60 dark:bg-red-900/10')}>
                                                {rows.map((position, index) => (
                                                    <tr key={position?.id ?? 'hidden'} className={index > 0 ? 'border-t border-dashed border-(--app-border)' : undefined}>
                                                        {index === 0 && (
                                                            <th scope="rowgroup" rowSpan={rows.length} className="w-44 px-3 py-2 align-top font-normal">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => showRepeatedCode(item)}
                                                                    title={t('positions.oldCodeRepeatedTooltip').replace(':code', item.old_code).replace(':count', String(item.total))}
                                                                    className="inline-flex items-center gap-2 rounded-sm text-left hover:underline focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary"
                                                                >
                                                                    <span className="font-mono font-semibold text-(--app-foreground)">{item.old_code}</span>
                                                                    <span className={badgeClassName('danger')}>× {item.total}</span>
                                                                </button>
                                                            </th>
                                                        )}
                                                        {position ? (
                                                            <>
                                                                <td className="px-3 py-2">
                                                                    <Link
                                                                        href={route('positions.show', position.id)}
                                                                        title={position.job_position_code}
                                                                        className="text-(--app-foreground) hover:text-primary hover:underline"
                                                                    >
                                                                        {localizedName(position.title_en, position.title_am, locale)}
                                                                    </Link>
                                                                    {!position.is_active && (
                                                                        <span className={cx(badgeClassName('neutral'), 'ml-2')}>{t('common.inactive')}</span>
                                                                    )}
                                                                </td>
                                                                <td className="px-3 py-2 text-(--app-muted-foreground)">
                                                                    {position.unit_name_en ? localizedName(position.unit_name_en, position.unit_name_am, locale) : '—'}
                                                                </td>
                                                                <td className="px-3 py-2 text-(--app-muted-foreground)">
                                                                    {position.organization_name_en ? organizationName(position.organization_name_en, position.organization_name_am) : '—'}
                                                                </td>
                                                            </>
                                                        ) : (
                                                            <td colSpan={3} className="px-3 py-2 text-xs italic text-(--app-muted-foreground)">
                                                                {t('positions.repeatedOldCodeHidden').replace(':count', item.hidden.toLocaleString())}
                                                            </td>
                                                        )}
                                                    </tr>
                                                ))}
                                            </tbody>
                                        );
                                    })}
                                </table>
                            </div>
                            {filters.repeated_old_code !== '1' && (
                                <button type="button" onClick={showAllRepeated} className={buttonClassName({ variant: 'outline', size: 'sm' })}>
                                    {t('positions.showRepeatedOldCodePositions')}
                                </button>
                            )}
                        </div>
                    </details>
                )}

                <FilterPanel
                    label={t('positions.registryFilters')}
                    onSubmit={submitFilters}
                    onReset={resetFilters}
                    hasActiveFilters={hasActiveFilters}
                    processing={loading}
                    submitLabel={loading ? t('common.loading') : t('common.filter')}
                >
                    <FilterField label={t('common.search')} wide>
                        <Input type="search" placeholder={t('positions.searchPositions')} value={filterForm.data.search} onChange={(e) => filterForm.setData('search', e.target.value)} />
                    </FilterField>
                    {(!isOrganizationScoped || organizations.length > 1) && (
                        <FilterField label={t('positions.organization')}>
                            <Select value={filterForm.data.organization_id} onChange={(e) => updateScopeFilter('organization_id', e.target.value)}>
                                <option value="">{t('positions.allOrganizations')}</option>
                                {organizations.map((organization) => (
                                    <option key={organization.id} value={organization.id}>
                                        {organizationName(organization.name_en, organization.name_am)}
                                    </option>
                                ))}
                            </Select>
                        </FilterField>
                    )}
                    <FilterField label={t('positions.organizationUnit')}>
                        <Select
                            value={filterForm.data.organization_unit_id}
                            onChange={(e) => updateScopeFilter('organization_unit_id', e.target.value)}
                            disabled={organizationUnits.length === 0}
                        >
                            <option value="">{t('positions.allOrganizationUnits')}</option>
                            {organizationUnits.map((unit) => (
                                <option key={unit.id} value={unit.id}>
                                    {localizedName(unit.name_en, unit.name_am, locale)}
                                </option>
                            ))}
                        </Select>
                    </FilterField>
                    <FilterField label={t('positions.jobFamily')}>
                        <Select value={filterForm.data.job_family} onChange={(e) => filterForm.setData('job_family', e.target.value)}>
                            <option value="">{t('positions.allJobFamilies')}</option>
                            {jobFamilies.map((family) => (
                                <option key={family} value={family}>{family}</option>
                            ))}
                        </Select>
                    </FilterField>
                    <FilterField label={t('positions.gradeLevel')}>
                        <Input value={filterForm.data.grade_level} onChange={(e) => filterForm.setData('grade_level', e.target.value)} />
                    </FilterField>
                    <FilterField label={t('common.status')}>
                        <Select value={filterForm.data.is_active} onChange={(e) => filterForm.setData('is_active', e.target.value)}>
                            <option value="">{t('common.allStatuses')}</option>
                            <option value="1">{t('common.active')}</option>
                            <option value="0">{t('common.inactive')}</option>
                        </Select>
                    </FilterField>
                    <FilterField label={t('positions.occupancyFilter')}>
                        <Select value={filterForm.data.occupancy} onChange={(e) => filterForm.setData('occupancy', e.target.value)}>
                            <option value="">{t('positions.occupancyAll')}</option>
                            <option value="vacant">{t('positions.occupancyVacant')}</option>
                            <option value="held">{t('positions.occupancyHeld')}</option>
                        </Select>
                    </FilterField>
                    <FilterField label={t('positions.oldCode')}>
                        <Select value={filterForm.data.repeated_old_code} onChange={(e) => filterForm.setData('repeated_old_code', e.target.value)}>
                            <option value="">{t('positions.oldCodeFilterAll')}</option>
                            <option value="1">{t('positions.oldCodeFilterRepeated')}</option>
                        </Select>
                    </FilterField>
                </FilterPanel>

                <section aria-busy={loading} className={cx(tableContainerClassName, 'min-w-0')}>
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-(--app-border) px-4 py-3">
                        <div>
                        <h2 className="text-sm font-semibold text-(--app-foreground)">
                            {t('positions.registryTitle')}
                            {selectedUnit && (
                                <span className="ml-2 font-normal text-(--app-muted-foreground)">· {localizedName(selectedUnit.name_en, selectedUnit.name_am, locale)}</span>
                            )}
                        </h2>
                        {filters.old_code && (
                            <span className={cx(badgeClassName('warning'), 'mt-2 gap-1.5')}>
                                {t('positions.oldCode')}: <span className="font-mono">{filters.old_code}</span>
                                <button type="button" onClick={clearOldCode} aria-label={t('positions.clearOldCodeFilter')} title={t('positions.clearOldCodeFilter')} className="rounded-full hover:opacity-70 focus:outline-hidden focus:ring-2 focus:ring-primary">
                                    <XIcon className="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </span>
                        )}
                        </div>
                        {selected.length > 0 && (
                            <button type="button" onClick={handleApproveSelected} className={buttonClassName({ variant: 'primary', size: 'sm' })}>
                                {t('positionEstablishments.approveSelected').replace(':count', String(selected.length))}
                            </button>
                        )}
                    </div>
                    {positions.length === 0 ? (
                        <EmptyState title={t('positions.noPositionsFound')} />
                    ) : (
                        <>
                        <div className="hidden overflow-x-auto md:block">
                            <TableTools id="positions-index"><table className={cx(tableClassName, 'min-w-full text-left')}>
                                <caption className="sr-only">{t('positions.registryTitle')}</caption>
                                <thead className={tableHeadClassName}>
                                    <tr>
                                        {tableColumns.map((column, index) => (
                                            <th key={`${column.label}-${index}`} scope="col" className={`px-4 py-2.5 text-xs font-semibold text-(--app-muted-foreground) ${column.align ?? ''}`}>
                                                {column.header ?? column.label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className={tableBodyClassName}>
                                    {positions.map((position) => {
                                        const title = localizedName(position.title_en, position.title_am, locale);
                                        const organizationLabel = position.organization
                                            ? organizationName(position.organization.name_en, position.organization.name_am ?? null)
                                            : t('common.unassigned');
                                        const unitLabel = position.organization_unit
                                            ? localizedName(position.organization_unit.name_en, position.organization_unit.name_am, locale)
                                            : t('common.unassigned');
                                        const occupationLabel = position.occupation
                                            ? localizedName(position.occupation.name_en, position.occupation.name_am, locale)
                                            : '—';

                                        return (
                                            <tr key={position.id} className={tableRowClassName}>
                                                {/* First column: a checkbox on drafts for approvers, the approved sign on approved positions. */}
                                                <td className={cx(tableCellClassName, 'w-8')}>
                                                    {position.establishment?.status === 'approved' ? (
                                                        <span title={t('positionEstablishments.statusApproved')} aria-label={t('positionEstablishments.statusApproved')} className="inline-flex text-green-600 dark:text-green-400">
                                                            <CheckCircle className="h-4 w-4" />
                                                        </span>
                                                    ) : can.approve_establishment ? (
                                                        <input type="checkbox" className="h-4 w-4 rounded border-(--app-border)" checked={selected.includes(position.id)} onChange={() => toggleOne(position.id)}
                                                            aria-label={t('positionEstablishments.selectRow').replace(':code', position.job_position_code)} />
                                                    ) : null}
                                                </td>
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap')}>
                                                    <div className="flex items-center gap-1.5">
                                                        <Link href={route('positions.show', position.id)} className="font-mono font-medium text-primary hover:text-primary-hover dark:text-primary">
                                                            {position.job_position_code}
                                                        </Link>
                                                        {/* Locked at a glance, beside the code (ADR 0055). */}
                                                        {/* The lock sign shows only while locked; an opened position carries none. */}
                                                        {position.establishment?.status === 'approved' && position.is_locked && (
                                                            <span title={t('positions.locked')} aria-label={t('positions.locked')} className="inline-flex text-(--app-muted-foreground)">
                                                                <LockIcon className="h-4 w-4" />
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>
                                                {/* The old (pre-BPR) position number. */}
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap font-mono text-(--app-muted-foreground)')}>
                                                    {position.old_code ?? '—'}
                                                </td>
                                                <td className={tableCellClassName}>
                                                    <div className="min-w-48">
                                                        <p className="font-medium text-(--app-foreground)" title={title}>
                                                            <span className={tableCellClampClassName()}>{title}</span>
                                                        </p>
                                                        {/* The BPR name only when it says something the title does not. */}
                                                        {position.bpr_name && position.bpr_name.trim() !== title.trim() && (
                                                            <p className="text-xs text-(--app-muted-foreground)">{t('positions.bprName')}: {position.bpr_name}</p>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className={cx(tableCellClassName, 'text-(--app-muted-foreground)')} title={occupationLabel}>
                                                    <span className={tableCellClampClassName()}>{occupationLabel}</span>
                                                </td>
                                                {showOrganizationColumn && (
                                                    <td className={cx(tableCellClassName, 'text-(--app-muted-foreground)')} title={organizationLabel}>
                                                        <span className={tableCellClampClassName()}>{organizationLabel}</span>
                                                    </td>
                                                )}
                                                <td className={cx(tableCellClassName, 'text-(--app-muted-foreground)')} title={unitLabel}>
                                                    <span className={tableCellClampClassName()}>{unitLabel}</span>
                                                </td>
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap text-(--app-muted-foreground)')}>{position.grade_level ?? '—'}</td>
                                                {/* Occupancy only: held or vacant. The holder is on the position's own page. */}
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap')}>
                                                    {position.holder ? (
                                                        <span className={badgeClassName('success')}>{t('positions.seatHeld')}</span>
                                                    ) : (
                                                        <span className={badgeClassName('warning')}>{t('positions.seatVacant')}</span>
                                                    )}
                                                </td>
                                                <td className={tableCellClassName}>
                                                    <StatusBadge status={position.is_active ? 'active' : 'inactive'} label={statusLabel(position.is_active ? 'active' : 'inactive')} />
                                                </td>
                                                <td className={tableCellClassName}>
                                                    {position.establishment?.status === 'approved' ? (
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className={badgeClassName('success')}>
                                                                <span className="h-1.5 w-1.5 rounded-full bg-green-500" />
                                                                {t('positionEstablishments.statusApproved')}
                                                            </span>
                                                            {/* The assignment lock (ADR 0055): approved means locked until opened for one placement. */}
                                                            <span className={badgeClassName(position.is_locked ? 'neutral' : 'warning')} title={t('positions.lockedHelp')}>
                                                                {position.is_locked ? t('positions.locked') : t('positions.openForAssignment')}
                                                            </span>
                                                            {position.can.unlock && (position.is_locked ? (
                                                                <button type="button" onClick={() => handleUnlock(position)} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{t('positions.unlock')}</button>
                                                            ) : (
                                                                <button type="button" onClick={() => handleLock(position)} className={buttonClassName({ variant: 'ghost', size: 'sm' })}>{t('positions.lock')}</button>
                                                            ))}
                                                        </div>
                                                    ) : can.approve_establishment ? (
                                                        <button type="button" onClick={() => handleApproveEstablishment(position)} className={buttonClassName({ variant: 'outline', size: 'sm' })}>
                                                            {t('positionEstablishments.approve')}
                                                        </button>
                                                    ) : (
                                                        <span className="text-xs text-(--app-muted-foreground)">—</span>
                                                    )}
                                                </td>
                                                {/* Flags: an old code that more than one position in the organization carries. */}
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap')}>
                                                    {position.old_code_count > 1 ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => showOldCodeRepeats(position)}
                                                            title={t('positions.oldCodeRepeatedTooltip').replace(':code', position.old_code ?? '').replace(':count', String(position.old_code_count))}
                                                            className="inline-flex items-center gap-1 rounded-control font-medium text-amber-700 hover:underline focus:outline-hidden focus:ring-2 focus:ring-primary dark:text-amber-400"
                                                        >
                                                            <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
                                                            {t('positions.oldCodeRepeated').replace(':count', String(position.old_code_count))}
                                                        </button>
                                                    ) : (
                                                        <span className="text-(--app-muted-foreground)">{t('common.none')}</span>
                                                    )}
                                                </td>
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap text-right')}>
                                                    <div className="flex justify-end">
                                                        <AppActionMenu items={actionItems(position)} />
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table></TableTools>
                        </div>

                        {/* Phones get a card per position, as the employee list does. */}
                        <ul className="divide-y divide-(--app-border) md:hidden">
                            {positions.map((position) => (
                                <li key={position.id}>
                                    <Link href={route('positions.show', position.id)} className="block p-4 hover:bg-(--app-surface-muted)">
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="truncate font-medium text-(--app-foreground)">{localizedName(position.title_en, position.title_am, locale)}</p>
                                            <StatusBadge status={position.is_active ? 'active' : 'inactive'} label={statusLabel(position.is_active ? 'active' : 'inactive')} />
                                        </div>
                                        <p className="truncate font-mono text-xs text-(--app-muted-foreground)">
                                            {position.job_position_code}{position.old_code ? ` · ${t('positions.oldCode')}: ${position.old_code}` : ''}
                                        </p>
                                        <p className="mt-1 truncate text-xs text-(--app-muted-foreground)">
                                            {position.organization_unit ? localizedName(position.organization_unit.name_en, position.organization_unit.name_am, locale) : t('common.unassigned')}
                                        </p>
                                        {position.occupation && (
                                            <p className="mt-1 truncate text-xs text-(--app-muted-foreground)">
                                                {t('positions.occupation')}: {localizedName(position.occupation.name_en, position.occupation.name_am, locale)}
                                            </p>
                                        )}
                                        <p className="mt-1 truncate text-xs text-(--app-muted-foreground)">
                                            {position.holder ? t('positions.seatHeld') : t('positions.seatVacant')}
                                        </p>
                                        {position.old_code_count > 1 && (
                                            <p className="mt-1 inline-flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-400">
                                                <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
                                                {t('positions.oldCodeRepeated').replace(':count', String(position.old_code_count))}
                                            </p>
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        </>
                    )}
                    <ListPagination meta={positions_pagination} label={t('positions.registryPagination')} disabled={loading || filtersChanged} onPageChange={goToPage} />
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
