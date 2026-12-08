import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice, StateBadge } from '@/Components/performance/directive';
import { ContextFilter, type Cycle, type Filters, type Named } from '@/Components/performance/strategy';
import { fill, linkBtn, smallPrimaryBtn, tableCls, tbodyCls, tdCls, thCls, theadCls } from '@/Components/performance/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link } from '@inertiajs/react';

export type QuarterRow = {
    quarter_no: number; months: number[]; starts: string; ends: string;
    state: 'RECORDED' | 'NOT_OPEN' | 'OPEN' | 'DUE'; held_on: string | null; participants: number | null; can_record: boolean;
};
type Props = { rows: QuarterRow[]; filters: Filters; cycles: Cycle[]; organizations: Named[] };

/** The four quarters of the budget year and whether each review has been recorded. */
export default function QuarterlyReviewsIndex({ rows, filters, cycles, organizations }: Props) {
    const { t } = useLocale();
    const q = (key: string) => t(`performance.directive.quarterlyReviews.${key}`);
    const ready = filters.cycle_id !== '' && filters.organization_id !== '';

    return (
        <AuthenticatedLayout header={<PageHeader title={q('title')} description={q('subtitle')} />}>
            <Head title={q('title')} />
            <div className="min-w-0 space-y-4">
                <ContextFilter routeName="performance.quarterly-reviews.index" filters={filters} cycles={cycles} organizations={organizations} />

                {!ready && <Notice>{q('selectFirst')}</Notice>}
                {ready && (
                    <>
                        <Notice>{q('help')}</Notice>
                        <div className="overflow-hidden overflow-x-auto rounded-panel border border-(--app-border) bg-(--app-surface)">
                            <table className={`${tableCls} min-w-[960px]`}>
                                <thead className={theadCls}>
                                    <tr>
                                        <th className={`${thCls} w-36`}>{q('quarterCol')}</th>
                                        <th className={thCls}>{q('period')}</th>
                                        <th className={`${thCls} w-48`}>{q('state')}</th>
                                        <th className={`${thCls} w-36`}>{q('heldOn')}</th>
                                        <th className={`${thCls} w-28`}>{q('participants')}</th>
                                        <th className={`${thCls} w-28`}>{q('actions')}</th>
                                    </tr>
                                </thead>
                                <tbody className={tbodyCls}>
                                    {rows.length === 0 && <tr><td colSpan={6} className={`${tdCls} text-center text-(--app-muted-foreground)`}>{q('none')}</td></tr>}
                                    {rows.map((row) => {
                                        const href = route('performance.quarterly-reviews.form', { quarter: row.quarter_no, cycle_id: filters.cycle_id, organization_id: filters.organization_id });
                                        return (
                                            <tr key={row.quarter_no}>
                                                <td className={`${tdCls} font-medium`}>{fill(q('quarter'), { no: row.quarter_no })}</td>
                                                <td className={`${tdCls} whitespace-nowrap`}><LocalizedDateDisplay value={row.starts} /> – <LocalizedDateDisplay value={row.ends} /></td>
                                                <td className={tdCls}><StateBadge state={row.state} label={q(`states.${row.state}`)} /></td>
                                                <td className={tdCls}>{row.held_on ? <LocalizedDateDisplay value={row.held_on} /> : '—'}</td>
                                                <td className={`${tdCls} tabular-nums`}>{row.participants ?? '—'}</td>
                                                <td className={tdCls}>
                                                    {row.state !== 'RECORDED' && row.can_record && <Link href={href} className={smallPrimaryBtn}>{q('record')}</Link>}
                                                    {row.state === 'RECORDED' && <Link href={href} className={linkBtn}>{row.can_record ? q('edit') : q('view')}</Link>}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
