import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { DAY_STATUSES, DayStatusBadge, Notice, inputCls, mutedCls, useAttendance, type AttendanceDay, type AttendanceEmployee, type Bilingual, type DayStatus, type Paginated } from '@/modules/attendance/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

type RegisterRow = AttendanceDay & { employee: AttendanceEmployee | null; organization: Bilingual | null; unit: Bilingual | null };

interface Props {
    attendanceRegister: Paginated<RegisterRow>;
    attendanceCounts: Partial<Record<DayStatus, number>>;
    attendanceFilters: { date: string; status: string; organization: string; search: string };
    attendanceOrganizations: Array<Bilingual & { id: string }>;
    attendanceToday: string;
}

const COUNTED: DayStatus[] = ['absent', 'incomplete', 'late', 'present', 'on_leave', 'in_progress'];

/** The daily register: one day, every tracked employee in the viewer's scope. */
export default function Days({ attendanceRegister: register, attendanceCounts: counts, attendanceFilters: filters, attendanceOrganizations: organizations, attendanceToday: today }: Props): JSX.Element {
    const { at, name, person, time, minutes } = useAttendance();
    const [draft, setDraft] = useState(filters);

    const query = (values: typeof filters) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));
    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('attendance.index'), query(draft), { preserveState: true });
    };
    const showStatus = (status: DayStatus) => router.get(route('attendance.index'), query({ ...filters, status: filters.status === status ? '' : status }));
    const hasFilters = filters.status !== '' || filters.organization !== '' || filters.search !== '' || filters.date !== today;

    return (
        <AuthenticatedLayout header={<PageHeader title={at('days.title')} description={at('days.description')} />}>
            <Head title={at('days.title')} />
            <div className="space-y-4 pb-4">
                {organizations.length === 0 && register.total === 0 && <Notice>{at('days.noOrganizations')}</Notice>}

                <div className="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    {COUNTED.map((status) => (
                        <button key={status} type="button" onClick={() => showStatus(status)} aria-pressed={filters.status === status}
                            className={cx('rounded-panel border bg-(--app-surface) p-4 text-start transition hover:border-primary',
                                filters.status === status ? 'border-primary ring-2 ring-primary/30' : 'border-(--app-border)')}>
                            <div className={cx(mutedCls, 'text-xs')}>{at(`status.${status}`)}</div>
                            <div className={cx('mt-1 text-2xl font-semibold', (counts[status] ?? 0) > 0 && ['absent', 'incomplete', 'late'].includes(status) ? 'text-amber-700 dark:text-amber-300' : 'text-(--app-foreground)')}>
                                {counts[status] ?? 0}
                            </div>
                        </button>
                    ))}
                </div>

                <FilterPanel onSubmit={apply} onReset={() => router.get(route('attendance.index'))} hasActiveFilters={hasFilters}>
                    <FilterField label={at('days.date')}>
                        <LocalizedDatePicker id="attendance-day" value={draft.date} max={today} onChange={(value) => setDraft({ ...draft, date: value })} />
                    </FilterField>
                    <FilterField label={at('common.search')} wide>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={at('days.status')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="">{at('common.all')}</option>
                            {DAY_STATUSES.map((status) => <option key={status} value={status}>{at(`status.${status}`)}</option>)}
                        </select>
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

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{at('days.tableTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{at('days.tableDescription')}</p>
                    </div>
                    {register.data.length === 0 ? <EmptyState title={at('days.emptyTitle')} description={at('days.emptyDescription')} /> : (
                        <TableTools id="attendance-register"><Table>
                            <THead>
                                <Tr>
                                    <Th>{at('days.employeeNumber')}</Th><Th>{at('common.employee')}</Th><Th>{at('common.institution')}</Th><Th>{at('days.unit')}</Th><Th>{at('days.status')}</Th>
                                    <Th>{at('days.firstIn')}</Th><Th>{at('days.lastOut')}</Th><Th>{at('days.lateBy')}</Th><Th>{at('days.worked')}</Th>
                                    <Th className="text-end">{at('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {register.data.map((row) => (
                                    <Tr key={row.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs">{row.employee?.employee_number ?? '—'}</Td>
                                        <Td>
                                            <Link href={route('attendance.employees.show', { employee: row.employee_id, from: filters.date, to: filters.date })} className="font-medium text-primary hover:underline">{person(row.employee)}</Link>
                                        </Td>
                                        <Td>{name(row.organization)}</Td>
                                        <Td>{row.unit ? name(row.unit) : '—'}</Td>
                                        <Td>
                                            <div className="flex flex-wrap gap-1">
                                                <DayStatusBadge status={row.status} />
                                                {row.corrected && <span className={badgeClassName('info')}>{at('days.corrected')}</span>}
                                            </div>
                                        </Td>
                                        <Td className="whitespace-nowrap">{time(row.first_in)}</Td>
                                        <Td className="whitespace-nowrap">{time(row.last_out)}</Td>
                                        <Td className="whitespace-nowrap">{row.late_minutes > 0 ? minutes(row.late_minutes) : '—'}</Td>
                                        <Td className="whitespace-nowrap">{minutes(row.worked_minutes)}</Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: at('days.openEmployee'), href: route('attendance.employees.show', row.employee_id), icon: <EyeIcon className="h-4 w-4" /> },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={register} />
            </div>
        </AuthenticatedLayout>
    );
}
