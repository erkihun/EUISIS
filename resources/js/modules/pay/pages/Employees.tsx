import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { FilterField, FilterPanel, ListPagination, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, RatesMissing, TitledTable } from '@/modules/pay/components/Common';
import { inputCls, mutedCls, usePay } from '@/modules/pay/lib/helpers';
import type { EmployeeRef, Paginated } from '@/modules/pay/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface Row extends EmployeeRef {
    current: { grade: string | null; step_no: number | null; basic_salary: string; effective_from: string; allowances_total: string; gross: string; net: string | null } | null;
}

interface Filters {
    search: string;
    only: string;
}

interface Props {
    payEmployees: Paginated<Row>;
    filters: Filters;
    payRatesSet: boolean;
    today: string;
}

/** The pay register of the institution: every employee in the officer's scope and their current pay. */
export default function Employees({ payEmployees, filters, payRatesSet }: Props): JSX.Element {
    const { pt, name, money } = usePay();
    const [draft, setDraft] = useState<Filters>(filters);
    const permissions = ((usePage().props.auth as { permissions?: string[] } | undefined)?.permissions) ?? [];
    const active = Object.values(filters).some((value) => value !== '');
    const apply = (next: Filters) => router.get(route('pay.employees.index'), Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')), { preserveState: true });

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('employees.title')} description={pt('employees.description')} />}>
            <Head title={pt('employees.title')} />
            <ActionErrors />
            <div className="space-y-4 pb-4">
                {!payRatesSet && <RatesMissing canSettings={permissions.includes('pay.settings.manage')} />}
                <FilterPanel onSubmit={() => apply(draft)} onReset={() => router.get(route('pay.employees.index'))} hasActiveFilters={active}>
                    <FilterField label={pt('employees.search')} wide><input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} /></FilterField>
                    <FilterField label={pt('employees.only')}>
                        <select className={inputCls} value={draft.only} onChange={(e) => setDraft({ ...draft, only: e.target.value })}>
                            <option value="">{pt('employees.onlyAll')}</option>
                            <option value="without_pay">{pt('employees.onlyWithoutPay')}</option>
                        </select>
                    </FilterField>
                </FilterPanel>

                <TitledTable title={pt('employees.tableTitle')} toolsId="pay-employees"
                    empty={payEmployees.data.length === 0 ? { title: pt(active ? 'employees.noMatches' : 'employees.emptyTitle'), description: active ? undefined : pt('employees.emptyDescription') } : null}>
                    <THead>
                        <Tr>
                            <Th>{pt('table.employee')}</Th>
                            <Th>{pt('table.number')}</Th>
                            <Th>{pt('table.gradeStep')}</Th>
                            <Th className="text-end">{pt('table.basic')}</Th>
                            <Th className="text-end">{pt('table.allowances')}</Th>
                            <Th className="text-end">{pt('table.gross')}</Th>
                            <Th className="text-end">{pt('table.net')}</Th>
                            <Th>{pt('table.since')}</Th>
                        </Tr>
                    </THead>
                    <TBody>
                        {payEmployees.data.map((row) => (
                            <Tr key={row.id}>
                                <Td><Link href={route('pay.employees.show', row.id)} className="font-medium text-primary hover:underline">{name(row)}</Link></Td>
                                <Td>{row.employee_number ?? '—'}</Td>
                                <Td>{row.current ? <>{row.current.grade ?? '—'}{row.current.step_no !== null ? ` / ${row.current.step_no}` : ''}</> : <span className={cx(mutedCls, 'text-xs')}>{pt('employees.noPay')}</span>}</Td>
                                <Td className="text-end tabular-nums">{row.current ? money(row.current.basic_salary) : '—'}</Td>
                                <Td className="text-end tabular-nums">{row.current ? money(row.current.allowances_total) : '—'}</Td>
                                <Td className="text-end tabular-nums">{row.current ? money(row.current.gross) : '—'}</Td>
                                <Td className="text-end tabular-nums">{row.current?.net ? money(row.current.net) : '—'}</Td>
                                <Td>{row.current ? <LocalizedDateDisplay value={row.current.effective_from} /> : '—'}</Td>
                            </Tr>
                        ))}
                    </TBody>
                </TitledTable>
                <ListPagination meta={payEmployees} />
            </div>
        </AuthenticatedLayout>
    );
}
