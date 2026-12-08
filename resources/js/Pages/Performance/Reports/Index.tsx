import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Empty, Field, formatScore, inputCls, nameOf, pageCls, Pager, panelCls, secondaryBtn, Section, Table, tdCls, thCls, type Paginator, useEnumLabel } from '@/Components/performance/ui';
import { useLocale } from '@/hooks/useLocale';
import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';

import { TableTools } from '@/Components/ui';

type Cell = string | number | null;

type Props = {
    reports: string[];
    report: string;
    filters: { cycle_id: string | null };
    cycles: { id: string; name_en: string; name_am: string | null }[];
    rows: Paginator<Record<string, Cell>>;
    columns: string[];
    /** column → `enum:<group>`, `date` or `score`; other columns are plain text. */
    formats: Record<string, string>;
    can: { export: boolean };
};

/** Scoped EPMS reports; the same query feeds the screen and the streamed CSV export. */
export default function ReportsIndex({ reports, report, filters, cycles, rows, columns, formats, can }: Props) {
    const { t, locale } = useLocale();
    const label = useEnumLabel();
    const go = (params: Record<string, string | null>) => router.get(route('performance.reports.index'), Object.fromEntries(Object.entries({ report, cycle_id: filters.cycle_id, ...params }).filter(([, v]) => v)), { preserveState: true });
    const exportUrl = route('performance.reports.export', Object.fromEntries(Object.entries({ report, cycle_id: filters.cycle_id }).filter(([, v]) => v)) as Record<string, string>);

    const header = (column: string): string => {
        const key = `performance.reports.columns.${column}`;
        const text = t(key);
        return text === key ? column.replace(/_/g, ' ') : text;
    };

    const cell = (column: string, value: Cell): ReactNode => {
        if (value === null || value === '') return '—';
        const format = formats[column];
        if (format?.startsWith('enum:')) return label(format.slice(5), String(value));
        if (format === 'date') return <LocalizedDateDisplay value={String(value)} />;
        if (format === 'score') return formatScore(value);
        return String(value);
    };
    const numeric = (column: string, value: Cell) => typeof value === 'number' || formats[column] === 'score';

    return (
        <AuthenticatedLayout header={<PageHeader title={t('performance.reports.title')} description={t('performance.reports.description')}
            actions={can.export && <a className={secondaryBtn} href={exportUrl}>{t('performance.actions.export')}</a>} />}>
            <Head title={`${t(`performance.reports.names.${report}`)} · ${t('performance.reports.title')}`} />
            <div className={pageCls}>
                <section className={`${panelCls} grid gap-4 p-4 sm:grid-cols-2`} aria-label={t('performance.reports.title')}>
                    <Field label={t('performance.reports.choose')} htmlFor="pr-report">
                        <select id="pr-report" className={inputCls} value={report} onChange={(e) => go({ report: e.target.value })}>
                            {reports.map((name) => <option key={name} value={name}>{t(`performance.reports.names.${name}`)}</option>)}
                        </select>
                    </Field>
                    <Field label={t('performance.fields.cycle')} htmlFor="pr-cycle">
                        <select id="pr-cycle" className={inputCls} value={filters.cycle_id ?? ''} onChange={(e) => go({ cycle_id: e.target.value || null })}>
                            <option value="">{t('performance.reports.allCycles')}</option>
                            {cycles.map((c) => <option key={c.id} value={c.id}>{nameOf(c, locale)}</option>)}
                        </select>
                    </Field>
                </section>

                <Section title={t(`performance.reports.names.${report}`)} description={t(`performance.reports.help.${report}`)} flush>
                    {rows.data.length === 0 ? <Empty>{t('performance.reports.empty')}</Empty> : (
                        <TableTools id="performance-reports-index"><Table head={<>{columns.map((c) => <th key={c} scope="col" className={thCls}>{header(c)}</th>)}</>}>
                            {rows.data.map((row, i) => (
                                <tr key={i}>
                                    {columns.map((c) => <td key={c} className={`${tdCls} ${numeric(c, row[c]) ? 'whitespace-nowrap tabular-nums' : ''}`}>{cell(c, row[c])}</td>)}
                                </tr>
                            ))}
                        </Table></TableTools>
                    )}
                    <Pager page={rows} />
                </Section>
            </div>
        </AuthenticatedLayout>
    );
}
