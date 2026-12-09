import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Users } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { tableBodyClassName, tableClassName, tableHeadClassName, tableRowClassName, TableTools } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { localizedName } from '@/utils/localizedName';
import { Button, Card, EmptyState, FilterField, FilterPanel, Input, Pagination, Select, StatusBadge, cx } from '@euisis/ui';
import { Head, Link, router, useForm } from '@inertiajs/react';

type Named = { id: string; name_en: string | null; name_am: string | null };

type PositionRef = { id: string; job_position_code: string | null; title_en: string | null; title_am: string | null; grade_level: string | null };

export type FloatingPeriodRow = {
    id: string;
    employee: { id: string; employee_number: string | null; name_en: string | null; name_am: string | null } | null;
    organization: Named | null;
    host_unit: Named | null;
    from_position: PositionRef | null;
    grade: string | null;
    step_no: number | null;
    reason: string;
    decision_reference: string | null;
    decision_date: string | null;
    started_on: string;
    notes: string | null;
    days?: number;
    ended_on?: string | null;
    end_kind?: string | null;
    pay_outcome?: string | null;
    to_position?: PositionRef | null;
    to_organization?: { id: string; name_en: string | null; name_am: string | null } | null;
    placement_reference?: string | null;
};

type Props = {
    periods: { data: FloatingPeriodRow[]; current_page: number; last_page: number; per_page: number; total: number };
    filters: { organization_id: string | null; search: string; show: 'open' | 'ended' };
    organizations: Named[];
    can: { manage: boolean };
};

export default function FloatingEmployeesIndex({ periods, filters, organizations, can }: Props) {
    const { t, locale } = useLocale();
    const form = useForm({ organization_id: filters.organization_id ?? '', search: filters.search ?? '', show: filters.show });
    const ended = filters.show === 'ended';
    const cell = 'px-4 py-3';

    function visit(params: Record<string, string | number>) {
        router.get(route('floating-employees.index'), params, { preserveState: true, preserveScroll: true });
    }

    function current(): Record<string, string> {
        const params: Record<string, string> = { show: form.data.show };
        if (form.data.organization_id) params.organization_id = form.data.organization_id;
        if (form.data.search) params.search = form.data.search;

        return params;
    }

    function positionLabel(position: PositionRef | null | undefined): string {
        return position ? (localizedName(position.title_en ?? '', position.title_am, locale) || '—') : '—';
    }

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('floatingEmployees.title')}
                    description={t('floatingEmployees.description')}
                    actions={can.manage ? <Button as={Link} href={route('floating-employees.create')}>{t('floatingEmployees.makeFloating')}</Button> : undefined}
                />
            }
        >
            <Head title={t('floatingEmployees.title')} />

            <div className="space-y-6">
                <FilterPanel
                    onSubmit={() => visit(current())}
                    onReset={() => visit({ show: filters.show })}
                    hasActiveFilters={Boolean(filters.organization_id) || filters.search !== ''}
                >
                    <FilterField label={t('common.search')} wide>
                        <Input type="search" value={form.data.search} placeholder={t('floatingEmployees.searchPlaceholder')} onChange={(event) => form.setData('search', event.target.value)} />
                    </FilterField>
                    {organizations.length > 1 && (
                        <FilterField label={t('floatingEmployees.columns.organization')}>
                            <Select value={form.data.organization_id} onChange={(event) => form.setData('organization_id', event.target.value)}>
                                <option value="">{t('common.all')}</option>
                                {organizations.map((organization) => (
                                    <option key={organization.id} value={organization.id}>{localizedName(organization.name_en ?? '', organization.name_am, locale)}</option>
                                ))}
                            </Select>
                        </FilterField>
                    )}
                    <FilterField label={t('common.status')}>
                        <Select
                            value={form.data.show}
                            onChange={(event) => {
                                const show = event.target.value as 'open' | 'ended';
                                form.setData('show', show);
                                visit({ ...current(), show });
                            }}
                        >
                            <option value="open">{t('floatingEmployees.showOpen')}</option>
                            <option value="ended">{t('floatingEmployees.showEnded')}</option>
                        </Select>
                    </FilterField>
                </FilterPanel>

                <Card className="overflow-hidden p-0">
                    {periods.data.length === 0 ? (
                        <EmptyState icon={<Users className="h-8 w-8" />} title={t(ended ? 'floatingEmployees.emptyEnded' : 'floatingEmployees.empty')} />
                    ) : (
                        <div className="overflow-x-auto">
                            <TableTools id="floating-employees">
                                <table className={cx(tableClassName, 'min-w-full text-left')}>
                                    <thead className={tableHeadClassName}>
                                        <tr>
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.employee')}</th>
                                            {organizations.length > 1 && <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.organization')}</th>}
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.fromPosition')}</th>
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.grade')}</th>
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.hostUnit')}</th>
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.since')}</th>
                                            {ended && <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.ended')}</th>}
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.days')}</th>
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.reason')}</th>
                                            <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.decision')}</th>
                                            {ended && <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.outcome')}</th>}
                                            {ended && <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.pay')}</th>}
                                            {!ended && can.manage && <th scope="col" className={cell}><span className="sr-only">{t('floatingEmployees.place')}</span></th>}
                                        </tr>
                                    </thead>
                                    <tbody className={tableBodyClassName}>
                                        {periods.data.map((period) => (
                                            <tr key={period.id} className={tableRowClassName}>
                                                <td className={cx(cell, 'min-w-48')}>
                                                    {period.employee ? (
                                                        <Link href={route('employees.show', period.employee.id)} className="font-medium hover:text-primary hover:underline">
                                                            {localizedName(period.employee.name_en ?? '', period.employee.name_am, locale)}
                                                        </Link>
                                                    ) : '—'}
                                                    <p className="mt-0.5 font-mono text-xs text-(--app-muted-foreground)">{period.employee?.employee_number ?? ''}</p>
                                                </td>
                                                {organizations.length > 1 && <td className={cx(cell, 'min-w-40')}>{period.organization ? localizedName(period.organization.name_en ?? '', period.organization.name_am, locale) : '—'}</td>}
                                                <td className={cx(cell, 'min-w-44')}>{positionLabel(period.from_position)}</td>
                                                <td className={cx(cell, 'whitespace-nowrap')}>{period.grade ?? '—'}{period.step_no !== null && period.step_no !== undefined ? ` / ${period.step_no}` : ''}</td>
                                                <td className={cx(cell, 'min-w-40')}>{period.host_unit ? localizedName(period.host_unit.name_en ?? '', period.host_unit.name_am, locale) : '—'}</td>
                                                <td className={cx(cell, 'whitespace-nowrap')}><LocalizedDateDisplay value={period.started_on} /></td>
                                                {ended && <td className={cx(cell, 'whitespace-nowrap')}>{period.ended_on ? <LocalizedDateDisplay value={period.ended_on} /> : '—'}</td>}
                                                <td className={cx(cell, 'whitespace-nowrap tabular-nums')}>{(period.days ?? 0).toLocaleString()}</td>
                                                <td className={cx(cell, 'whitespace-nowrap')}>{t(`floatingEmployees.reasons.${period.reason}`)}</td>
                                                <td className={cx(cell, 'whitespace-nowrap')}>{period.decision_reference ?? '—'}</td>
                                                {ended && (
                                                    <td className={cx(cell, 'min-w-44')}>
                                                        {period.end_kind ? t(`floatingEmployees.endKinds.${period.end_kind}`) : '—'}
                                                        {period.to_position && <p className="mt-0.5 text-xs text-(--app-muted-foreground)">{positionLabel(period.to_position)}</p>}
                                                        {period.to_organization && (
                                                            <p className="mt-0.5 text-xs text-(--app-muted-foreground)">
                                                                {localizedName(period.to_organization.name_en ?? '', period.to_organization.name_am, locale)}
                                                                {period.placement_reference ? ` · ${period.placement_reference}` : ''}
                                                            </p>
                                                        )}
                                                    </td>
                                                )}
                                                {ended && (
                                                    <td className={cx(cell, 'whitespace-nowrap')}>
                                                        {period.pay_outcome ? (
                                                            <StatusBadge tone={period.pay_outcome === 'raised' ? 'success' : 'neutral'}>{t(`floatingEmployees.payOutcomes.${period.pay_outcome}`)}</StatusBadge>
                                                        ) : '—'}
                                                    </td>
                                                )}
                                                {!ended && can.manage && (
                                                    <td className={cx(cell, 'whitespace-nowrap text-right')}>
                                                        <Button as={Link} size="sm" variant="outline" href={route('floating-employees.place', period.id)}>{t('floatingEmployees.place')}</Button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </TableTools>
                        </div>
                    )}

                    <Pagination
                        meta={{ currentPage: periods.current_page, lastPage: periods.last_page, perPage: periods.per_page, total: periods.total }}
                        onPageChange={(page) => visit({ ...current(), page })}
                        className="border-t border-(--app-border) px-4 py-3"
                    />
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
