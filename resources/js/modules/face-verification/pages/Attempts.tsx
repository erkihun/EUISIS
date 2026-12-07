import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ResultBadge, inputCls, useFace, type FaceAttempt, type Paginated } from '@/modules/face-verification/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    faceAttempts: Paginated<FaceAttempt>;
    faceFilters: { result: string; purpose: string; search: string; from: string; to: string };
}

/** The face check log (ADR 0063 §3) for the institutions in the viewer's scope. */
export default function Attempts({ faceAttempts: attempts, faceFilters: filters }: Props): JSX.Element {
    const { ft, name, person, dateTime, reason } = useFace();
    const [draft, setDraft] = useState(filters);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('face-verification.attempts.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };
    const active = Object.values(filters).some((value) => value !== '');

    return (
        <AuthenticatedLayout header={<PageHeader title={ft('attempts.title')} description={ft('attempts.description')} />}>
            <Head title={ft('attempts.title')} />
            <div className="space-y-4 pb-4">
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('face-verification.attempts.index'))} hasActiveFilters={active}>
                    <FilterField label={ft('common.search')} wide>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={ft('attempts.result')}>
                        <select className={inputCls} value={draft.result} onChange={(e) => setDraft({ ...draft, result: e.target.value })}>
                            <option value="">{ft('common.all')}</option>
                            {(['verified', 'rejected', 'error'] as const).map((value) => <option key={value} value={value}>{ft(`result.${value}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ft('attempts.purpose')}>
                        <select className={inputCls} value={draft.purpose} onChange={(e) => setDraft({ ...draft, purpose: e.target.value })}>
                            <option value="">{ft('common.all')}</option>
                            {(['attendance', 'self_test', 'enrollment'] as const).map((value) => <option key={value} value={value}>{ft(`purpose.${value}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ft('common.from')}>
                        <input type="date" className={inputCls} value={draft.from} onChange={(e) => setDraft({ ...draft, from: e.target.value })} />
                    </FilterField>
                    <FilterField label={ft('common.to')}>
                        <input type="date" className={inputCls} value={draft.to} onChange={(e) => setDraft({ ...draft, to: e.target.value })} />
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3"><h2 className="text-sm font-semibold text-(--app-foreground)">{ft('attempts.tableTitle')}</h2></div>
                    {attempts.data.length === 0 ? <EmptyState title={ft('attempts.emptyTitle')} description={ft('attempts.emptyDescription')} /> : (
                        <TableTools id="face-attempts"><Table>
                            <THead>
                                <Tr>
                                    <Th>{ft('attempts.when')}</Th><Th>{ft('common.employee')}</Th><Th>{ft('common.institution')}</Th><Th>{ft('attempts.purpose')}</Th>
                                    <Th>{ft('attempts.result')}</Th><Th>{ft('attempts.reason')}</Th><Th className="text-end">{ft('attempts.score')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {attempts.data.map((attempt) => (
                                    <Tr key={attempt.id}>
                                        <Td className="whitespace-nowrap">{dateTime(attempt.attempted_at)}</Td>
                                        <Td>{attempt.employee ? <Link href={route('face-verification.employees.show', attempt.employee.id)} className="text-primary hover:underline">{person(attempt.employee)}</Link> : '—'}</Td>
                                        <Td>{name(attempt.organization)}</Td>
                                        <Td>{ft(`purpose.${attempt.purpose}`)}</Td>
                                        <Td><ResultBadge result={attempt.result} /></Td>
                                        <Td>{attempt.reason ? reason(attempt.reason) : '—'}</Td>
                                        <Td className="text-end tabular-nums">{attempt.score ?? '—'}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={attempts} />
            </div>
        </AuthenticatedLayout>
    );
}
