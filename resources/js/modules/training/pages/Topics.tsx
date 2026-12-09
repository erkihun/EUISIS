import EmptyState from '@/Components/EmptyState';
import { PencilIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, CATEGORIES, TitledTable, inputCls, linkCls, primaryBtn, useTraining, type Paginated, type TrainingTopic } from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    trainingTopics: Paginated<TrainingTopic>;
    trainingFilters: { search: string; category: string };
}

/** Training > Training topics: the subjects institutions choose from on the needs collection form. */
export default function Topics({ trainingTopics: topics, trainingFilters: filters }: Props): JSX.Element {
    const { tt } = useTraining();
    const [draft, setDraft] = useState(filters);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('training.topics.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={tt('topics.title')} description={tt('topics.description')} actions={
                <Link href={route('training.topics.create')} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{tt('topics.add')}</Link>
            } />
        }>
            <Head title={tt('topics.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('training.topics.index'))} hasActiveFilters={filters.search !== '' || filters.category !== ''}>
                    <FilterField label={tt('common.search')}>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={tt('common.category')}>
                        <select className={inputCls} value={draft.category} onChange={(e) => setDraft({ ...draft, category: e.target.value })}>
                            <option value="">{tt('common.all')}</option>
                            {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TitledTable title={tt('topics.tableTitle')}>
                    {topics.data.length === 0 ? <EmptyState title={tt('topics.emptyTitle')} description={tt('topics.emptyDescription')} /> : (
                        <TableTools id="training-topics"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('topics.topic')}</Th><Th>{tt('common.category')}</Th>
                                    <Th className="text-end">{tt('topics.needs')}</Th>
                                    <Th>{tt('common.status')}</Th><Th className="text-end">{tt('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {topics.data.map((topic) => (
                                    <Tr key={topic.id}>
                                        <Td><Link href={route('training.topics.edit', topic.id)} className={linkCls}>{topic.title}</Link></Td>
                                        <Td>{tt(`category.${topic.category}`)}</Td>
                                        <Td className="text-end tabular-nums">{topic.needs_count ?? 0}</Td>
                                        <Td><span className={badgeClassName(topic.is_active ? 'success' : 'neutral')}>{tt(topic.is_active ? 'topics.offered' : 'topics.notOffered')}</span></Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: tt('common.edit'), href: route('training.topics.edit', topic.id), icon: <PencilIcon className="h-4 w-4" /> },
                                                    { label: tt(topic.is_active ? 'topics.stop' : 'topics.offer'), onClick: () => router.post(route('training.topics.toggle', topic.id), {}, { preserveScroll: true }) },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
                <ListPagination meta={topics} />
            </div>
        </AuthenticatedLayout>
    );
}
