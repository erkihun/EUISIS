import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { AlertTriangle, ChevronRight, ClockIcon, Inbox, SearchIcon, UserIcon, X } from '@/Components/Icons';
import { InboxInIcon, PinListIcon } from '@/Components/NavIcons';
import { FeedbackStatusBadge, statusLabelKey } from '@/Components/ServiceFeedback/feedbackUi';
import { CASE_MODULE, caseRoute } from '@/Components/ServiceFeedback/caseRoutes';
import { ListPagination, tableBodyClassName, tableCellClassName, tableClassName, tableHeadClassName, tableHeaderCellClassName, type LaravelPageMeta, TableTools } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import { formatRelative } from '@/lib/relativeTime';
import { Input, Select, buttonClassName, cx } from '@euisis/ui';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type JSX, type MouseEvent, type ReactNode } from 'react';
import type { TipTypeBucket } from '@/types/publicSubmissions';

type Entry = {
    id: string; reference: string | null; type: string; status: string; tip_type: TipTypeBucket | null;
    target_type: 'employee' | 'organization'; target_name: string | null;
    message: string; created_at: string | null; submitted_at: string | null; employee: string | null;
    employee_number: string | null; organization: string | null; organization_unit: string | null; unit_selection_mode: 'SELECTED' | 'GENERAL' | null; handler: string | null;
    due_at?: string | null; overdue?: boolean; level?: number | null; stage?: 1 | 2 | 3 | null;
    /** The staff serving in the unit or committee that holds the case (ADR 0052). */
    handler_staff?: string[];
};

type Sort = 'newest' | 'oldest';
type Filters = { status: string | null; mine: boolean; tip_type: TipTypeBucket | null; overdue?: boolean; q?: string; sort?: Sort };

type Props = {
    type: 'suggestion' | 'complaint';
    entries: { data: Entry[] } & LaravelPageMeta;
    counts: Record<string, number>;
    overdueCount?: number;
    mineCount?: number;
    statuses: string[];
    filters: Filters;
    canManageRouting: boolean;
};

const TIP_FILTER_LABEL: Record<TipTypeBucket | 'ALL', string> = {
    ALL: 'serviceFeedback.tipTypeAll',
    CORRUPTION: 'serviceFeedback.tipTypeCorruption',
    IMPROPER_PRACTICE: 'serviceFeedback.tipTypeImproperPractice',
    UNCLASSIFIED_LEGACY: 'serviceFeedback.tipTypeUnclassified',
};

/** The colour that marks each row's state at a glance. */
const STATE_BAR: Record<string, string> = {
    unrouted: 'bg-amber-500', pending: 'bg-amber-400', assigned: 'bg-sky-500', under_review: 'bg-indigo-500',
    resolved: 'bg-emerald-500', accepted: 'bg-emerald-500', not_adopted: 'bg-(--app-muted-foreground)', reviewed: 'bg-emerald-400', closed: 'bg-(--app-border-strong)',
};

/** Still waiting on someone: these rows show how long ago the case came in. */
const OPEN_STATES = ['pending', 'unrouted', 'assigned', 'under_review'];

/**
 * The case list of one module — Tip-offs (/tip-off-admin/cases) or public
 * complaints (/complaint-admin/cases); nothing is shared between them.
 * Figures on top open the matching slice. Below them one registry holds the
 * status tabs, a single row of search and filters, and the cases as a table
 * (cards on a phone): what it is about, who holds it, how long it has waited
 * and when the answer is due.
 */
export default function SubmissionInbox({ type, entries, counts, overdueCount = 0, mineCount = 0, statuses, filters, canManageRouting }: Props): JSX.Element {
    const { t, locale } = useLocale();
    const i = (key: string) => t(`serviceFeedback.caseList.${key}`);
    const module = CASE_MODULE[type];
    const title = i(`titles.${type}`);
    const listRoute = `${module}.cases.index`;
    const total = Object.values(counts).reduce((sum, value) => sum + Number(value), 0);
    const unrouted = Number(counts.unrouted ?? 0);
    const inHand = Number(counts.assigned ?? 0) + Number(counts.under_review ?? 0);
    const sort: Sort = filters.sort === 'oldest' ? 'oldest' : 'newest';
    const [search, setSearch] = useState(filters.q ?? '');
    const filtered = Boolean(filters.status || filters.mine || filters.tip_type || filters.overdue || filters.q);

    useEffect(() => setSearch(filters.q ?? ''), [filters.q]);

    const query = (change: Partial<Filters>): Record<string, string | number> => {
        const next = { ...filters, ...change };
        return {
            ...(next.status ? { status: next.status } : {}),
            ...(next.mine ? { mine: 1 } : {}),
            ...(next.tip_type ? { tip_type: next.tip_type } : {}),
            ...(next.overdue ? { overdue: 1 } : {}),
            ...(next.q ? { q: next.q } : {}),
            ...(next.sort === 'oldest' ? { sort: 'oldest' } : {}),
        };
    };
    const href = (change: Partial<Filters>) => route(listRoute, query(change) as never);
    /** Filters round-trip through the server; leaving out `page` returns to page 1. */
    const apply = (change: Partial<Filters>) => router.get(route(listRoute), query(change), { preserveState: true, preserveScroll: true, replace: true });

    // Typing searches after a short pause; Enter searches at once.
    useEffect(() => {
        const term = search.trim();
        if (term === (filters.q ?? '')) return;
        const timer = window.setTimeout(() => apply({ q: term }), 400);
        return () => window.clearTimeout(timer);
        // Typing schedules the search; `filters` changing is its result.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    function submitSearch(event: FormEvent) {
        event.preventDefault();
        apply({ q: search.trim() });
    }

    const tabs = [{ id: '', label: t('serviceFeedback.statusAll'), count: total }].concat(
        statuses.filter((status) => ['pending', 'unrouted', 'assigned', 'under_review', 'closed'].includes(status) || (counts[status] ?? 0) > 0)
            .map((status) => ({ id: status, label: t(statusLabelKey(status)), count: Number(counts[status] ?? 0) })),
    );

    const controlCls = 'h-(--control-h-sm) py-0';

    return <AuthenticatedLayout
        header={<PageHeader
            title={title}
            description={i(`intros.${type}`)}
            actions={<div className="flex flex-wrap gap-2">
                <Link href={route(`${module}.dashboard`)} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{i('dashboard')}</Link>
                <Link href={route(`${module}.unrouted`)} className={buttonClassName({ variant: 'outline', size: 'sm' })}>
                    {t('serviceFeedback.statusUnrouted')}{unrouted > 0 && <span className="ml-1.5 rounded-full bg-amber-100 px-1.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/50 dark:text-amber-200">{unrouted}</span>}
                </Link>
                {canManageRouting && <Link href={route(`${module}.routing-rules.index`)} className={buttonClassName({ variant: 'ghost', size: 'sm' })}>{t('serviceFeedback.routingRulesTitle')}</Link>}
            </div>}
        />}
    >
        <Head title={title} />
        <div className="space-y-5">
            {/* Where the work stands: each figure opens its slice of the list. */}
            <section aria-label={t('serviceFeedback.submissionCounts')} className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Figure href={href({ status: null, mine: false, overdue: false, tip_type: null, q: '' })} active={!filtered} label={i('figures.all')} value={total} icon={<Inbox className="h-[18px] w-[18px]" />} />
                <Figure href={href({ status: 'unrouted', mine: false, overdue: false })} active={filters.status === 'unrouted' && !filters.mine && !filters.overdue} label={i('figures.unrouted')} hint={i('figures.unroutedHint')} value={unrouted} tone={unrouted > 0 ? 'warning' : undefined} icon={<InboxInIcon className="h-[18px] w-[18px]" />} />
                <Figure href={href({ overdue: true, status: null, mine: false })} active={Boolean(filters.overdue)} label={i('figures.overdue')} hint={i('figures.overdueHint')} value={overdueCount} tone={overdueCount > 0 ? 'danger' : undefined} icon={<ClockIcon className="h-[18px] w-[18px]" />} />
                <Figure href={href({ mine: true, status: null, overdue: false })} active={filters.mine && !filters.status && !filters.overdue} label={i('figures.mine')} hint={i('figures.mineHint').replace(':count', inHand.toLocaleString())} value={mineCount} icon={<PinListIcon className="h-[18px] w-[18px]" />} />
            </section>

            {/* One registry: status tabs, one row of search and filters, then the cases. */}
            <section aria-labelledby="case-list-heading" className="overflow-hidden rounded-panel border border-(--app-border) bg-(--app-surface)">
                <h2 id="case-list-heading" className="sr-only">{title}</h2>

                <nav aria-label={i('statusTabs')} className="overflow-x-auto overflow-y-hidden border-b border-(--app-border) px-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <ul className="flex min-w-max gap-1">
                        {tabs.map((tab) => {
                            const active = tab.id === (filters.status ?? '');
                            const attention = tab.id === 'unrouted' && tab.count > 0;
                            return <li key={tab.id || 'all'}>
                                <Link href={href({ status: tab.id || null })} preserveScroll aria-current={active ? 'page' : undefined}
                                    className={cx('-mb-px inline-flex h-12 items-center gap-2 border-b-2 px-3 text-sm transition-colors focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary',
                                        active ? 'border-primary font-semibold text-primary' : 'border-transparent font-medium text-(--app-muted-foreground) hover:text-(--app-foreground)')}>
                                    {tab.label}
                                    <span className={cx('inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-semibold tabular-nums',
                                        attention ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200'
                                            : active ? 'bg-primary-100 text-primary dark:bg-primary-900 dark:text-primary-200'
                                                : 'bg-(--app-surface-muted) text-(--app-muted-foreground)')}>{tab.count.toLocaleString()}</span>
                                </Link>
                            </li>;
                        })}
                    </ul>
                </nav>

                <div role="group" aria-label={i('toolbar')} className="flex flex-col gap-2 border-b border-(--app-border) p-3 lg:flex-row lg:items-center">
                    <form role="search" onSubmit={submitSearch} className="relative min-w-0 flex-1">
                        <SearchIcon className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-(--app-muted-foreground)" aria-hidden />
                        <Input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={i('searchPlaceholder')} aria-label={i('search')} maxLength={100} className={cx(controlCls, 'pl-9')} />
                    </form>
                    <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                        {type === 'suggestion' && (
                            <Select className={cx(controlCls, 'col-span-2 w-full sm:w-auto sm:min-w-44')} value={filters.tip_type ?? ''} aria-label={t('serviceFeedback.tipTypeLabel')}
                                onChange={(e) => apply({ tip_type: (e.target.value || null) as TipTypeBucket | null })}>
                                {([null, 'CORRUPTION', 'IMPROPER_PRACTICE', 'UNCLASSIFIED_LEGACY'] as const).map((tipType) => (
                                    <option key={tipType ?? 'all'} value={tipType ?? ''}>{t(TIP_FILTER_LABEL[tipType ?? 'ALL'])}</option>
                                ))}
                            </Select>
                        )}
                        <Select className={cx(controlCls, 'col-span-2 w-full sm:w-auto sm:min-w-40')} value={sort} aria-label={t('serviceFeedback.sortLabel')} onChange={(e) => apply({ sort: e.target.value as Sort })}>
                            <option value="newest">{t('serviceFeedback.sort_newest')}</option>
                            <option value="oldest">{t('serviceFeedback.sort_oldest')}</option>
                        </Select>
                        <Toggle pressed={filters.mine} onClick={() => apply({ mine: !filters.mine })} icon={<UserIcon className="h-4 w-4" />} count={mineCount}>{t('serviceFeedback.queueMine')}</Toggle>
                        <Toggle pressed={Boolean(filters.overdue)} onClick={() => apply({ overdue: !filters.overdue })} icon={<ClockIcon className="h-4 w-4" />} count={overdueCount} tone={overdueCount > 0 ? 'danger' : undefined}>{i('figures.overdue')}</Toggle>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm text-(--app-muted-foreground)">
                    <span aria-live="polite">{t('serviceFeedback.showingRange').replace(':total', entries.total.toLocaleString()).replace(':from', String(entries.from ?? 0)).replace(':to', String(entries.to ?? 0))}</span>
                    {filtered && <Link href={route(listRoute, (sort === 'oldest' ? { sort } : {}) as never)} className="inline-flex items-center gap-1 font-semibold text-primary hover:underline"><X className="h-3.5 w-3.5" aria-hidden />{i('clearFilters')}</Link>}
                </div>

                {entries.data.length === 0
                    ? <div className="flex flex-col items-center border-t border-(--app-border) px-6 py-14 text-center">
                        <span className="flex h-12 w-12 items-center justify-center rounded-full bg-(--app-surface-muted) text-(--app-muted-foreground)" aria-hidden><Inbox className="h-6 w-6" /></span>
                        <p className="mt-4 text-base font-semibold text-(--app-foreground)">{filtered ? i('emptyFiltered') : i(`empty.${type}`)}</p>
                        <p className="mt-1 max-w-md text-sm text-(--app-muted-foreground)">{filtered ? i('emptyFilteredHint') : i('emptyHint')}</p>
                        {filtered && <Link href={route(listRoute)} className={cx(buttonClassName({ variant: 'outline', size: 'sm' }), 'mt-4')}>{i('clearFilters')}</Link>}
                    </div>
                    : <>
                        <div className="hidden border-t border-(--app-border) md:block">
                            <TableTools id={`public-case-list-${type}`}
                                serverSort={{ column: 'received', direction: sort === 'oldest' ? 'asc' : 'desc', onSort: (_column, direction) => apply({ sort: direction === 'asc' ? 'oldest' : 'newest' }) }}>
                                <table className={tableClassName}>
                                    <thead className={tableHeadClassName}>
                                        <tr className="text-left">
                                            <th scope="col" className={cx(tableHeaderCellClassName, 'text-left')}>{t('serviceFeedback.columnReference')}</th>
                                            <th scope="col" className={cx(tableHeaderCellClassName, 'text-left')}>{t('serviceFeedback.columnTarget')}</th>
                                            {type === 'suggestion' && <th scope="col" className={cx(tableHeaderCellClassName, 'text-left')}>{t('serviceFeedback.tipTypeLabel')}</th>}
                                            {type === 'complaint' && <th scope="col" className={cx(tableHeaderCellClassName, 'hidden text-left xl:table-cell')}>{i('organization')}</th>}
                                            <th scope="col" className={cx(tableHeaderCellClassName, 'hidden text-left lg:table-cell')}>{t('serviceFeedback.currentHandler')}</th>
                                            <th scope="col" data-sort="received" className={cx(tableHeaderCellClassName, 'text-left')}>{i('received')}</th>
                                            <th scope="col" className={cx(tableHeaderCellClassName, 'hidden text-left lg:table-cell')}>{i('due')}</th>
                                            <th scope="col" className={cx(tableHeaderCellClassName, 'text-left')}>{t('serviceFeedback.filterStatus')}</th>
                                            <th scope="col" className={cx(tableHeaderCellClassName, 'w-10')}><span className="sr-only">{t('serviceFeedback.openSubmission')}</span></th>
                                        </tr>
                                    </thead>
                                    <tbody className={tableBodyClassName}>
                                        {entries.data.map((entry) => <CaseTableRow key={entry.id} type={type} entry={entry} locale={locale} />)}
                                    </tbody>
                                </table>
                            </TableTools>
                        </div>
                        <ul className="divide-y divide-(--app-border) border-t border-(--app-border) md:hidden">
                            {entries.data.map((entry) => <CaseCard key={entry.id} type={type} entry={entry} locale={locale} />)}
                        </ul>
                    </>}
                <ListPagination meta={entries} label={t('serviceFeedback.pagination')} />
            </section>
        </div>
    </AuthenticatedLayout>;
}

function Figure({ href, label, hint, value, icon, tone, active }: { href: string; label: string; hint?: string; value: number; icon: ReactNode; tone?: 'warning' | 'danger'; active: boolean }) {
    return <Link href={href} preserveScroll aria-current={active ? 'true' : undefined}
        className={cx('flex items-start gap-3 rounded-card border bg-(--app-surface) p-4 transition-colors hover:bg-(--app-surface-muted) focus-visible:outline-2 focus-visible:outline-primary',
            active ? 'border-primary ring-1 ring-primary' : 'border-(--app-border)')}>
        <span className={cx('flex h-9 w-9 shrink-0 items-center justify-center rounded-lg',
            tone === 'danger' ? 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300' : tone === 'warning' ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300' : 'bg-primary/10 text-primary')} aria-hidden>{icon}</span>
        <span className="min-w-0">
            <span className="block text-[13px] text-(--app-muted-foreground)">{label}</span>
            <span className={cx('block text-2xl font-semibold tabular-nums', tone === 'danger' ? 'text-red-700 dark:text-red-300' : tone === 'warning' ? 'text-amber-700 dark:text-amber-300' : 'text-(--app-foreground)')}>{value.toLocaleString()}</span>
            {hint && <span className="block text-xs text-(--app-muted-foreground)">{hint}</span>}
        </span>
    </Link>;
}

/** An on/off filter with the number of cases it would show. */
function Toggle({ pressed, onClick, icon, count, tone, children }: { pressed: boolean; onClick: () => void; icon: ReactNode; count: number; tone?: 'danger'; children: ReactNode }) {
    return <button type="button" aria-pressed={pressed} onClick={onClick}
        className={cx('inline-flex h-(--control-h-sm) items-center justify-center gap-1.5 rounded-control border px-3 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary',
            pressed ? 'border-primary bg-primary/10 text-primary' : 'border-(--app-border-strong) bg-(--app-surface) text-(--app-foreground) hover:bg-(--app-surface-muted)')}>
        <span aria-hidden className={pressed ? undefined : 'text-(--app-muted-foreground)'}>{icon}</span>
        <span className="truncate">{children}</span>
        <span className={cx('inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-semibold tabular-nums',
            tone === 'danger' ? 'bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-200' : pressed ? 'bg-primary text-white' : 'bg-(--app-surface-muted) text-(--app-muted-foreground)')}>{count.toLocaleString()}</span>
    </button>;
}

type RowProps = { type: 'suggestion' | 'complaint'; entry: Entry; locale: string };

/** What a row is about, in the reader's words: the institution or employee, and the unit the visitor named. */
function useCaseText(entry: Entry) {
    const { t } = useLocale();
    const target = entry.target_name ?? entry.employee ?? entry.employee_number ?? '—';
    const unit = entry.target_type === 'organization' && (entry.organization_unit || entry.unit_selection_mode === 'GENERAL') ? entry.organization_unit ?? t('serviceFeedback.generalNotSure') : null;
    return { target, unit };
}

function CaseTableRow({ type, entry, locale }: RowProps) {
    const { t } = useLocale();
    const i = (key: string) => t(`serviceFeedback.caseList.${key}`);
    const { target } = useCaseText(entry);
    const url = caseRoute(type, 'cases.show', { submission: entry.id });
    const received = entry.submitted_at ?? entry.created_at;
    const waiting = OPEN_STATES.includes(entry.status) ? formatRelative(received, locale) : null;
    const staff = entry.handler_staff ?? [];

    // The whole row opens the case; links and buttons inside keep their own click, and selecting text does not navigate.
    function open(event: MouseEvent<HTMLTableRowElement>) {
        if ((event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) return;
        router.visit(url);
    }

    return <tr onClick={open} className="cursor-pointer align-top hover:bg-(--app-surface-muted)">
        <td className={cx(tableCellClassName, 'whitespace-nowrap')}>
            <Link href={url} className="font-semibold text-(--app-foreground) underline decoration-primary decoration-2 underline-offset-4 hover:decoration-(--app-foreground)">
                {entry.reference ?? t('serviceFeedback.openSubmission')}
            </Link>
        </td>
        {/* Owner 2026-12-02: this column names who or what the case is about, and nothing else. */}
        <td className={tableCellClassName}>
            <span className="block max-w-md font-medium text-(--app-foreground) wrap-break-word">{target}</span>
        </td>
        {type === 'suggestion' && <td className={tableCellClassName}>
            {entry.tip_type === 'CORRUPTION'
                ? <Pill tone="danger">{t(TIP_FILTER_LABEL.CORRUPTION)}</Pill>
                : <span className="block max-w-44 text-(--app-foreground)">{t(TIP_FILTER_LABEL[entry.tip_type ?? 'UNCLASSIFIED_LEGACY'])}</span>}
        </td>}
        {type === 'complaint' && <td className={cx(tableCellClassName, 'hidden xl:table-cell')}>
            <span className="block max-w-56 text-(--app-foreground) wrap-break-word">{entry.organization ?? '—'}</span>
        </td>}
        {/* ADR 0052: the handler is the staff serving in the unit that holds the case; the unit is named beneath them. */}
        <td className={cx(tableCellClassName, 'hidden lg:table-cell')}>
            {staff.length > 0
                ? <>
                    <span className="block max-w-64 text-(--app-foreground) wrap-break-word">{staff.join(t('serviceFeedback.listSeparator'))}</span>
                    <span className="block max-w-64 text-xs text-(--app-muted-foreground) wrap-break-word">{entry.handler}</span>
                </>
                : entry.handler
                    ? <span className="block max-w-64 text-(--app-foreground) wrap-break-word">{entry.handler}</span>
                    : <span className="block max-w-64 text-(--app-muted-foreground)">{t('serviceFeedback.noHandler')}</span>}
        </td>
        <td className={cx(tableCellClassName, 'whitespace-nowrap')} data-sort-value={received ?? ''}>
            <span className="block text-(--app-foreground)"><LocalizedDateDisplay value={received} withTime /></span>
            {waiting && <span className="block text-xs text-(--app-muted-foreground)">{waiting}</span>}
        </td>
        <td className={cx(tableCellClassName, 'hidden whitespace-nowrap lg:table-cell')} data-sort-value={entry.due_at ?? ''}>
            {entry.due_at
                ? <>
                    <span className={cx('block', entry.overdue ? 'font-semibold text-red-700 dark:text-red-300' : 'text-(--app-foreground)')}><LocalizedDateDisplay value={entry.due_at} /></span>
                    {entry.overdue && <span className="mt-0.5 inline-flex items-center gap-1 text-xs font-semibold text-red-700 dark:text-red-300"><AlertTriangle className="h-3 w-3" aria-hidden />{i('overdue')}</span>}
                </>
                : <span className="text-(--app-muted-foreground)">—</span>}
        </td>
        <td className={tableCellClassName}>
            <FeedbackStatusBadge status={entry.status} />
            {type === 'complaint' && entry.stage != null && entry.stage > 1 && <span className="mt-1 block text-xs text-(--app-muted-foreground)">{t(`serviceFeedback.hearing.stageNames.${entry.stage}`)}</span>}
        </td>
        <td className={cx(tableCellClassName, 'text-right')}>
            <Link href={url} aria-label={`${t('serviceFeedback.openSubmission')}: ${entry.reference ?? target}`} className="inline-flex h-8 w-8 items-center justify-center rounded-full hover:bg-(--app-surface-muted) focus-visible:outline-2 focus-visible:outline-primary">
                <ChevronRight aria-hidden className="h-4 w-4 text-(--app-muted-foreground)" />
            </Link>
        </td>
    </tr>;
}

/** The same case on a phone: one tappable card. */
function CaseCard({ type, entry, locale }: RowProps) {
    const { t } = useLocale();
    const i = (key: string) => t(`serviceFeedback.caseList.${key}`);
    const { target, unit } = useCaseText(entry);
    const received = entry.submitted_at ?? entry.created_at;
    const waiting = OPEN_STATES.includes(entry.status) ? formatRelative(received, locale) : null;

    return <li>
        <Link href={caseRoute(type, 'cases.show', { submission: entry.id })} className="relative block py-4 pl-5 pr-4 active:bg-(--app-surface-muted) focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary">
            <span aria-hidden className={cx('absolute inset-y-0 left-0 w-1', STATE_BAR[entry.status] ?? 'bg-(--app-border)')} />
            <div className="flex items-start justify-between gap-3">
                <span className="font-mono text-xs font-semibold text-(--app-muted-foreground)">{entry.reference ?? '—'}</span>
                <FeedbackStatusBadge status={entry.status} />
            </div>
            <p className="mt-1.5 text-[15px] font-semibold text-(--app-foreground) wrap-anywhere">{target}</p>
            <div className="mt-1.5 flex flex-wrap gap-1.5">
                <Pill>{t(entry.target_type === 'organization' ? 'serviceFeedback.targetOrganization' : 'serviceFeedback.targetEmployee')}</Pill>
                {type === 'suggestion' && <Pill tone={entry.tip_type === 'CORRUPTION' ? 'danger' : undefined}>{t(TIP_FILTER_LABEL[entry.tip_type ?? 'UNCLASSIFIED_LEGACY'])}</Pill>}
                {type === 'complaint' && entry.stage != null && entry.stage > 1 && <Pill tone="info">{t(`serviceFeedback.hearing.stageNames.${entry.stage}`)}</Pill>}
                {entry.overdue && <Pill tone="danger"><AlertTriangle className="mr-1 h-3 w-3" aria-hidden />{i('overdue')}</Pill>}
            </div>
            <p className="mt-2 line-clamp-2 text-sm text-(--app-muted-foreground) wrap-anywhere">{entry.message}</p>
            <dl className="mt-2 space-y-1 text-xs text-(--app-muted-foreground)">
                {entry.organization && <Meta label={i('organization')}>{entry.organization}{unit && <> · {unit}</>}</Meta>}
                <Meta label={t('serviceFeedback.currentHandler')}>
                    {(entry.handler_staff ?? []).length > 0 ? <>{(entry.handler_staff ?? []).join(t('serviceFeedback.listSeparator'))} · {entry.handler}</> : entry.handler ?? t('serviceFeedback.noHandler')}
                </Meta>
                <Meta label={i('received')}><LocalizedDateDisplay value={received} withTime />{waiting && <> · {waiting}</>}</Meta>
                {entry.due_at && <Meta label={i('due')}><span className={entry.overdue ? 'font-semibold text-red-700 dark:text-red-300' : undefined}><LocalizedDateDisplay value={entry.due_at} /></span></Meta>}
            </dl>
        </Link>
    </li>;
}

function Pill({ children, tone }: { children: ReactNode; tone?: 'danger' | 'info' }) {
    return <span className={cx('inline-flex items-center whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium',
        tone === 'danger' ? 'border-red-200 bg-red-50 text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300'
            : tone === 'info' ? 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-300'
                : 'border-(--app-border) bg-(--app-surface-muted) text-(--app-muted-foreground)')}>{children}</span>;
}

function Meta({ label, children }: { label: string; children: ReactNode }) {
    return <div className="flex gap-1.5">
        <dt className="shrink-0 font-medium">{label}:</dt>
        <dd className="min-w-0 text-(--app-foreground) wrap-anywhere">{children}</dd>
    </div>;
}
