import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Plus, ScrollText } from '@/Components/Icons';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { AppActionMenu, AppFilterBar, Button, FilterField, Input, ListPagination, Select, TBody, THead, Table, TableCard, Td, Th, Tr, badgeClassName, buttonClassName, cx, filterInputCls, type Tone, TableTools } from '@/Components/ui';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { KnowledgeClassification, KnowledgeDocumentPage, KnowledgeDocumentRow, KnowledgeStatus } from '@/types/intelligenceKnowledge';

type Filters = { status: string; classification: string; language: string; q: string };

type Props = {
    labels: SrLabels;
    filters: Filters;
    options: { statuses: KnowledgeStatus[]; classifications: KnowledgeClassification[]; languages: Array<'en' | 'am'> };
    counts: Record<KnowledgeStatus, number>;
    documents: KnowledgeDocumentPage;
};

const STATUS_TONE: Record<KnowledgeStatus, Tone> = { draft: 'warning', approved: 'success', retired: 'neutral' };
const STATUS_DOT: Record<KnowledgeStatus | 'all', string> = { all: 'bg-primary', draft: 'bg-amber-500', approved: 'bg-emerald-500', retired: 'bg-slate-400' };
const CLASS_TONE: Record<KnowledgeClassification, Tone> = { public: 'info', internal: 'neutral', confidential: 'warning', restricted: 'danger' };

/**
 * Knowledge documents for governance managers. The status cards are the
 * status filter (with their counts); search, classification and language sit
 * in the filter bar. Writing a document happens on its own page; approve,
 * retire and delete are confirmed here and audited server-side.
 */
export default function KnowledgeDocuments({ filters, options, counts, documents }: PageProps<Props>) {
    const { t, locale } = useLocale();
    const { sr } = useSituationLabels();
    const { confirm } = useConfirm();
    const title = t('intelligenceKnowledge.documents.title');
    const total = options.statuses.reduce((sum, status) => sum + counts[status], 0);
    const statusHref = (status: string) => route('intelligence.knowledge.documents.index', Object.fromEntries(Object.entries({ ...filters, status }).filter(([, v]) => v !== '')));
    const languageName = (language: 'en' | 'am') => (language === 'am' ? t('common.amharic') : t('common.english'));
    const addButton = (
        <Link href={route('intelligence.knowledge.documents.create')} className={buttonClassName({ variant: 'primary' })}>
            <Plus className="h-4 w-4" aria-hidden="true" />
            {t('intelligenceKnowledge.documents.add')}
        </Link>
    );

    const transition = async (doc: KnowledgeDocumentRow, status: 'approved' | 'retired') => {
        const { confirmed } = await confirm({
            title: status === 'approved' ? t('intelligenceKnowledge.documents.approve') : t('intelligenceKnowledge.documents.retire'),
            description: status === 'approved' ? t('intelligenceKnowledge.documents.approveConfirm') : t('intelligenceKnowledge.documents.retireConfirm'),
            confirmLabel: status === 'approved' ? t('intelligenceKnowledge.documents.approve') : t('intelligenceKnowledge.documents.retire'),
            cancelLabel: t('common.cancel'),
            variant: status === 'approved' ? 'success' : 'warning',
        });
        if (confirmed) {
            router.patch(route('intelligence.knowledge.documents.update', doc.id), { status }, { preserveScroll: true });
        }
    };
    const remove = async (doc: KnowledgeDocumentRow) => {
        const { confirmed } = await confirm({
            title: t('common.delete'),
            description: t('intelligenceKnowledge.documents.deleteConfirm'),
            confirmLabel: t('common.delete'),
            cancelLabel: t('common.cancel'),
            variant: 'danger',
        });
        if (confirmed) {
            router.delete(route('intelligence.knowledge.documents.destroy', doc.id), { preserveScroll: true });
        }
    };

    const statusCards: Array<{ key: KnowledgeStatus | 'all'; value: string; label: string; count: number }> = [
        { key: 'all', value: '', label: t('intelligenceKnowledge.documents.all'), count: total },
        ...options.statuses.map((status) => ({ key: status, value: status as string, label: sr(`intelligence.statuses.${status}`), count: counts[status] })),
    ];

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={t('intelligenceKnowledge.documents.description')} backHref={route('intelligence.knowledge.index')} actions={total > 0 ? addButton : undefined} />}>
            <Head title={`${title} · ${t('intelligence.title')}`} />

            {total === 0 ? (
                <EmptyState
                    icon={<ScrollText className="h-6 w-6" aria-hidden="true" />}
                    title={t('intelligenceKnowledge.documents.emptyTitle')}
                    description={t('intelligenceKnowledge.documents.emptyBody')}
                    action={addButton}
                />
            ) : (
                <div className="space-y-5">
                    <nav aria-label={t('intelligenceKnowledge.documents.status')}>
                        <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            {statusCards.map((card) => {
                                const active = filters.status === card.value;
                                return (
                                    <li key={card.key}>
                                        <Link
                                            href={statusHref(card.value)}
                                            preserveScroll
                                            aria-current={active ? 'page' : undefined}
                                            className={cx(
                                                'flex h-full flex-col gap-1 rounded-card border bg-(--app-surface) p-4 shadow-xs transition-colors hover:border-(--app-border-strong) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                                                active ? 'border-transparent ring-2 ring-primary' : 'border-(--app-border)',
                                            )}
                                        >
                                            <span className="flex items-center gap-2 text-sm font-medium text-(--app-foreground)">
                                                <span className={cx('h-2 w-2 shrink-0 rounded-full', STATUS_DOT[card.key])} aria-hidden="true" />
                                                {card.label}
                                            </span>
                                            <span className="text-2xl font-semibold tabular-nums text-(--app-foreground)">{card.count}</span>
                                            <span className="text-xs text-(--app-muted-foreground)">{t(`intelligenceKnowledge.documents.statusHint.${card.key}`)}</span>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>

                    <AppFilterBar routeName="intelligence.knowledge.documents.index" filters={{ q: filters.q, classification: filters.classification, language: filters.language }} label={t('intelligenceKnowledge.documents.filtersLabel')}>
                        {filters.status && <input type="hidden" name="status" value={filters.status} />}
                        <FilterField label={t('common.search')} htmlFor="kd-q" wide>
                            <Input id="kd-q" name="q" type="search" defaultValue={filters.q} maxLength={120} placeholder={t('intelligenceKnowledge.documents.searchPlaceholder')} />
                        </FilterField>
                        <FilterField label={t('intelligenceKnowledge.documents.classification')} htmlFor="kd-class">
                            <Select id="kd-class" name="classification" defaultValue={filters.classification} className={filterInputCls}>
                                <option value="">{t('intelligenceKnowledge.documents.all')}</option>
                                {options.classifications.map((c) => <option key={c} value={c}>{sr(`intelligence.classifications.${c}`)}</option>)}
                            </Select>
                        </FilterField>
                        <FilterField label={t('intelligenceKnowledge.documents.language')} htmlFor="kd-lang">
                            <Select id="kd-lang" name="language" defaultValue={filters.language} className={filterInputCls}>
                                <option value="">{t('intelligenceKnowledge.documents.all')}</option>
                                {options.languages.map((l) => <option key={l} value={l}>{languageName(l)}</option>)}
                            </Select>
                        </FilterField>
                    </AppFilterBar>

                    <TableCard title={t('intelligenceKnowledge.documents.list')} footer={<ListPagination meta={documents} />}>
                        {documents.data.length === 0 ? (
                            <p className="px-4 py-10 text-center text-sm text-(--app-muted-foreground)">{t('intelligenceKnowledge.documents.none')}</p>
                        ) : (
                            <TableTools id="intelligence-knowledge-documents"><Table>
                                <THead>
                                    <Tr>
                                        <Th>{t('intelligenceKnowledge.documents.titleColumn')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.status')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.access')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.scope')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.updatedAt')}</Th>
                                        <Th align="right">{t('common.actions')}</Th>
                                    </Tr>
                                </THead>
                                <TBody>
                                    {documents.data.map((doc) => (
                                        <Tr key={doc.id}>
                                            <Td>
                                                <Link href={route('intelligence.knowledge.documents.edit', doc.id)} className="block max-w-md font-medium text-(--app-foreground) hover:text-primary hover:underline">{doc.title}</Link>
                                                <span className="mt-0.5 block text-xs text-(--app-muted-foreground)">
                                                    {sr(`intelligence.source_types.${doc.source_type}`)} · {languageName(doc.language)} · {t('intelligenceKnowledge.documents.versionShort').replace('{version}', String(doc.version))} · {t('intelligenceKnowledge.documents.passagesCount').replace('{count}', String(doc.chunks))}
                                                </span>
                                                {doc.source_path && <span className="block max-w-md truncate font-mono text-xs text-(--app-muted-foreground)" title={doc.source_path}>{doc.source_path}</span>}
                                            </Td>
                                            <Td>
                                                <span className={badgeClassName(STATUS_TONE[doc.status])}>{sr(`intelligence.statuses.${doc.status}`)}</span>
                                                {doc.approved_by && doc.status === 'approved' && <span className="mt-1 block text-xs text-(--app-muted-foreground)">{t('intelligenceKnowledge.documents.approvedBy')}: {doc.approved_by}</span>}
                                            </Td>
                                            <Td>
                                                <span className={badgeClassName(CLASS_TONE[doc.classification])}>{sr(`intelligence.classifications.${doc.classification}`)}</span>
                                                {doc.required_permission && <span className="mt-1 block font-mono text-xs text-(--app-muted-foreground)" title={t('intelligenceKnowledge.documents.requiredPermission')}>{doc.required_permission}</span>}
                                            </Td>
                                            <Td muted>
                                                {doc.organization
                                                    ? <span className="block max-w-56">{(locale === 'am' && doc.organization.name_am) || doc.organization.name_en}</span>
                                                    : t('intelligenceKnowledge.documents.cityWide')}
                                            </Td>
                                            <Td muted>{doc.updated_at ? <LocalizedDateDisplay value={doc.updated_at} withTime /> : '—'}</Td>
                                            <Td align="right">
                                                <div className="flex items-center justify-end gap-1.5">
                                                    {doc.status !== 'approved'
                                                        ? <Button size="xs" variant="outline" onClick={() => transition(doc, 'approved')}>{doc.status === 'retired' ? t('intelligenceKnowledge.documents.reapprove') : t('intelligenceKnowledge.documents.approve')}</Button>
                                                        : <Button size="xs" variant="outline" onClick={() => transition(doc, 'retired')}>{t('intelligenceKnowledge.documents.retire')}</Button>}
                                                    <AppActionMenu
                                                        items={[
                                                            { label: t('common.edit'), href: route('intelligence.knowledge.documents.edit', doc.id) },
                                                            { label: t('common.delete'), variant: 'danger', onClick: () => remove(doc), separatorBefore: true },
                                                        ]}
                                                    />
                                                </div>
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        )}
                    </TableCard>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
