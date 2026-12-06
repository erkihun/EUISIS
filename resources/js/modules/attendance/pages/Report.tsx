import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { inputCls, mutedCls, secondaryBtn, useAttendance, type AttendanceEmployee, type Bilingual, type Paginated } from '@/modules/attendance/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface ReportRow {
    employee: AttendanceEmployee | null;
    working_days: number;
    present: number;
    late: number;
    incomplete: number;
    absent: number;
    on_leave: number;
    late_minutes: number;
    early_leave_minutes: number;
    worked_minutes: number;
}

interface Props {
    attendanceReport: Paginated<ReportRow>;
    attendanceFilters: { from: string; to: string; organization: string };
    attendanceOrganizations: Array<Bilingual & { id: string }>;
}

/** Each employee's totals over a period, with a CSV export of the same rows. */
export default function Report({ attendanceReport: report, attendanceFilters: filters, attendanceOrganizations: organizations }: Props): JSX.Element {
    const { at, name, person, minutes } = useAttendance();
    const [draft, setDraft] = useState(filters);
    const query = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('attendance.report'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={at('report.title')} description={at('report.description')} actions={
                report.total > 0 ? <a href={route('attendance.report.export', query)} className={secondaryBtn}>{at('report.export')}</a> : undefined
            } />
        }>
            <Head title={at('report.title')} />
            <div className="space-y-4 pb-4">
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('attendance.report'))} hasActiveFilters={filters.organization !== ''}>
                    <FilterField label={at('common.from')}>
                        <LocalizedDatePicker id="report-from" value={draft.from} onChange={(value) => setDraft({ ...draft, from: value })} />
                    </FilterField>
                    <FilterField label={at('common.to')}>
                        <LocalizedDatePicker id="report-to" value={draft.to} onChange={(value) => setDraft({ ...draft, to: value })} />
                    </FilterField>
                    {organizations.length > 0 && (
                        <FilterField label={at('common.institution')}>
                            <select className={inputCls} value={draft.organization} onChange={(e) => setDraft({ ...draft, organization: e.target.value })}>
                                <option value="">{at('common.all')}</option>
                                {organizations.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                            </select>
                        </FilterField>
                    )}
                </FilterPanel>
                <p className={cx(mutedCls, 'text-xs')}>{at('report.periodHelp')}</p>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{at('report.tableTitle')}</h2>
                    </div>
                    {report.data.length === 0 ? <EmptyState title={at('report.emptyTitle')} description={at('report.emptyDescription')} /> : (
                        <TableTools id="attendance-report"><Table>
                            <THead>
                                <Tr>
                                    <Th>{at('days.employeeNumber')}</Th><Th>{at('common.employee')}</Th><Th>{at('report.workingDays')}</Th><Th>{at('report.present')}</Th>
                                    <Th>{at('report.late')}</Th><Th>{at('report.incomplete')}</Th><Th>{at('report.absent')}</Th><Th>{at('report.onLeave')}</Th>
                                    <Th>{at('report.lateMinutes')}</Th><Th>{at('report.earlyMinutes')}</Th><Th>{at('report.worked')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {report.data.map((row, index) => (
                                    <Tr key={row.employee?.id ?? index}>
                                        <Td className="whitespace-nowrap font-mono text-xs">{row.employee?.employee_number ?? '—'}</Td>
                                        <Td>
                                            {row.employee
                                                ? <Link href={route('attendance.employees.show', { employee: row.employee.id, from: filters.from, to: filters.to })} className="font-medium text-primary hover:underline">{person(row.employee)}</Link>
                                                : '—'}
                                        </Td>
                                        <Td>{row.working_days}</Td>
                                        <Td>{row.present}</Td>
                                        <Td>{row.late}</Td>
                                        <Td>{row.incomplete}</Td>
                                        <Td>{row.absent}</Td>
                                        <Td>{row.on_leave}</Td>
                                        <Td className="whitespace-nowrap">{minutes(row.late_minutes)}</Td>
                                        <Td className="whitespace-nowrap">{minutes(row.early_leave_minutes)}</Td>
                                        <Td className="whitespace-nowrap">{minutes(row.worked_minutes)}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={report} />
            </div>
        </AuthenticatedLayout>
    );
}
