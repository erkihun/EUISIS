import { fill } from '@/Components/performance/ui';
import type { ReactNode } from 'react';

/** Shared pieces of the Directive 177/2017 pages: institution reports, assessment, long and medium-term plans. */

export type Translate = (key: string) => string;
export type ReportType = 'MONTHLY' | 'QUARTERLY' | 'ANNUAL';

const tones: Record<string, string> = {
    good: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
    warn: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    bad: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
    info: 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300',
    muted: 'bg-(--app-surface-muted) text-(--app-muted-foreground)',
};

const stateTone: Record<string, keyof typeof tones> = {
    SUBMITTED: 'good', OPEN: 'info', LATE: 'warn', MISSED: 'bad', NOT_OPEN: 'muted',
    DRAFT: 'muted', FINALIZED: 'info', RELEASED: 'good', CANCELLED: 'bad',
    UPHELD: 'good', REJECTED: 'bad', ACCEPTED: 'good', RETURNED: 'warn',
    RECORDED: 'good', DUE: 'warn',
};

export function StateBadge({ state, label }: { state: string; label: string }) {
    return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${tones[stateTone[state] ?? 'muted']}`}>{label}</span>;
}

/** A unit report waiting for review is not finished yet, so it must not look green. */
export const unitTone = (state: string): string => (state === 'SUBMITTED' ? 'FINALIZED' : state);

/** "Meskerem monthly report", "Quarter 2 report", "Annual report". */
export function reportName(t: Translate, type: ReportType, periodNo: number): string {
    if (type === 'MONTHLY') return fill(t('performance.directive.reports.monthlyOf'), { month: t(`performance.directive.months.${periodNo}`) });
    if (type === 'QUARTERLY') return fill(t('performance.directive.reports.quarterOf'), { n: periodNo });
    return t('performance.directive.reports.annual');
}

/** A short plain explanation above a table or form. */
export function Notice({ children, tone = 'info' }: { children: ReactNode; tone?: 'info' | 'warn' }) {
    const cls = tone === 'warn'
        ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200'
        : 'border-(--app-border) bg-(--app-surface-muted)/50 text-(--app-foreground)';
    return <div className={`rounded-panel border px-4 py-3 text-sm ${cls}`}>{children}</div>;
}

export const score = (value: string | number | null | undefined): string => (value === null || value === undefined || value === '' ? '—' : Number(value).toFixed(2));
