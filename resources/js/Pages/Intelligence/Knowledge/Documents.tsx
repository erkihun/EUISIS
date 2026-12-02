import { Link, router } from '@inertiajs/react';
import EmptyState from '@/Components/EmptyState';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Plus, ScrollText } from '@/Components/Icons';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { EmptyNote, StatTiles, type TileTone } from '@/Components/intelligence/Section';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { AppActionMenu, AppFilterBar, Button, FilterField, Input, ListPagination, Select, TBody, THead, Table, TableCard, Td, Th, Tr, badgeClassName, buttonClassName, filterInputCls, type Tone, TableTools } from '@/Components/ui';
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
const STATUS_TILE: Record<KnowledgeStatus | 'all', TileTone> = { all: 'primary', draft: 'warning', approved: 'success', retired: 'neutral' };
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
        <IntelligenceLayout current="knowledge" title={title} description={t('intelligenceKnowledge.documents.description')} backHref={route('intelligence.knowledge.index')} actions={total > 0 ? addButton : undefined}>
            {total === 0 ? (
                <EmptyState
                    icon={<ScrollText className="h-6 w-6" aria-hidden="true" />}
                    title={t('intelligenceKnowledge.documents.emptyTitle')}
                    description={t('intelligenceKnowledge.documents.emptyBody')}
                    action={addButton}
                />
            ) : (
                <>
                    <StatTiles
                        label={t('intelligenceKnowledge.documents.status')}
                        items={statusCards.map((card) => ({
                            key: card.key,
                            label: card.label,
                            value: card.count,
                            tone: STATUS_TILE[card.key],
                            hint: t(`intelligenceKnowledge.documents.statusHint.${card.key}`),
                            href: statusHref(card.value),
                            active: filters.status === card.value,
                        }))}
                    />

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
                            <EmptyNote>{t('intelligenceKnowledge.documents.none')}</EmptyNote>
                        ) : (
                            <TableTools id="intelligence-knowledge-documents"><Table>
                                <THead>
                                    <Tr>
                                        <Th>{t('intelligenceKnowledge.documents.titleColumn')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.source')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.language')}</Th>
                                        <Th align="right">{t('intelligenceKnowledge.documents.version')}</Th>
                                        <Th align="right">{t('intelligenceKnowledge.documents.passages')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.status')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.classification')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.requiredPermission')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.scope')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.approvedBy')}</Th>
                                        <Th>{t('intelligenceKnowledge.documents.updatedAt')}</Th>
                                        <Th align="right">{t('common.actions')}</Th>
                                    </Tr>
                                </THead>
                                <TBody>
                                    {documents.data.map((doc) => (
                                        <Tr key={doc.id}>
                                            <Td><Link href={route('intelligence.knowledge.documents.edit', doc.id)} className="block max-w-md font-medium text-(--app-foreground) hover:text-primary hover:underline">{doc.title}</Link></Td>
                                            <Td muted>{sr(`intelligence.source_types.${doc.source_type}`)}</Td>
                                            <Td muted>{languageName(doc.language)}</Td>
                                            <Td numeric>{doc.version}</Td>
                                            <Td numeric>{doc.chunks}</Td>
                                            <Td><span className={badgeClassName(STATUS_TONE[doc.status])}>{sr(`intelligence.statuses.${doc.status}`)}</span></Td>
                                            <Td><span className={badgeClassName(CLASS_TONE[doc.classification])}>{sr(`intelligence.classifications.${doc.classification}`)}</span></Td>
                                            <Td>{doc.required_permission ? <span className="font-mono text-xs">{doc.required_permission}</span> : '—'}</Td>
                                            <Td muted>
                                                {doc.organization
                                                    ? <span className="block max-w-56">{(locale === 'am' && doc.organization.name_am) || doc.organization.name_en}</span>
                                                    : t('intelligenceKnowledge.documents.cityWide')}
                                            </Td>
                                            <Td muted>{doc.status === 'approved' && doc.approved_by ? doc.approved_by : '—'}</Td>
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
                </>
            )}
        </IntelligenceLayout>
    );
}
