import { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import StatusBadge from '@/Components/StatusBadge';
import StatCard from '@/Components/StatCard';
import { AlertTriangle, CheckCircle, CreditCard, UserIcon, Users, ChevronDown, ChevronUp, ChevronUpDown, EyeIcon, PencilIcon, Plus, TrashIcon } from '@/Components/Icons';
import { useLocale } from '@/hooks/useLocale';
import { useConfirm } from '@/hooks/useConfirm';
import { toast } from '@/lib/toast';
import { localizedName } from '@/utils/localizedName';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import type { OrganizationSummary } from '@/types/organizationUnit';

import { FilterField, FilterPanel, Input, ListPagination, Select, buttonClassName, cx, tableBodyClassName, tableCellClampClassName, tableCellClassName, tableClassName, tableContainerClassName, tableHeadClassName, tableRowClassName, TableTools } from '@/Components/ui';
import AppActionMenu from '@/Components/ui/AppActionMenu';
const EMPLOYMENT_TYPES = ['permanent', 'contract', 'temporary', 'probation', 'daily_labor', 'intern', 'other'] as const;
const SYSTEM_STATUSES = ['draft', 'active', 'suspended', 'transferred', 'retired', 'terminated', 'deceased'] as const;

type Option = {
    id: string;
    code?: string | null;
    name_en?: string;
    name_am?: string | null;
    title_en?: string;
    title_am?: string | null;
    job_position_code?: string | null;
    old_code?: string | null;
    organization_id?: string | null;
    organization_unit_id?: string | null;
};

type PositionOption = Option & {
    occupancy_status?: 'vacant' | 'occupied';
};

type EmployeeRow = {
    id: string;
    employee_number: string;
    full_name: string;
    /* Sent so `localization.employee_name_display` can shorten the name. */
    first_name?: string | null;
    last_name?: string | null;
    phone: string | null;
    email: string | null;
    photo_url: string | null;
    status: string;
    employment_type: string | null;
    duplicate_flags_count?: number;
    has_active_card?: boolean;
    current_assignment?: {
        assignment_status?: string | null;
        organization?: { id?: string; name_en: string; name_am?: string | null } | null;
        organization_unit?: { id?: string; code: string | null; name_en: string; name_am?: string | null } | null;
        position?: { id?: string; job_position_code?: string | null; old_code?: string | null; bpr_name?: string | null; title_en: string; title_am?: string | null } | null;
    } | null;
};

type EmployeesPagination = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    /** More matches than the deepest page shows: ask for a search or filter. */
    page_limit_reached?: boolean;
};

type SortColumn = 'full_name' | 'employee_number' | 'employment_type' | 'status' | 'created_at';

type SortState = {
    column: SortColumn;
    direction: 'asc' | 'desc';
};

type Filters = {
    search?: string;
    status?: string;
    organization_id?: string;
    organization_unit_id?: string;
    position_id?: string;
    employment_type?: string;
};

interface Props {
    isOrganizationScoped: boolean;
    selectedOrganization: OrganizationSummary | null;
    selectedPosition: PositionOption | null;
    organizations: Option[];
    organizationUnits: Option[];
    positions: Option[];
    showOrganizationColumn: boolean;
    employees: EmployeeRow[];
    employees_pagination?: EmployeesPagination;
    filters: Filters;
    sort: SortState;
    can: { create: boolean; update: boolean; delete?: boolean };
    /** The statuses to filter by, when the server has its own list (the Core adds its verification stage). */
    statusOptions?: string[];
    /** Figures for the place the list shows; a server that does not send them shows no cards. */
    employeeSummary?: EmployeeSummary;
}

type EmployeeSummary = {
    total: number;
    active: number;
    female: number;
    male: number;
    without_card: number;
    duplicates: number;
};

export default function EmployeesIndex({
    isOrganizationScoped,
    selectedOrganization,
    selectedPosition,
    organizations,
    organizationUnits,
    positions,
    showOrganizationColumn,
    employees,
    employees_pagination,
    filters,
    sort,
    can,
    statusOptions,
    employeeSummary,
}: Props) {
    const { t, locale } = useLocale();
    const { confirm } = useConfirm();

    // A registration made by mistake: the server refuses any record that has become a history.
    async function handleDelete(id: string) {
        const { confirmed, reason } = await confirm({
            title: t('employees.deleteMistakenTitle'),
            description: t('employees.deleteMistakenDescription'),
            confirmLabel: t('employees.deleteMistaken'),
            cancelLabel: t('confirmations.cancel'),
            variant: 'danger',
            requireReason: true,
            reasonLabel: t('employees.deleteReasonLabel'),
        });
        if (confirmed) {
            router.delete(route('employees.destroy', id), {
                data: { reason: reason ?? '' },
                preserveScroll: true,
                // The refusal names what makes the record a history; without this the list said nothing.
                onError: (errors) => toast.error(errors.employee ?? errors.reason ?? t('common.error')),
            });
        }
    }
    /* Localization settings govern how organization and employee names read. */
    const { organizationName, employeeName } = useDisplayFormat();
    const [loading, setLoading] = useState(false);

    const filterForm = useForm({
        search: filters.search ?? '',
        organization_id: filters.organization_id ?? selectedOrganization?.id ?? '',
        organization_unit_id: filters.organization_unit_id ?? '',
        position_id: filters.position_id ?? selectedPosition?.id ?? '',
        employment_type: filters.employment_type ?? '',
        status: filters.status ?? '',
    });
    useEffect(() => {
        filterForm.setData({
            search: filters.search ?? '', organization_id: filters.organization_id ?? selectedOrganization?.id ?? '',
            organization_unit_id: filters.organization_unit_id ?? '', position_id: filters.position_id ?? selectedPosition?.id ?? '',
            employment_type: filters.employment_type ?? '', status: filters.status ?? '',
        });
    }, [filters, selectedOrganization?.id, selectedPosition?.id]);

    /*
     * Filters apply with the Filter button (or Enter), as on every admin list:
     * one query per intent rather than one per keystroke against the whole
     * registry. Organization and unit are the exception: the unit and
     * position options come from the server, so choosing one reloads them.
     */
    const visitOptions = {
        preserveState: true, preserveScroll: true,
        onStart: () => setLoading(true), onFinish: () => setLoading(false),
        onError: () => toast.error(t('employees.registryLoadError')),
    };

    const selectedPositionIsOccupied = selectedPosition?.occupancy_status === 'occupied';

    const createParams = new URLSearchParams();
    if (filters.organization_id) createParams.set('organization_id', filters.organization_id);
    if (filters.organization_unit_id) createParams.set('organization_unit_id', filters.organization_unit_id);
    if (filters.position_id) createParams.set('position_id', filters.position_id);
    const createHref = `${route('employees.create')}${createParams.toString() ? `?${createParams.toString()}` : ''}`;

    function statusLabel(status: string): string | undefined {
        const translated = t(`employees.${status}`);
        return translated === `employees.${status}` ? undefined : translated;
    }

    /* Sort survives every filter change and page step, so it is merged in here
     * rather than at each of the five call sites. */
    function withSort<T extends Record<string, string | number | undefined>>(params: T) {
        return { ...params, sort: sort.column, direction: sort.direction };
    }

    function submitFilters() {
        router.get(route('employees.index'), withSort(filterForm.data), visitOptions);
    }

    /* Clicking a heading re-sorts on that column; clicking the active one flips
     * the direction. Sorting always returns to page one — page 3 of the old
     * order holds different people in the new one. */
    function toggleSort(column: SortColumn) {
        router.get(
            route('employees.index'),
            {
                ...filterForm.data,
                sort: column,
                direction: sort.column === column && sort.direction === 'asc' ? 'desc' : 'asc',
            },
            visitOptions,
        );
    }

    function updateFilter(key: 'organization_id' | 'organization_unit_id' | 'position_id', value: string) {
        if (key === 'organization_id') {
            const next = {
                ...filterForm.data,
                organization_id: value,
                organization_unit_id: '',
                position_id: '',
            };
            filterForm.setData(next);
            router.get(route('employees.index'), withSort(next), visitOptions);
            return;
        }

        if (key === 'organization_unit_id') {
            const next = {
                ...filterForm.data,
                organization_unit_id: value,
                position_id: '',
            };
            filterForm.setData(next);
            router.get(route('employees.index'), withSort(next), visitOptions);
            return;
        }

        filterForm.setData(key, value);
    }

    function goToPage(page: number) {
        router.get(route('employees.index'), withSort({ ...filters, page }), visitOptions);
    }

    /* Clears every filter in one action rather than resetting six controls. */
    function resetFilters() {
        router.get(route('employees.index'), {}, { ...visitOptions, preserveState: false });
    }

    const hasActiveFilters = Object.entries(filterForm.data).some(([key, value]) => value !== ''
        && !(key === 'organization_id' && isOrganizationScoped && value === organizations[0]?.id));
    const filtersChanged = Object.entries(filterForm.data).some(([key, value]) => value !== (filters[key as keyof Filters] ?? ''));

    /* Columns carry their own sort key so the header row and the query agree on
     * what is sortable; the assignment columns live on a joined table and are
     * deliberately left out. */
    const tableColumns: { label: string; sort?: SortColumn; align?: string }[] = [
        { label: t('employees.columnPhoto') },
        { label: t('employees.employeeNumber'), sort: 'employee_number' },
        { label: t('employees.columnName'), sort: 'full_name' },
        ...(showOrganizationColumn ? [{ label: t('employees.columnOrganization') }] : []),
        { label: t('employees.columnUnitAndPosition') },
        { label: t('employees.columnPositionNumber') },
        { label: t('employees.employmentStatus'), sort: 'status' },
        { label: t('employees.columnFlags') },
        { label: t('common.actions'), align: 'text-right' },
    ];

    /* "42% of all employees": a share reads faster than a second raw number. */
    function shareOf(value: number, whole: number, key: string): string {
        const percent = whole > 0 ? Math.round((value / whole) * 100) : 0;
        return t(key).replace(':percent', String(percent)).replace(':count', whole.toLocaleString());
    }

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('employees.title')}
                    description={selectedOrganization ? organizationName(selectedOrganization.name_en, selectedOrganization.name_am) : t('employees.registryScope')}
                    actions={
                        can.create ? (
                            selectedPositionIsOccupied ? (
                                <button
                                    type="button"
                                    onClick={() => toast.error(t('employees.positionOccupiedCannotCreate'))}
                                    title={t('employees.positionOccupiedCannotCreate')}
                                    aria-disabled="true"
                                    className={buttonClassName({ variant: 'secondary', className: 'cursor-not-allowed opacity-60' })}
                                >
                                    <Plus className="h-4 w-4" />
                                    {t('employees.addNewEmployee')}
                                </button>
                            ) : (
                                <Link
                                    href={createHref}
                                    className={buttonClassName({ variant: 'primary' })}
                                >
                                    <Plus className="h-4 w-4" />
                                    {t('employees.addNewEmployee')}
                                </Link>
                            )
                        ) : null
                    }
                />
            }
        >
            <Head title={t('employees.title')} />

            <div className="min-w-0 space-y-4">
                {employeeSummary && (
                    <section aria-label={t('employees.summaryTitle')} className="grid grid-cols-2 gap-3 lg:grid-cols-3 2xl:grid-cols-6">
                        <StatCard
                            label={t('employees.summaryTotal')}
                            value={employeeSummary.total.toLocaleString()}
                            tone="primary"
                            icon={<Users className="h-4 w-4" />}
                            hint={t('employees.summaryTotalHint')}
                        />
                        <StatCard
                            label={t('employees.summaryActive')}
                            value={employeeSummary.active.toLocaleString()}
                            tone="success"
                            icon={<CheckCircle className="h-4 w-4" />}
                            hint={shareOf(employeeSummary.active, employeeSummary.total, 'employees.summaryShareOfAll')}
                        />
                        <StatCard
                            label={t('employees.summaryFemale')}
                            value={employeeSummary.female.toLocaleString()}
                            icon={<UserIcon className="h-4 w-4" />}
                            hint={shareOf(employeeSummary.female, employeeSummary.total, 'employees.summaryShareOfAll')}
                        />
                        <StatCard
                            label={t('employees.summaryMale')}
                            value={employeeSummary.male.toLocaleString()}
                            icon={<UserIcon className="h-4 w-4" />}
                            hint={shareOf(employeeSummary.male, employeeSummary.total, 'employees.summaryShareOfAll')}
                        />
                        <StatCard
                            label={t('employees.summaryWithoutCard')}
                            value={employeeSummary.without_card.toLocaleString()}
                            tone={employeeSummary.without_card > 0 ? 'warning' : 'neutral'}
                            icon={<CreditCard className="h-4 w-4" />}
                            hint={shareOf(employeeSummary.without_card, employeeSummary.active, 'employees.summaryOfActive')}
                        />
                        <StatCard
                            label={t('employees.summaryDuplicates')}
                            value={employeeSummary.duplicates.toLocaleString()}
                            tone={employeeSummary.duplicates > 0 ? 'warning' : 'neutral'}
                            icon={<AlertTriangle className="h-4 w-4" />}
                            hint={employeeSummary.duplicates > 0 ? (
                                <Link href={route('employees.duplicates')} className="font-medium text-primary hover:underline">
                                    {t('employees.summaryDuplicatesReview')}
                                </Link>
                            ) : t('employees.summaryDuplicatesNone')}
                        />
                    </section>
                )}

                <FilterPanel
                    label={t('employees.registryFilters')}
                    onSubmit={submitFilters}
                    onReset={resetFilters}
                    hasActiveFilters={hasActiveFilters}
                    processing={loading}
                    submitLabel={loading ? t('common.loading') : t('common.filter')}
                    footer={<span role="status">{filtersChanged ? t('employees.registryApplyHint') : t('employees.registryDependentHint')}</span>}
                >
                    <FilterField label={t('common.search')} wide>
                        <Input type="search" placeholder={t('employees.searchPlaceholder')} value={filterForm.data.search} onChange={(e) => filterForm.setData('search', e.target.value)} />
                    </FilterField>
                    {(!isOrganizationScoped || organizations.length > 1) && (
                        <FilterField label={t('employees.columnOrganization')}>
                            <Select value={filterForm.data.organization_id} onChange={(e) => updateFilter('organization_id', e.target.value)}>
                                <option value="">{t('employees.allOrganizations')}</option>
                                {organizations.map((organization) => (
                                    <option key={organization.id} value={organization.id}>
                                        {organizationName(organization.name_en, organization.name_am)}
                                    </option>
                                ))}
                            </Select>
                        </FilterField>
                    )}
                    <FilterField label={t('employees.organizationUnit')}>
                        <Select value={filterForm.data.organization_unit_id} onChange={(e) => updateFilter('organization_unit_id', e.target.value)}>
                            <option value="">{t('employees.allOrganizationUnits')}</option>
                            {organizationUnits.map((unit) => (
                                <option key={unit.id} value={unit.id}>
                                    {unit.code ? `${unit.code} - ` : ''}
                                    {localizedName(unit.name_en ?? '', unit.name_am, locale)}
                                </option>
                            ))}
                        </Select>
                    </FilterField>
                    <FilterField label={t('employees.columnPosition')}>
                        <Select value={filterForm.data.position_id} onChange={(e) => updateFilter('position_id', e.target.value)}>
                            <option value="">{t('employees.allPositions')}</option>
                            {positions.map((position) => (
                                <option key={position.id} value={position.id}>
                                    {position.job_position_code ? `${position.job_position_code} - ` : ''}
                                    {localizedName(position.title_en ?? '', position.title_am, locale)}
                                    {position.old_code ? ` (${t('positions.oldCode')}: ${position.old_code})` : ''}
                                </option>
                            ))}
                        </Select>
                    </FilterField>
                    <FilterField label={t('employees.employmentType')}>
                        <Select value={filterForm.data.employment_type} onChange={(e) => filterForm.setData('employment_type', e.target.value)}>
                            <option value="">{t('employees.allEmploymentTypes')}</option>
                            {EMPLOYMENT_TYPES.map((type) => (
                                <option key={type} value={type}>
                                    {t(`employees.employmentType_${type}`)}
                                </option>
                            ))}
                        </Select>
                    </FilterField>
                    <FilterField label={t('employees.systemStatus')}>
                        <Select value={filterForm.data.status} onChange={(e) => filterForm.setData('status', e.target.value)}>
                            <option value="">{t('employees.allStatuses')}</option>
                            {(statusOptions ?? SYSTEM_STATUSES).map((status) => (
                                <option key={status} value={status}>
                                    {t(`employees.${status}`)}
                                </option>
                            ))}
                        </Select>
                    </FilterField>
                </FilterPanel>

                <section aria-busy={loading} className={cx(tableContainerClassName, 'min-w-0')}>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{t('employees.registryTitle')}</h2>
                    </div>
                    {employees.length === 0 ? (
                        <EmptyState title={t('employees.noEmployeesFound')} description={t('employees.searchFiltersHint')} />
                    ) : (
                        <>
                        <div className="hidden overflow-x-auto md:block">
                            <TableTools id="employees-index"><table className={cx(tableClassName, 'min-w-full text-left')}>
                                <caption className="sr-only">{t('employees.registryTitle')}</caption>
                                <thead className={tableHeadClassName}>
                                    <tr>
                                        {tableColumns.map((column, index) => {
                                            const isSorted = column.sort !== undefined && sort.column === column.sort;

                                            return (
                                                <th
                                                    key={`${column.label}-${index}`}
                                                    scope="col"
                                                    aria-sort={isSorted ? (sort.direction === 'asc' ? 'ascending' : 'descending') : undefined}
                                                    className={`px-4 py-2.5 text-xs font-semibold text-(--app-muted-foreground) ${column.align ?? ''}`}
                                                >
                                                    {column.sort ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => toggleSort(column.sort as SortColumn)}
                                                            title={t('employees.sortByColumn').replace(':column', column.label)}
                                                            className="inline-flex items-center gap-1 rounded-control font-semibold hover:text-(--app-foreground) focus:outline-hidden focus:ring-2 focus:ring-primary"
                                                        >
                                                            {column.label}
                                                            {isSorted ? (
                                                                sort.direction === 'asc'
                                                                    ? <ChevronUp className="h-3 w-3" aria-hidden="true" />
                                                                    : <ChevronDown className="h-3 w-3" aria-hidden="true" />
                                                            ) : (
                                                                <ChevronUpDown className="h-3 w-3 text-(--app-muted-foreground)" aria-hidden="true" />
                                                            )}
                                                            <span className="sr-only">
                                                                {isSorted
                                                                    ? t(sort.direction === 'asc' ? 'employees.sortedAscending' : 'employees.sortedDescending')
                                                                    : t('employees.sortByColumn').replace(':column', column.label)}
                                                            </span>
                                                        </button>
                                                    ) : (
                                                        column.label
                                                    )}
                                                </th>
                                            );
                                        })}
                                    </tr>
                                </thead>
                                <tbody className={tableBodyClassName}>
                                    {employees.map((employee) => {
                                        const assignment = employee.current_assignment;
                                        const contact = employee.phone ?? employee.email ?? t('employees.notAvailable');
                                        const organizationLabel = assignment?.organization
                                            ? organizationName(assignment.organization.name_en, assignment.organization.name_am)
                                            : t('common.unassigned');
                                        const unitLabel = assignment?.organization_unit
                                            ? localizedName(assignment.organization_unit.name_en, assignment.organization_unit.name_am, locale)
                                            : t('common.unassigned');
                                        const position = assignment?.position;
                                        /* The position's title reads with its unit; the position-number column holds the new and old (BPR-era) codes. */
                                        const positionTitle = position ? localizedName(position.title_en, position.title_am, locale) : null;

                                        return (
                                            <tr key={employee.id} className={tableRowClassName}>
                                                <td className={tableCellClassName}>
                                                    {employee.photo_url ? (
                                                        <img src={employee.photo_url} alt="" loading="lazy" className="h-10 w-9 rounded-control object-cover" />
                                                    ) : (
                                                        <span className="flex h-10 w-9 items-center justify-center rounded-control bg-(--app-surface-muted) text-xs font-semibold text-(--app-muted-foreground)">
                                                            {employeeName(employee).charAt(0).toUpperCase()}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap')}>
                                                    <Link
                                                        href={route('employees.show', employee.id)}
                                                        className="font-medium text-primary hover:text-primary-hover dark:text-primary"
                                                    >
                                                        {employee.employee_number}
                                                    </Link>
                                                </td>
                                                <td className={tableCellClassName}>
                                                    <div className="min-w-48">
                                                        <p className="truncate font-medium text-(--app-foreground)">{employeeName(employee)}</p>
                                                        <p className="truncate text-xs text-(--app-muted-foreground)">{contact}</p>
                                                    </div>
                                                </td>
                                                {/* Long names are held to two lines (full text in the tooltip) so a row stays a row, not a paragraph. */}
                                                {showOrganizationColumn && (
                                                    <td className={cx(tableCellClassName, 'text-(--app-muted-foreground)')} title={organizationLabel}>
                                                        <span className={tableCellClampClassName()}>{organizationLabel}</span>
                                                    </td>
                                                )}
                                                <td className={cx(tableCellClassName, 'min-w-48')}>
                                                    <p className="text-(--app-muted-foreground)" title={unitLabel}>
                                                        <span className={tableCellClampClassName()}>{unitLabel}</span>
                                                    </p>
                                                    {positionTitle && (
                                                        <p className="mt-0.5 font-medium text-(--app-foreground)" title={position?.bpr_name ? `${positionTitle} · ${t('employees.positionOld')}: ${position.bpr_name}` : positionTitle}>
                                                            <span className={tableCellClampClassName()}>{positionTitle}</span>
                                                        </p>
                                                    )}
                                                    {position?.bpr_name && (
                                                        <p className="text-xs text-(--app-muted-foreground)">{t('employees.positionOld')}: {position.bpr_name}</p>
                                                    )}
                                                </td>
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap text-(--app-muted-foreground)')}>
                                                    {position && (position.job_position_code || position.old_code) ? (
                                                        <div className="space-y-0.5">
                                                            {position.job_position_code && (
                                                                <p className="font-mono text-(--app-foreground)">
                                                                    <span className="font-sans text-xs text-(--app-muted-foreground)">{t('employees.positionNew')}: </span>
                                                                    {position.job_position_code}
                                                                </p>
                                                            )}
                                                            {position.old_code && (
                                                                <p className="font-mono text-xs">
                                                                    <span className="font-sans">{t('employees.positionOld')}: </span>
                                                                    {position.old_code}
                                                                </p>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        t('employees.notAvailable')
                                                    )}
                                                </td>
                                                {/* Employment status: the kind of employment over the record's status. */}
                                                <td className={tableCellClassName}>
                                                    <p className="mb-1 text-(--app-foreground)">
                                                        {employee.employment_type
                                                            ? t(`employees.employmentType_${employee.employment_type}`)
                                                            : t('employees.notAvailable')}
                                                    </p>
                                                    <StatusBadge status={employee.status} label={statusLabel(employee.status)} />
                                                    {employee.has_active_card !== undefined && (
                                                        <p className="mt-1 text-xs text-(--app-muted-foreground)">
                                                            {employee.has_active_card ? t('employees.activeCard') : t('employees.noActiveCard')}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className={tableCellClassName}>
                                                    {/*
                                                      * Flags is a count, so zero is a real answer — "no duplicate
                                                      * matches" — not missing data. It used to render
                                                      * "Not available", which read as though the check had failed
                                                      * to run on every clean employee, i.e. almost all of them.
                                                      */}
                                                    {(employee.duplicate_flags_count ?? 0) > 0 ? (
                                                        <span
                                                            className="inline-flex items-center gap-1 font-medium text-amber-700 dark:text-amber-400"
                                                            title={t('employees.duplicateFlagsTooltip')}
                                                        >
                                                            <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
                                                            {employee.duplicate_flags_count}
                                                            <span className="sr-only">{t('employees.duplicateFlagsTooltip')}</span>
                                                        </span>
                                                    ) : (
                                                        <span className="text-(--app-muted-foreground)">{t('common.none')}</span>
                                                    )}
                                                </td>
                                                <td className={cx(tableCellClassName, 'whitespace-nowrap text-right')}>
                                                    <div className="flex justify-end">
                                                        <AppActionMenu
                                                            items={[
                                                                { label: t('common.view'), href: route('employees.show', employee.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                                { label: t('common.edit'), href: route('employees.edit', employee.id), show: can.update, icon: <PencilIcon className="h-4 w-4" /> },
                                                                { label: t('common.delete'), onClick: () => handleDelete(employee.id), variant: 'danger', show: can.delete, icon: <TrashIcon className="h-4 w-4" /> },
                                                            ]}
                                                        />
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table></TableTools>
                        </div>

                        {/*
                          * The table above is desktop-only, so without this the
                          * registry rendered a header and a result count over an
                          * empty panel on every phone. Each card carries the same
                          * identity, placement and status the row does.
                          */}
                        <ul className="divide-y divide-(--app-border) md:hidden">
                            {employees.map((employee) => {
                                const assignment = employee.current_assignment;
                                const contact = employee.phone ?? employee.email ?? t('employees.notAvailable');
                                const unit = assignment?.organization_unit
                                    ? localizedName(assignment.organization_unit.name_en, assignment.organization_unit.name_am, locale)
                                    : t('common.unassigned');
                                const current = assignment?.position;
                                const oldName = current ? [current.bpr_name, current.old_code ? `(${current.old_code})` : null].filter(Boolean).join(' ') : '';
                                const position = current
                                    ? `${localizedName(current.title_en, current.title_am, locale)}${oldName ? ` · ${t('employees.positionOld')}: ${oldName}` : ''}`
                                    : t('employees.notAvailable');

                                return (
                                    <li key={employee.id}>
                                        <Link
                                            href={route('employees.show', employee.id)}
                                            className="block p-4 hover:bg-(--app-surface-muted)"
                                        >
                                            <div className="flex items-start gap-3">
                                                {employee.photo_url ? (
                                                    <img src={employee.photo_url} alt="" loading="lazy" className="h-11 w-10 shrink-0 rounded-control object-cover" />
                                                ) : (
                                                    <span className="flex h-11 w-10 shrink-0 items-center justify-center rounded-control bg-(--app-surface-muted) text-sm font-semibold text-(--app-muted-foreground)">
                                                        {employeeName(employee).charAt(0).toUpperCase()}
                                                    </span>
                                                )}
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-start justify-between gap-2">
                                                        <p className="truncate font-medium text-(--app-foreground)">{employeeName(employee)}</p>
                                                        <StatusBadge status={employee.status} label={statusLabel(employee.status)} />
                                                    </div>
                                                    <p className="truncate font-mono text-xs text-(--app-muted-foreground)">{employee.employee_number}</p>
                                                    <p className="mt-1 truncate text-xs text-(--app-muted-foreground)">{position}</p>
                                                    <p className="truncate text-xs text-(--app-muted-foreground)">
                                                        {showOrganizationColumn && assignment?.organization
                                                            ? `${organizationName(assignment.organization.name_en, assignment.organization.name_am)} · ${unit}`
                                                            : unit}
                                                    </p>
                                                    <p className="mt-1 truncate text-xs text-(--app-muted-foreground)">{contact}</p>
                                                    {(employee.duplicate_flags_count ?? 0) > 0 && (
                                                        <p className="mt-1 inline-flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-400">
                                                            <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />
                                                            {employee.duplicate_flags_count}
                                                            <span className="sr-only">{t('employees.duplicateFlagsTooltip')}</span>
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                        </>
                    )}
                    <ListPagination meta={employees_pagination} label={t('employees.registryPagination')} disabled={loading || filtersChanged} onPageChange={goToPage} />
                    {employees_pagination?.page_limit_reached && (
                        <p className="px-4 pb-4 text-sm text-muted-foreground">{t('employees.registryPageLimit')}</p>
                    )}
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
