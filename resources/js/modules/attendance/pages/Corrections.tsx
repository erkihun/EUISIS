import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { AppTabNav, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, CorrectionStatusBadge, inputCls, mutedCls, primaryBtn, secondaryBtn, useAttendance, type AttendanceCorrection, type Paginated } from '@/modules/attendance/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    attendanceCorrections: Paginated<AttendanceCorrection>;
    attendanceFilters: { tab: 'pending' | 'decided'; search: string };
    attendancePendingCount: number;
}

type Decision = { correction: AttendanceCorrection; kind: 'approve' | 'reject' };

/** Correction requests routed to the viewer (direct manager) or, for HR, in the institutions in scope. */
export default function Corrections({ attendanceCorrections: corrections, attendanceFilters: filters, attendancePendingCount: pendingCount }: Props): JSX.Element {
    const { at, name, person, date, time, dateTime } = useAttendance();
    const [search, setSearch] = useState(filters.search);
    const [deciding, setDeciding] = useState<Decision | null>(null);
    const [busy, setBusy] = useState(false);
    const pending = filters.tab === 'pending';

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('attendance.corrections.index'), { tab: filters.tab, ...(search !== '' ? { search } : {}) }, { preserveState: true });
    };
    const decide = (reason?: string) => {
        if (!deciding) return;
        const { correction, kind } = deciding;
        router.post(route(kind === 'approve' ? 'attendance.corrections.approve' : 'attendance.corrections.reject', correction.id), kind === 'reject' ? { note: reason ?? '' } : {}, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => { setBusy(false); setDeciding(null); },
        });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={at('corrections.title')} description={at('corrections.description')} />}>
            <Head title={at('corrections.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <AppTabNav label={at('corrections.tableTitle')} current={filters.tab} items={[
                    { key: 'pending', label: at('corrections.pendingTab'), href: route('attendance.corrections.index'), count: pendingCount },
                    { key: 'decided', label: at('corrections.decided'), href: route('attendance.corrections.index'), data: { tab: 'decided' } },
                ]} />

                <FilterPanel onSubmit={apply} onReset={() => router.get(route('attendance.corrections.index'), { tab: filters.tab })} hasActiveFilters={filters.search !== ''}>
                    <FilterField label={at('common.search')} wide>
                        <input type="search" className={inputCls} value={search} onChange={(e) => setSearch(e.target.value)} />
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{at('corrections.tableTitle')}</h2>
                    </div>
                    {corrections.data.length === 0 ? <EmptyState title={pending ? at('corrections.emptyPending') : at('corrections.emptyDecided')} /> : (
                        <TableTools id="attendance-corrections"><Table>
                            <THead>
                                <Tr>
                                    <Th>{at('days.employeeNumber')}</Th><Th>{at('common.employee')}</Th><Th>{at('common.institution')}</Th><Th>{at('common.date')}</Th>
                                    <Th>{at('corrections.times')}</Th><Th>{at('form.reason')}</Th><Th>{at('corrections.requestedBy')}</Th><Th>{at('corrections.route')}</Th>
                                    <Th>{at('days.status')}</Th>
                                    {pending ? <Th className="text-end">{at('common.actions')}</Th> : <><Th>{at('corrections.decidedOn')}</Th><Th>{at('corrections.decisionNote')}</Th></>}
                                </Tr>
                            </THead>
                            <TBody>
                                {corrections.data.map((correction) => (
                                    <Tr key={correction.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs">{correction.employee?.employee_number ?? '—'}</Td>
                                        <Td>
                                            {correction.employee
                                                ? <Link href={route('attendance.employees.show', { employee: correction.employee.id, from: correction.work_date, to: correction.work_date })} className="font-medium text-primary hover:underline">{person(correction.employee)}</Link>
                                                : '—'}
                                        </Td>
                                        <Td>{name(correction.organization)}</Td>
                                        <Td className="whitespace-nowrap">{date(correction.work_date)}</Td>
                                        <Td className="whitespace-nowrap">{time(correction.check_in)} – {time(correction.check_out)}</Td>
                                        <Td className="max-w-xs whitespace-pre-line">{correction.reason}</Td>
                                        <Td>{correction.requested_by ?? '—'}</Td>
                                        <Td>{correction.route === 'supervisor' && correction.supervisor ? correction.supervisor : at(`correctionRoute.${correction.route}`)}</Td>
                                        <Td><CorrectionStatusBadge status={correction.status} /></Td>
                                        {pending ? (
                                            <Td className="whitespace-nowrap text-end">
                                                {correction.can_decide ? (
                                                    <div className="flex justify-end gap-2">
                                                        <button type="button" className={cx(primaryBtn, 'px-3 py-1.5')} onClick={() => setDeciding({ correction, kind: 'approve' })}>{at('corrections.approve')}</button>
                                                        <button type="button" className={cx(secondaryBtn, 'px-3 py-1.5')} onClick={() => setDeciding({ correction, kind: 'reject' })}>{at('corrections.reject')}</button>
                                                    </div>
                                                ) : <span className={cx(mutedCls, 'text-xs')}>{at('corrections.cannotDecide')}</span>}
                                            </Td>
                                        ) : (
                                            <>
                                                <Td className="whitespace-nowrap">{correction.decided_by ? `${correction.decided_by}, ${dateTime(correction.decided_at)}` : '—'}</Td>
                                                <Td className="max-w-xs whitespace-pre-line">{correction.decision_note ?? '—'}</Td>
                                            </>
                                        )}
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={corrections} />
            </div>

            <ConfirmationDialog open={deciding !== null} onClose={() => setDeciding(null)} loading={busy}
                variant={deciding?.kind === 'reject' ? 'danger' : 'success'}
                title={deciding?.kind === 'reject' ? at('corrections.rejectTitle') : at('corrections.approveTitle')}
                description={deciding?.kind === 'reject' ? at('corrections.rejectHelp') : at('corrections.approveDescription')}
                requireReason={deciding?.kind === 'reject'} reasonLabel={at('corrections.rejectNote')}
                confirmLabel={deciding?.kind === 'reject' ? at('corrections.reject') : at('corrections.approve')} cancelLabel={at('common.cancel')}
                onConfirm={decide} />
        </AuthenticatedLayout>
    );
}
