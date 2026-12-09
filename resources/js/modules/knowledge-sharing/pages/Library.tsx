import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { inputCls, mutedCls, primaryBtn, secondaryBtn, useKnowledge, type Category, type ItemCard, type Paginated } from '@/modules/knowledge-sharing/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    knowledgeItems: Paginated<ItemCard>;
    knowledgeFilters: { search: string; category: string; shared_as: string; sort: string };
    knowledgeCategories: Category[];
    knowledgeCan: { share: boolean; review: boolean };
}

/**
 * Knowledge sharing > Shared knowledge: what employees and institutions
 * shared and the central institution approved, for the whole city to read.
 */
export default function Library({ knowledgeItems, knowledgeFilters: filters, knowledgeCategories, knowledgeCan }: Props): JSX.Element {
    const { kt, name, sharer } = useKnowledge();
    const [draft, setDraft] = useState(filters);
    const hasFilters = Object.values(filters).some((value) => value !== '');

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('knowledge-sharing.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={kt('library.title')} description={kt('library.description')} actions={knowledgeCan.share ? (
                <div className="flex flex-wrap gap-2">
                    <Link href={route('knowledge-sharing.mine.index')} className={secondaryBtn}>{kt('library.mine')}</Link>
                    <Link href={route('knowledge-sharing.mine.create')} className={cx(primaryBtn, 'gap-2')}>
                        <Plus className="h-4 w-4" aria-hidden />{kt('library.share')}
                    </Link>
                </div>
            ) : undefined} />
        }>
            <Head title={kt('library.title')} />
            <div className="space-y-4 pb-4">
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('knowledge-sharing.index'))} hasActiveFilters={hasFilters}>
                    <FilterField label={kt('library.search')} wide>
                        <input type="search" className={inputCls} placeholder={kt('library.searchPlaceholder')} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={kt('fields.category')}>
                        <select className={inputCls} value={draft.category} onChange={(e) => setDraft({ ...draft, category: e.target.value })}>
                            <option value="">{kt('common.all')}</option>
                            {knowledgeCategories.map((category) => <option key={category.id} value={category.id}>{name(category)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={kt('fields.sharedAs')}>
                        <select className={inputCls} value={draft.shared_as} onChange={(e) => setDraft({ ...draft, shared_as: e.target.value })}>
                            <option value="">{kt('common.all')}</option>
                            <option value="individual">{kt('sharedAs.individualShort')}</option>
                            <option value="institution">{kt('sharedAs.institutionShort')}</option>
                        </select>
                    </FilterField>
                    <FilterField label={kt('library.sort')}>
                        <select className={inputCls} value={draft.sort} onChange={(e) => setDraft({ ...draft, sort: e.target.value })}>
                            <option value="">{kt('library.newest')}</option>
                            <option value="helpful">{kt('library.mostHelpful')}</option>
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{kt('library.tableTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{kt('library.tableDescription')}</p>
                    </div>
                    {knowledgeItems.data.length === 0
                        ? <EmptyState title={kt(hasFilters ? 'library.emptyFiltered' : 'library.emptyTitle')} description={hasFilters ? undefined : kt('library.emptyDescription')} />
                        : (
                            <TableTools id="knowledge-sharing-library"><Table>
                                <THead>
                                    <Tr>
                                        <Th>{kt('fields.title')}</Th><Th>{kt('fields.category')}</Th><Th>{kt('fields.sharedBy')}</Th><Th>{kt('fields.sharedAs')}</Th>
                                        <Th>{kt('fields.publishedOn')}</Th><Th>{kt('fields.helpful')}</Th><Th className="text-end">{kt('common.actions')}</Th>
                                    </Tr>
                                </THead>
                                <TBody>
                                    {knowledgeItems.data.map((item) => (
                                        <Tr key={item.id}>
                                            <Td><Link href={route('knowledge-sharing.show', item.id)} className="font-medium text-primary hover:underline">{item.title}</Link></Td>
                                            <Td>{name(item.category)}</Td>
                                            <Td>{sharer(item)}</Td>
                                            <Td><span className={badgeClassName(item.shared_as === 'institution' ? 'info' : 'neutral')}>{kt(`sharedAs.${item.shared_as}Short`)}</span></Td>
                                            <Td className="whitespace-nowrap">{item.published_at ? <LocalizedDateDisplay value={item.published_at} /> : '—'}</Td>
                                            <Td>{item.helpful_count}</Td>
                                            <Td className="whitespace-nowrap text-end">
                                                <div className="flex justify-end">
                                                    <AppActionMenu items={[
                                                        { label: kt('common.open'), href: route('knowledge-sharing.show', item.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                    ]} />
                                                </div>
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        )}
                </TableCard>
                <ListPagination meta={knowledgeItems} />
            </div>
        </AuthenticatedLayout>
    );
}
