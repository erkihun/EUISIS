import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { Table, TableTools, TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Field, Figure, TitledTable, inputCls, useTraining, type Institution } from '@/modules/training/lib';
import { Head, router } from '@inertiajs/react';
import type { JSX } from 'react';

interface Figures { completed: number; incomplete: number; absent: number; female: number; male: number }

interface Props {
    trainingFilters: { year: number };
    trainingYears: number[];
    trainingTotals: Figures & { programs: number | null; sessions_held: number | null };
    trainingByInstitution: (Figures & { organization: Institution | null })[];
    trainingByCategory: { category: string; completed: number; sessions: number }[];
}

/** Training > Report: who was trained in a budget year, by institution and by field. */
export default function Report({ trainingFilters: filters, trainingYears: years, trainingTotals: totals, trainingByInstitution: institutions, trainingByCategory: categories }: Props): JSX.Element {
    const { tt, name } = useTraining();

    return (
        <AuthenticatedLayout header={<PageHeader title={tt('report.title')} description={tt('report.description')} />}>
            <Head title={tt('report.title')} />
            <div className="space-y-4 pb-4">
                <Field label={tt('common.budgetYear')} htmlFor="training-report-year" className="max-w-xs">
                    <select id="training-report-year" className={inputCls} value={filters.year} onChange={(e) => router.get(route('training.report'), { year: e.target.value }, { preserveScroll: true })}>
                        {years.map((year) => <option key={year} value={year}>{year}</option>)}
                    </select>
                </Field>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Figure label={tt('report.completed')} value={totals.completed} note={tt('report.genderNote', { female: totals.female, male: totals.male })} />
                    <Figure label={tt('report.incomplete')} value={totals.incomplete} />
                    <Figure label={tt('report.absent')} value={totals.absent} />
                    {totals.sessions_held !== null && <Figure label={tt('report.sessionsHeld')} value={totals.sessions_held} note={totals.programs !== null ? tt('report.programsNote', { count: totals.programs }) : undefined} />}
                </div>

                <TitledTable title={tt('report.byInstitution')}>
                    {institutions.length === 0 ? <EmptyState title={tt('report.emptyTitle')} description={tt('report.emptyDescription')} /> : (
                        <TableTools id="training-report-institutions"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('common.institution')}</Th><Th className="text-end">{tt('report.completed')}</Th><Th className="text-end">{tt('report.women')}</Th><Th className="text-end">{tt('report.men')}</Th>
                                    <Th className="text-end">{tt('report.incomplete')}</Th><Th className="text-end">{tt('report.absent')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {institutions.map((row, index) => (
                                    <Tr key={row.organization?.id ?? index}>
                                        <Td>{name(row.organization)}</Td>
                                        <Td className="text-end tabular-nums">{row.completed}</Td>
                                        <Td className="text-end tabular-nums">{row.female}</Td>
                                        <Td className="text-end tabular-nums">{row.male}</Td>
                                        <Td className="text-end tabular-nums">{row.incomplete}</Td>
                                        <Td className="text-end tabular-nums">{row.absent}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>

                {categories.length > 0 && (
                    <TitledTable title={tt('report.byCategory')}>
                        <TableTools id="training-report-categories"><Table>
                            <THead><Tr><Th>{tt('common.category')}</Th><Th className="text-end">{tt('report.completed')}</Th><Th className="text-end">{tt('report.sessions')}</Th></Tr></THead>
                            <TBody>
                                {categories.map((row) => (
                                    <Tr key={row.category}>
                                        <Td>{tt(`category.${row.category}`)}</Td>
                                        <Td className="text-end tabular-nums">{row.completed}</Td>
                                        <Td className="text-end tabular-nums">{row.sessions}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    </TitledTable>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
