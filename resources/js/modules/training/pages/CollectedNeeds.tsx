import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { FilterField, FilterPanel, Table, TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { CATEGORIES, Figure, RoundStatusBadge, TitledTable, inputCls, linkCls, mutedCls, useTraining, type Institution, type TrainingRound } from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Figures {
    needs: number;
    male: number;
    female: number;
}

interface Column extends Figures {
    /** A topic id, or "written" for the column of subjects institutions wrote themselves. */
    key: string;
    title: string;
    category: string;
    subjects: number;
}

interface InstitutionRow extends Institution, Figures {
    cells: Record<string, Figures>;
}

interface Props {
    trainingRounds: { id: string; title: string; budget_year: number }[];
    trainingRound: TrainingRound | null;
    trainingFilters: { round: string; category: string };
    trainingColumns: Column[];
    trainingMatrix: InstitutionRow[];
    trainingTotals: { needs: number; people: number; female: number; male: number; topics: number; institutions: number };
}

const WRITTEN = 'written';

/**
 * Training > Training needs (ADR 0069 §3b): one table of what was sent in a round.
 * A row is an institution, a column is a training topic, a cell is the people that institution wants trained on it.
 */
export default function CollectedNeeds({ trainingRounds: rounds, trainingRound: round, trainingFilters: filters, trainingColumns: columns, trainingMatrix: institutions, trainingTotals: totals }: Props): JSX.Element {
    const { tt, date, name } = useTraining();
    const [draft, setDraft] = useState(filters);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('training.collected.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };
    const split = (figures: Figures) => tt('collected.split', { female: figures.female, male: figures.male });
    const people = (figures: Figures | undefined, href?: string): JSX.Element => {
        if (!figures || figures.needs === 0) return <span className="text-(--app-muted-foreground)">—</span>;
        const total = figures.male + figures.female;

        return (
            <>
                {href ? <Link href={href} className={linkCls}>{total}</Link> : <span className="font-semibold">{total}</span>}
                <span className="block text-xs font-normal text-(--app-muted-foreground)">{split(figures)}</span>
            </>
        );
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={tt('collected.title')} description={round ? tt('collected.description', { round: round.title, date: date(round.closes_on) }) : tt('collected.noRoundDescription')}
                actions={round ? <RoundStatusBadge round={round} /> : undefined} />
        }>
            <Head title={tt('collected.title')} />
            {round === null ? <EmptyState title={tt('collected.noRoundTitle')} description={tt('collected.noRoundDescription')} /> : (
                <div className="space-y-4 pb-4">
                    <FilterPanel onSubmit={apply} onReset={() => router.get(route('training.collected.index'))} hasActiveFilters={filters.category !== ''}>
                        <FilterField label={tt('collected.round')}>
                            <select className={inputCls} value={draft.round} onChange={(e) => setDraft({ ...draft, round: e.target.value })}>
                                {rounds.map((item) => <option key={item.id} value={item.id}>{item.title}</option>)}
                            </select>
                        </FilterField>
                        <FilterField label={tt('common.category')}>
                            <select className={inputCls} value={draft.category} onChange={(e) => setDraft({ ...draft, category: e.target.value })}>
                                <option value="">{tt('common.all')}</option>
                                {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                            </select>
                        </FilterField>
                    </FilterPanel>

                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Figure label={tt('collected.totalNeeds')} value={totals.needs} />
                        <Figure label={tt('collected.totalTopics')} value={totals.topics} />
                        <Figure label={tt('collected.totalInstitutions')} value={totals.institutions} />
                        <Figure label={tt('collected.totalPeople')} value={totals.people} note={split(totals)} />
                    </div>

                    <TitledTable title={tt('collected.tableTitle')} aside={<span className={mutedCls}>{tt('collected.cellHelp')}</span>}>
                        {columns.length === 0 ? <EmptyState title={tt('collected.emptyTitle')} description={tt('collected.emptyDescription')} /> : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <THead>
                                        <Tr>
                                            <Th scope="col" className="sticky start-0 z-10 min-w-56 bg-(--app-surface)">{tt('collected.institution')}</Th>
                                            {columns.map((column) => (
                                                <Th key={column.key} scope="col" className="min-w-36 text-end align-bottom whitespace-normal">
                                                    {column.key === WRITTEN ? tt('collected.writtenColumn') : column.title}
                                                    <span className="block text-xs font-normal text-(--app-muted-foreground)">
                                                        {column.key === WRITTEN ? tt('collected.writtenSubjects', { count: column.subjects }) : tt(`category.${column.category}`)}
                                                    </span>
                                                </Th>
                                            ))}
                                            <Th scope="col" className="min-w-28 text-end align-bottom">{tt('collected.total')}</Th>
                                        </Tr>
                                    </THead>
                                    <TBody>
                                        {institutions.length === 0 && (
                                            <Tr><Td colSpan={columns.length + 2} className="text-center text-(--app-muted-foreground)">{tt('collected.noInstitution')}</Td></Tr>
                                        )}
                                        {institutions.map((institution) => (
                                            <Tr key={institution.id}>
                                                <Th scope="row" className="sticky start-0 z-10 bg-(--app-surface) text-start font-medium whitespace-normal">
                                                    <Link href={route('training.rounds.show', { round: round.id, organization: institution.id })} className={linkCls}>{name(institution)}</Link>
                                                </Th>
                                                {columns.map((column) => (
                                                    <Td key={column.key} className="text-end tabular-nums">
                                                        {people(institution.cells[column.key], route('training.rounds.show', {
                                                            round: round.id, organization: institution.id, ...(column.key === WRITTEN ? {} : { search: column.title }),
                                                        }))}
                                                    </Td>
                                                ))}
                                                <Td className="text-end tabular-nums">{people(institution)}</Td>
                                            </Tr>
                                        ))}
                                        {institutions.length > 0 && (
                                            <Tr className="border-t-2 border-(--app-border)">
                                                <Th scope="row" className="sticky start-0 z-10 bg-(--app-surface) text-start">{tt('collected.total')}</Th>
                                                {columns.map((column) => <Td key={column.key} className="text-end tabular-nums">{people(column)}</Td>)}
                                                <Td className="text-end tabular-nums">{people(totals)}</Td>
                                            </Tr>
                                        )}
                                    </TBody>
                                </Table>
                            </div>
                        )}
                    </TitledTable>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
