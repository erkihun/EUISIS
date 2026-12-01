import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import {
    Alert, FilterField, FilterPanel, Input, ListPagination, badgeClassName, buttonClassName, cx,
    tableBodyClassName, tableCellClassName, tableClassName, tableContainerClassName, tableHeadClassName, tableHeaderCellClassName, tableRowClassName,
    TableTools,
} from '@/Components/ui';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import { formatNumber } from '@/utils/displayFormat';
import type { DecisionsIndexProps } from '@/court/types/decisions';
import { COPY_TONES } from './DecisionCopyPanel';

/** The decisions register: each decision with its case, parties, judge, date, status and approval. */
export default function DecisionsIndex({ decisions, filters, canCreate, copy_overdue }: DecisionsIndexProps) {
    const { t } = useLocale();
    const { confirm } = useConfirm();
    const [q, setQ] = useState(filters.q);
    const [busy, setBusy] = useState<number | null>(null);
    const title = t('cm.decisions.index.title');

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(route('court.decisions.index'), { ...(q ? { q } : {}), ...(filters.copy ? { copy: filters.copy } : {}) }, { preserveState: true });
    };
    const c = (key: string) => t(`cm.decision_copies.${key}`);
    const remove = async (id: number) => {
        const { confirmed } = await confirm({
            title: t('cm.decisions.index.delete'),
            description: t('court.decisions.deleteConfirm'),
            confirmLabel: t('cm.decisions.index.delete'),
            cancelLabel: t('common.cancel'),
            variant: 'danger',
        });
        if (!confirmed) return;
        router.delete(route('court.decisions.destroy', id), { preserveScroll: true, onStart: () => setBusy(id), onFinish: () => setBusy(null) });
    };

    return (
        <AuthenticatedLayout header={(
            <PageHeader title={title} description={`${t('cm.decisions.index.showing')} ${formatNumber(decisions.total)} ${t('cm.decisions.index.total')}`}
                actions={canCreate ? <Link href={route('court.decisions.create')} className={buttonClassName({})}>{t('cm.decisions.index.new')}</Link> : undefined} />
        )}>
            <Head title={title} />

            <div className="space-y-4">
                {/* ADR 0050: the copies past their five working days, and the way to list what is still to be delivered. */}
                {copy_overdue !== null && (copy_overdue > 0 || filters.copy === 'pending') && (
                    <Alert tone={copy_overdue > 0 ? 'danger' : 'info'}>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <span>{copy_overdue > 0 ? c('register.overdue_notice').replace(':count', formatNumber(copy_overdue)) : c('register.pending_filter')}</span>
                            {filters.copy === 'pending'
                                ? <Link href={route('court.decisions.index')} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{c('register.show_all')}</Link>
                                : <Link href={route('court.decisions.index', { copy: 'pending' })} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{c('register.show_pending')}</Link>}
                        </div>
                    </Alert>
                )}

                <FilterPanel onSubmit={submit} onReset={() => router.get(route('court.decisions.index'))} hasActiveFilters={Boolean(filters.q) || Boolean(filters.copy)} label={title}>
                    <FilterField label={t('cm.app.Search')} className="sm:col-span-2">
                        <Input value={q} onChange={(event) => setQ(event.target.value)} placeholder={t('cm.decisions.index.search_placeholder')} />
                    </FilterField>
                </FilterPanel>

                <div className={tableContainerClassName}>
                    <div className="overflow-x-auto">
                        <TableTools id="court-decisions-index"><table className={cx(tableClassName, 'min-w-full text-left')}>
                            <thead className={tableHeadClassName}>
                                <tr>
                                    {[
                                        t('cm.decisions.index.no'), t('cm.decisions.index.case_number'), t('cm.decisions.index.parties'), t('cm.decisions.index.judge'),
                                        t('cm.decisions.index.decision_date'), t('cm.app.Status'), t('cm.decisions.index.approval_status'), c('register.column'), t('cm.decisions.index.actions'),
                                    ].map((heading) => (
                                        <th key={heading} className={cx(tableHeaderCellClassName, 'whitespace-nowrap text-left')}>{heading}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className={tableBodyClassName}>
                                {decisions.data.map((decision, index) => (
                                    <tr key={decision.id} className={tableRowClassName}>
                                        <td className={cx(tableCellClassName, 'align-top tabular-nums text-(--app-muted-foreground)')}>{(decisions.from ?? 1) + index}</td>
                                        <td className={cx(tableCellClassName, 'align-top')}>
                                            {decision.case_id
                                                ? <Link href={route('court.cases.show', decision.case_id)} className="font-mono font-semibold text-primary hover:underline">{decision.case_number}</Link>
                                                : <span className="font-mono font-semibold">{decision.case_number ?? '—'}</span>}
                                            {decision.case_filed_date && (
                                                <div className="mt-1 text-xs text-(--app-muted-foreground)">{t('cm.decisions.index.filed').replace(':date', '')} <LocalizedDateDisplay value={decision.case_filed_date} /></div>
                                            )}
                                        </td>
                                        <td className={cx(tableCellClassName, 'align-top')}>
                                            <div className="text-[10px] uppercase tracking-wide text-(--app-muted-foreground)">{t('cm.decisions.index.applicant')}</div>
                                            <div className="text-(--app-foreground)">{decision.applicant ?? '—'}</div>
                                            <div className="mt-2 text-[10px] uppercase tracking-wide text-(--app-muted-foreground)">{t('cm.decisions.index.respondent')}</div>
                                            <div className="text-(--app-foreground)">{decision.respondent ?? '—'}</div>
                                        </td>
                                        <td className={cx(tableCellClassName, 'align-top')}>{decision.judge ?? '—'}</td>
                                        <td className={cx(tableCellClassName, 'align-top whitespace-nowrap')}><LocalizedDateDisplay value={decision.decision_date} /></td>
                                        <td className={cx(tableCellClassName, 'align-top')}>
                                            <span className={badgeClassName(decision.status === 'published' ? 'success' : 'neutral')}>{decision.status ? t(`cm.decisions.status.${decision.status}`) : '—'}</span>
                                        </td>
                                        <td className={cx(tableCellClassName, 'align-top')}>
                                            <span className={badgeClassName(decision.approved ? 'success' : 'warning')}>{t(`cm.decisions.approval_status.${decision.approved ? 'approved' : 'pending'}`)}</span>
                                        </td>
                                        <td className={cx(tableCellClassName, 'align-top')}>
                                            {decision.copy.state === 'not_given'
                                                ? <span className="text-(--app-muted-foreground)">—</span>
                                                : <>
                                                    <span className={badgeClassName(COPY_TONES[decision.copy.state])}>{c(`states.${decision.copy.state}`)}</span>
                                                    {(decision.copy.state === 'pending' || decision.copy.state === 'overdue') && (
                                                        <div className="mt-1 whitespace-nowrap text-xs text-(--app-muted-foreground)">{c('register.due')}: <LocalizedDateDisplay value={decision.copy.due_on} /></div>
                                                    )}
                                                    {decision.copy.state === 'overdue' && (
                                                        <div className="text-xs font-medium text-red-700 dark:text-red-400">{c('overdue_by').replace(':days', String(decision.copy.working_days_late))}</div>
                                                    )}
                                                </>}
                                        </td>
                                        <td className={cx(tableCellClassName, 'align-top')}>
                                            <div className="flex flex-wrap gap-1.5">
                                                <Link href={route('court.decisions.show', decision.id)} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{t('cm.decisions.index.view')}</Link>
                                                {decision.can_edit && <Link href={route('court.decisions.edit', decision.id)} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{t('cm.decisions.index.edit')}</Link>}
                                                {decision.can_delete && (
                                                    <button type="button" disabled={busy === decision.id} onClick={() => void remove(decision.id)} className={buttonClassName({ variant: 'destructiveOutline', size: 'sm' })}>
                                                        {t('cm.decisions.index.delete')}
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></TableTools>
                    </div>
                    {decisions.data.length === 0 && <EmptyState title={t('cm.decisions.index.empty')} />}
                    <ListPagination meta={decisions} />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
