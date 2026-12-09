import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon, PencilIcon, Plus, TrashIcon, XCircle } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Notice, StatusBadge, mutedCls, primaryBtn, secondaryBtn, useKnowledge,
    type Bilingual, type Category, type KnowledgeStatus, type Paginated, type SharedAs,
} from '@/modules/knowledge-sharing/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface MineRow {
    id: string;
    reference_number: string;
    shared_as: SharedAs;
    organization: Bilingual | null;
    title: string | null;
    category: Category | null;
    status: KnowledgeStatus;
    review_comment: string | null;
    is_visible: boolean;
    was_published: boolean;
    removed_at: string | null;
    removal_reason: string | null;
    updated_at: string | null;
    can_edit: boolean;
    can_withdraw: boolean;
    can_discard: boolean;
}

interface Props {
    knowledgeMine: Paginated<MineRow>;
}

/** Knowledge sharing > My shared knowledge: what I wrote to share and what became of it. */
export default function Mine({ knowledgeMine }: Props): JSX.Element {
    const { kt, name } = useKnowledge();
    const [withdrawing, setWithdrawing] = useState<MineRow | null>(null);
    const [discarding, setDiscarding] = useState<MineRow | null>(null);
    // The reason the author has to read: why it was taken down, or why the last version was sent back or refused.
    const reason = (row: MineRow): string => row.removal_reason ?? ((row.status === 'returned' || row.status === 'rejected') ? row.review_comment : null) ?? '—';

    return (
        <AuthenticatedLayout header={
            <PageHeader title={kt('mine.title')} description={kt('mine.description')} actions={
                <div className="flex flex-wrap gap-2">
                    <Link href={route('knowledge-sharing.index')} className={secondaryBtn}>{kt('library.title')}</Link>
                    <Link href={route('knowledge-sharing.mine.create')} className={cx(primaryBtn, 'gap-2')}>
                        <Plus className="h-4 w-4" aria-hidden />{kt('library.share')}
                    </Link>
                </div>
            } />
        }>
            <Head title={kt('mine.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <Notice>{kt('mine.rule')}</Notice>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{kt('mine.tableTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{kt('mine.tableDescription')}</p>
                    </div>
                    {knowledgeMine.data.length === 0 ? <EmptyState title={kt('mine.emptyTitle')} description={kt('mine.emptyDescription')} /> : (
                        <TableTools id="knowledge-sharing-mine"><Table>
                            <THead>
                                <Tr>
                                    <Th>{kt('fields.reference')}</Th><Th>{kt('fields.title')}</Th><Th>{kt('fields.category')}</Th><Th>{kt('fields.sharedAs')}</Th>
                                    <Th>{kt('fields.status')}</Th><Th>{kt('mine.visible')}</Th><Th>{kt('mine.reviewerReason')}</Th>
                                    <Th>{kt('fields.changedOn')}</Th><Th className="text-end">{kt('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {knowledgeMine.data.map((row) => (
                                    <Tr key={row.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs">{row.reference_number}</Td>
                                        <Td><Link href={route('knowledge-sharing.show', row.id)} className="font-medium text-primary hover:underline">{row.title ?? '—'}</Link></Td>
                                        <Td>{name(row.category)}</Td>
                                        <Td>{row.shared_as === 'institution' ? name(row.organization) : kt('sharedAs.individualShort')}</Td>
                                        <Td><StatusBadge status={row.status} /></Td>
                                        <Td>
                                            {row.removed_at
                                                ? <span className={badgeClassName('danger')}>{kt('mine.takenDown')}</span>
                                                : <span className={badgeClassName(row.is_visible ? 'success' : 'neutral')}>{kt(row.is_visible ? 'common.yes' : 'common.no')}</span>}
                                        </Td>
                                        <Td>{reason(row)}</Td>
                                        <Td className="whitespace-nowrap">{row.updated_at ? <LocalizedDateDisplay value={row.updated_at} /> : '—'}</Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: kt('common.open'), href: route('knowledge-sharing.show', row.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                    { label: kt(row.is_visible && row.status === 'published' ? 'show.newVersion' : 'common.edit'), href: route('knowledge-sharing.mine.edit', row.id), show: row.can_edit, icon: <PencilIcon className="h-4 w-4" /> },
                                                    { label: kt('mine.withdraw'), onClick: () => setWithdrawing(row), show: row.can_withdraw, icon: <XCircle className="h-4 w-4" /> },
                                                    { label: kt('mine.discard'), onClick: () => setDiscarding(row), show: row.can_discard, variant: 'danger', icon: <TrashIcon className="h-4 w-4" /> },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={knowledgeMine} />
            </div>

            <ConfirmationDialog open={withdrawing !== null} onClose={() => setWithdrawing(null)}
                title={kt('mine.withdrawTitle')} description={kt('mine.withdrawDescription')} confirmLabel={kt('mine.withdraw')} cancelLabel={kt('mine.keep')}
                onConfirm={() => withdrawing && router.post(route('knowledge-sharing.mine.withdraw', withdrawing.id), {}, { preserveScroll: true, onFinish: () => setWithdrawing(null) })} />

            <ConfirmationDialog open={discarding !== null} onClose={() => setDiscarding(null)} variant="danger"
                title={kt('mine.discardTitle')} description={kt('mine.discardDescription')} confirmLabel={kt('mine.discard')} cancelLabel={kt('mine.keep')}
                onConfirm={() => discarding && router.delete(route('knowledge-sharing.mine.destroy', discarding.id), { preserveScroll: true, onFinish: () => setDiscarding(null) })} />
        </AuthenticatedLayout>
    );
}
