import EmptyState from '@/Components/EmptyState';
import { EyeIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Notice, inputCls, mutedCls, useFace, type Bilingual, type FaceConsent, type FaceEmployee, type FaceEnrollment, type Paginated } from '@/modules/face-verification/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Row extends FaceEmployee {
    organization: Bilingual | null;
    consent: FaceConsent | null;
    enrollment: FaceEnrollment | null;
}

interface Props {
    faceEmployees: Paginated<Row>;
    faceFilters: { state: string; search: string };
    faceAvailable: boolean;
    faceTotals: { enrolled: number };
}

/** Which employees of the viewer's institutions have consented and enrolled (ADR 0063). */
export default function Enrollments({ faceEmployees: employees, faceFilters: filters, faceAvailable, faceTotals }: Props): JSX.Element {
    const { ft, name, person, date } = useFace();
    const [draft, setDraft] = useState(filters);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('face-verification.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={ft('enrollments.title')} description={ft('enrollments.description')} />}>
            <Head title={ft('enrollments.title')} />
            <div className="space-y-4 pb-4">
                {!faceAvailable && <Notice tone="warning">{ft('common.offNotice')}</Notice>}
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('face-verification.index'))} hasActiveFilters={filters.state !== '' || filters.search !== ''}>
                    <FilterField label={ft('common.search')} wide>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={ft('enrollments.state')}>
                        <select className={inputCls} value={draft.state} onChange={(e) => setDraft({ ...draft, state: e.target.value })}>
                            <option value="">{ft('common.all')}</option>
                            {(['enrolled', 'consented', 'none'] as const).map((state) => <option key={state} value={state}>{ft(`enrollments.states.${state}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{ft('enrollments.tableTitle')}</h2>
                        <p className={mutedCls}>{ft('enrollments.totalEnrolled', { count: faceTotals.enrolled })}</p>
                    </div>
                    {employees.data.length === 0 ? <EmptyState title={ft('enrollments.emptyTitle')} description={ft('enrollments.emptyDescription')} /> : (
                        <TableTools id="face-enrollments"><Table>
                            <THead>
                                <Tr>
                                    <Th>{ft('enrollments.number')}</Th><Th>{ft('enrollments.name')}</Th><Th>{ft('common.institution')}</Th>
                                    <Th>{ft('enrollments.status')}</Th><Th>{ft('enrollments.enrolledOn')}</Th><Th className="text-end">{ft('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {employees.data.map((row) => (
                                    <Tr key={row.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs">{row.employee_number ?? '—'}</Td>
                                        <Td><Link href={route('face-verification.employees.show', row.id)} className="font-medium text-primary hover:underline">{person(row)}</Link></Td>
                                        <Td>{name(row.organization)}</Td>
                                        <Td>{ft(`enrollments.states.${row.enrollment ? 'enrolled' : row.consent ? 'consented' : 'none'}`)}</Td>
                                        <Td className="whitespace-nowrap">{row.enrollment ? date(row.enrollment.enrolled_at) : '—'}</Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[{ label: ft('common.open'), href: route('face-verification.employees.show', row.id), icon: <EyeIcon className="h-4 w-4" /> }]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={employees} />
            </div>
        </AuthenticatedLayout>
    );
}
