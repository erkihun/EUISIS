import EmptyState from '@/Components/EmptyState';
import { EyeIcon, PencilIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, CATEGORIES, TitledTable, inputCls, linkCls, primaryBtn, useTraining, type Paginated, type TrainingProgram } from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    trainingPrograms: Paginated<TrainingProgram>;
    trainingFilters: { year: number; category: string };
    trainingYears: number[];
}

/** Training > Training plan: the trainings the unit will give in a budget year. */
export default function Programs({ trainingPrograms: programs, trainingFilters: filters, trainingYears: years }: Props): JSX.Element {
    const { tt, quarter } = useTraining();
    const [draft, setDraft] = useState({ year: String(filters.year), category: filters.category });

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('training.programs.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={tt('programs.title')} description={tt('programs.description')} actions={
                <Link href={route('training.programs.create')} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{tt('programs.add')}</Link>
            } />
        }>
            <Head title={tt('programs.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('training.programs.index'))} hasActiveFilters={filters.category !== ''}>
                    <FilterField label={tt('common.budgetYear')}>
                        <select className={inputCls} value={draft.year} onChange={(e) => setDraft({ ...draft, year: e.target.value })}>
                            {years.map((year) => <option key={year} value={year}>{year}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={tt('common.category')}>
                        <select className={inputCls} value={draft.category} onChange={(e) => setDraft({ ...draft, category: e.target.value })}>
                            <option value="">{tt('common.all')}</option>
                            {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TitledTable title={tt('programs.tableTitle', { year: filters.year })}>
                    {programs.data.length === 0 ? <EmptyState title={tt('programs.emptyTitle')} description={tt('programs.emptyDescription')} /> : (
                        <TableTools id="training-programs"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('programs.training')}</Th><Th>{tt('common.category')}</Th><Th>{tt('programs.quarter')}</Th>
                                    <Th className="text-end">{tt('programs.planned')}</Th><Th className="text-end">{tt('programs.days')}</Th>
                                    <Th className="text-end">{tt('programs.needs')}</Th><Th className="text-end">{tt('programs.sessions')}</Th>
                                    <Th>{tt('common.status')}</Th><Th className="text-end">{tt('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {programs.data.map((program) => (
                                    <Tr key={program.id}>
                                        <Td><Link href={route('training.programs.show', program.id)} className={linkCls}>{program.title}</Link></Td>
                                        <Td>{tt(`category.${program.category}`)}</Td>
                                        <Td className="whitespace-nowrap">{quarter(program.planned_quarter)}</Td>
                                        <Td className="text-end tabular-nums">{program.planned_participants}</Td>
                                        <Td className="text-end tabular-nums">{program.duration_days ?? '—'}</Td>
                                        <Td className="text-end tabular-nums">{program.needs_count ?? 0}</Td>
                                        <Td className="text-end tabular-nums">{program.sessions_count ?? 0}</Td>
                                        <Td><span className={badgeClassName(program.status === 'planned' ? 'success' : 'neutral')}>{tt(`programStatus.${program.status}`)}</span></Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: tt('common.open'), href: route('training.programs.show', program.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                    { label: tt('common.edit'), href: route('training.programs.edit', program.id), icon: <PencilIcon className="h-4 w-4" />, show: program.status === 'planned' },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
                <ListPagination meta={programs} />
            </div>
        </AuthenticatedLayout>
    );
}
