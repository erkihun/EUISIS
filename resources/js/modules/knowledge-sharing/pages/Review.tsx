import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon, PencilIcon, RefreshIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, Notice, Popup, StatusBadge, inputCls, primaryBtn, secondaryBtn, textareaCls, useKnowledge,
    type Bilingual, type ItemCard, type Paginated, type Revision, type SharedAs,
} from '@/modules/knowledge-sharing/lib';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

type Tab = 'waiting' | 'decided' | 'reports' | 'removed';

type QueuedRow = Revision & {
    item_id: string | null;
    reference_number: string | null;
    shared_as: SharedAs | null;
    author: string | null;
    organization: Bilingual | null;
    is_update: boolean;
};

interface ReportRow {
    id: string;
    reason: string;
    reporter: string | null;
    created_at: string | null;
    item: { id: string; reference_number: string; title: string | null; author: string | null; organization: Bilingual | null; is_visible: boolean } | null;
}

interface Props {
    knowledgeTab: Tab;
    knowledgeTabs: Tab[];
    knowledgeRows: Paginated<QueuedRow | ReportRow | ItemCard>;
    knowledgeCounts: { waiting: number; overdue: number; reports: number; removed: number };
    knowledgeCan: { review: boolean; manage: boolean };
}

/**
 * Knowledge sharing > Review: what waits for the central institution, what
 * it decided, what readers reported and what was taken down.
 */
export default function Review({ knowledgeTab: tab, knowledgeTabs, knowledgeRows, knowledgeCounts: counts }: Props): JSX.Element {
    const { kt, name, sharer } = useKnowledge();
    const [answering, setAnswering] = useState<ReportRow | null>(null);
    const [restoring, setRestoring] = useState<ItemCard | null>(null);
    const answerForm = useForm<{ resolution: 'kept' | 'removed'; note: string }>({ resolution: 'kept', note: '' });
    const closeAnswer = () => { setAnswering(null); answerForm.reset(); answerForm.clearErrors(); };
    const sendAnswer = (event: FormEvent) => {
        event.preventDefault();
        if (answering) answerForm.post(route('knowledge-sharing.reports.resolve', answering.id), { preserveScroll: true, onSuccess: closeAnswer });
    };
    const who = (row: QueuedRow): string => (row.shared_as === null ? '—' : sharer({ shared_as: row.shared_as, author: row.author, organization: row.organization }));
    const tabCount: Record<Tab, number | null> = { waiting: counts.waiting, decided: null, reports: counts.reports, removed: counts.removed };

    return (
        <AuthenticatedLayout header={<PageHeader title={kt('review.title')} description={kt('review.description')} />}>
            <Head title={kt('review.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors except={['resolution', 'note']} />
                {counts.overdue > 0 && <Notice tone="warning">{kt('review.overdueNotice', { count: counts.overdue })}</Notice>}

                <div className="flex flex-wrap gap-2" role="tablist">
                    {knowledgeTabs.map((each) => (
                        <Link key={each} href={route('knowledge-sharing.review.index', each === knowledgeTabs[0] ? {} : { tab: each })} role="tab" aria-selected={each === tab}
                            className={cx('inline-flex items-center gap-2 rounded-control border px-3 py-1.5 text-sm font-medium transition',
                                each === tab ? 'border-primary bg-primary/10 text-primary' : 'border-(--app-border) text-(--app-foreground) hover:border-primary')}>
                            {kt(`review.tabs.${each}`)}
                            {tabCount[each] !== null && <span className={badgeClassName(each === 'waiting' && counts.overdue > 0 ? 'warning' : 'neutral')}>{tabCount[each]}</span>}
                        </Link>
                    ))}
                </div>

                <TableCard>
                    {knowledgeRows.data.length === 0 ? <EmptyState title={kt(`review.empty.${tab}`)} /> : (
                        <TableTools id={`knowledge-sharing-review-${tab}`}><Table>
                            {tab === 'waiting' && (
                                <>
                                    <THead>
                                        <Tr>
                                            <Th>{kt('fields.reference')}</Th><Th>{kt('fields.title')}</Th><Th>{kt('fields.category')}</Th><Th>{kt('fields.sharedBy')}</Th>
                                            <Th>{kt('review.kind')}</Th><Th>{kt('review.sentOn')}</Th><Th>{kt('review.dueOn')}</Th><Th className="text-end">{kt('common.actions')}</Th>
                                        </Tr>
                                    </THead>
                                    <TBody>
                                        {(knowledgeRows.data as QueuedRow[]).map((row) => (
                                            <Tr key={row.id}>
                                                <Td className="whitespace-nowrap font-mono text-xs">{row.reference_number}</Td>
                                                <Td><Link href={route('knowledge-sharing.review.show', row.id)} className="font-medium text-primary hover:underline">{row.title}</Link></Td>
                                                <Td>{name(row.category)}</Td>
                                                <Td>{who(row)}</Td>
                                                <Td>{kt(row.is_update ? 'review.kindUpdate' : 'review.kindNew')}</Td>
                                                <Td className="whitespace-nowrap">{row.submitted_at ? <LocalizedDateDisplay value={row.submitted_at} /> : '—'}</Td>
                                                <Td className="whitespace-nowrap">
                                                    {row.overdue
                                                        ? <span className={badgeClassName('danger')}>{kt('review.overdue')}</span>
                                                        : row.due_at ? <LocalizedDateDisplay value={row.due_at} /> : '—'}
                                                </Td>
                                                <Td className="whitespace-nowrap text-end">
                                                    <div className="flex justify-end">
                                                        <AppActionMenu items={[{ label: kt('common.open'), href: route('knowledge-sharing.review.show', row.id), icon: <EyeIcon className="h-4 w-4" /> }]} />
                                                    </div>
                                                </Td>
                                            </Tr>
                                        ))}
                                    </TBody>
                                </>
                            )}

                            {tab === 'decided' && (
                                <>
                                    <THead>
                                        <Tr>
                                            <Th>{kt('fields.reference')}</Th><Th>{kt('fields.title')}</Th><Th>{kt('fields.sharedBy')}</Th><Th>{kt('review.decision')}</Th>
                                            <Th>{kt('review.decidedOn')}</Th><Th>{kt('review.reviewer')}</Th><Th>{kt('common.reason')}</Th><Th className="text-end">{kt('common.actions')}</Th>
                                        </Tr>
                                    </THead>
                                    <TBody>
                                        {(knowledgeRows.data as QueuedRow[]).map((row) => (
                                            <Tr key={row.id}>
                                                <Td className="whitespace-nowrap font-mono text-xs">{row.reference_number}</Td>
                                                <Td><Link href={route('knowledge-sharing.review.show', row.id)} className="font-medium text-primary hover:underline">{row.title}</Link></Td>
                                                <Td>{who(row)}</Td>
                                                <Td><StatusBadge status={row.status} /></Td>
                                                <Td className="whitespace-nowrap">{row.reviewed_at ? <LocalizedDateDisplay value={row.reviewed_at} /> : '—'}</Td>
                                                <Td>{row.reviewer ?? '—'}</Td>
                                                <Td>{row.review_comment ?? '—'}</Td>
                                                <Td className="whitespace-nowrap text-end">
                                                    <div className="flex justify-end">
                                                        <AppActionMenu items={[{ label: kt('common.open'), href: route('knowledge-sharing.review.show', row.id), icon: <EyeIcon className="h-4 w-4" /> }]} />
                                                    </div>
                                                </Td>
                                            </Tr>
                                        ))}
                                    </TBody>
                                </>
                            )}

                            {tab === 'reports' && (
                                <>
                                    <THead>
                                        <Tr>
                                            <Th>{kt('fields.reference')}</Th><Th>{kt('fields.title')}</Th><Th>{kt('review.problem')}</Th><Th>{kt('review.reportedBy')}</Th>
                                            <Th>{kt('review.reportedOn')}</Th><Th className="text-end">{kt('common.actions')}</Th>
                                        </Tr>
                                    </THead>
                                    <TBody>
                                        {(knowledgeRows.data as ReportRow[]).map((row) => (
                                            <Tr key={row.id}>
                                                <Td className="whitespace-nowrap font-mono text-xs">{row.item?.reference_number ?? '—'}</Td>
                                                <Td>{row.item ? <Link href={route('knowledge-sharing.show', row.item.id)} className="font-medium text-primary hover:underline">{row.item.title}</Link> : '—'}</Td>
                                                <Td>{row.reason}</Td>
                                                <Td>{row.reporter ?? '—'}</Td>
                                                <Td className="whitespace-nowrap">{row.created_at ? <LocalizedDateDisplay value={row.created_at} /> : '—'}</Td>
                                                <Td className="whitespace-nowrap text-end">
                                                    <div className="flex justify-end">
                                                        <AppActionMenu items={[
                                                            { label: kt('common.open'), href: row.item ? route('knowledge-sharing.show', row.item.id) : undefined, show: row.item !== null, icon: <EyeIcon className="h-4 w-4" /> },
                                                            { label: kt('review.answer'), onClick: () => setAnswering(row), icon: <PencilIcon className="h-4 w-4" /> },
                                                        ]} />
                                                    </div>
                                                </Td>
                                            </Tr>
                                        ))}
                                    </TBody>
                                </>
                            )}

                            {tab === 'removed' && (
                                <>
                                    <THead>
                                        <Tr>
                                            <Th>{kt('fields.reference')}</Th><Th>{kt('fields.title')}</Th><Th>{kt('fields.sharedBy')}</Th><Th>{kt('review.removedOn')}</Th>
                                            <Th>{kt('common.reason')}</Th><Th className="text-end">{kt('common.actions')}</Th>
                                        </Tr>
                                    </THead>
                                    <TBody>
                                        {(knowledgeRows.data as ItemCard[]).map((row) => (
                                            <Tr key={row.id}>
                                                <Td className="whitespace-nowrap font-mono text-xs">{row.reference_number}</Td>
                                                <Td><Link href={route('knowledge-sharing.show', row.id)} className="font-medium text-primary hover:underline">{row.title ?? '—'}</Link></Td>
                                                <Td>{sharer(row)}</Td>
                                                <Td className="whitespace-nowrap">{row.removed_at ? <LocalizedDateDisplay value={row.removed_at} /> : '—'}</Td>
                                                <Td>{row.removal_reason ?? '—'}</Td>
                                                <Td className="whitespace-nowrap text-end">
                                                    <div className="flex justify-end">
                                                        <AppActionMenu items={[
                                                            { label: kt('common.open'), href: route('knowledge-sharing.show', row.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                            { label: kt('review.putBack'), onClick: () => setRestoring(row), icon: <RefreshIcon className="h-4 w-4" /> },
                                                        ]} />
                                                    </div>
                                                </Td>
                                            </Tr>
                                        ))}
                                    </TBody>
                                </>
                            )}
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={knowledgeRows} />
            </div>

            <Popup show={answering !== null} onClose={closeAnswer} title={kt('review.answerTitle')} subtitle={answering?.item?.title}>
                <form onSubmit={sendAnswer} className="space-y-4">
                    {answering && <Notice>{answering.reason}</Notice>}
                    <Field label={kt('review.resolution')} htmlFor="ks-resolution" error={answerForm.errors.resolution} required>
                        <select id="ks-resolution" className={inputCls} value={answerForm.data.resolution} onChange={(e) => answerForm.setData('resolution', e.target.value as 'kept' | 'removed')}>
                            <option value="kept">{kt('review.keepItem')}</option>
                            <option value="removed">{kt('review.removeItem')}</option>
                        </select>
                    </Field>
                    <Field label={kt('review.answerNote')} htmlFor="ks-answer-note" error={answerForm.errors.note} required>
                        <textarea id="ks-answer-note" rows={4} maxLength={1000} className={textareaCls} value={answerForm.data.note} onChange={(e) => answerForm.setData('note', e.target.value)} />
                    </Field>
                    <div className="flex flex-wrap justify-end gap-3">
                        <button type="button" className={secondaryBtn} onClick={closeAnswer}>{kt('common.cancel')}</button>
                        <button type="submit" className={primaryBtn} disabled={answerForm.processing || answerForm.data.note.trim().length < 5}>{kt('review.answerSend')}</button>
                    </div>
                </form>
            </Popup>

            <ConfirmationDialog open={restoring !== null} onClose={() => setRestoring(null)}
                title={kt('review.putBackTitle')} description={kt('review.putBackDescription')} confirmLabel={kt('review.putBack')} cancelLabel={kt('common.cancel')}
                onConfirm={() => restoring && router.post(route('knowledge-sharing.restore', restoring.id), {}, { preserveScroll: true, onFinish: () => setRestoring(null) })} />
        </AuthenticatedLayout>
    );
}
