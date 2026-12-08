import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice, StateBadge, unitTone } from '@/Components/performance/directive';
import type { Named } from '@/Components/performance/strategy';
import { Details, Field, Section, fill, nameOf, primaryBtn, secondaryBtn, textareaCls } from '@/Components/performance/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = {
    report: {
        id: string; cycle_id: string; organization_id: string; period_no: number; status: 'SUBMITTED' | 'ACCEPTED' | 'RETURNED';
        achievements: string; problems: string | null; solutions: string | null; days_late: number; review_note: string | null;
        due_date: string; submitted_at: string | null; reviewed_at: string | null; submitted_by: string | null; reviewed_by: string | null;
        organization: Named | null; unit: Named | null; cycle: (Named & { code: string }) | null;
    };
    can: { review: boolean; resubmit: boolean };
};

/** The unit's report as it was handed in, and the decision of the head of the institution below it. */
export default function UnitReportShow({ report, can }: Props) {
    const { t, locale } = useLocale();
    const u = (key: string) => t(`performance.directive.unitReports.${key}`);
    const pageErrors = usePage().props.errors as Record<string, string | undefined>;
    const title = `${nameOf(report.unit, locale)}: ${fill(u('reportOf'), { month: t(`performance.directive.months.${report.period_no}`) })}`;
    const list = route('performance.unit-reports.index', { cycle_id: report.cycle_id, organization_id: report.organization_id, month: report.period_no });
    const text = (value: string | null) => <p className="whitespace-pre-wrap text-sm text-(--app-foreground)">{value || '—'}</p>;
    const form = useForm({ decision: 'accept', review_note: '' });

    const decide = (decision: 'accept' | 'return') => {
        form.transform((data) => ({ ...data, decision }));
        form.put(route('performance.unit-reports.review', report.id), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={`${nameOf(report.organization, locale)} · ${report.cycle?.code ?? ''}`}
            actions={<Link href={list} className={secondaryBtn}>{u('back')}</Link>} />}>
            <Head title={title} />
            <div className="min-w-0 space-y-4">
                {pageErrors.report && <Notice tone="warn">{pageErrors.report}</Notice>}
                {report.status === 'RETURNED' && (
                    <Notice tone="warn">
                        {u('returnedNote')}: {report.review_note}
                        {can.resubmit && (
                            <> · <Link className="font-medium underline" href={route('performance.unit-reports.create', { cycle_id: report.cycle_id, organization_id: report.organization_id, unit_id: report.unit?.id, month: report.period_no })}>{u('resubmit')}</Link></>
                        )}
                    </Notice>
                )}

                <Section title={u('summary')}>
                    <Details items={[
                        [u('state'), <StateBadge key="s" state={unitTone(report.status)} label={u(`states.${report.status}`)} />],
                        [u('due'), <LocalizedDateDisplay key="due" value={report.due_date} />],
                        [u('handedIn'), <LocalizedDateDisplay key="in" value={report.submitted_at} />],
                        [u('daysLate'), report.days_late],
                        [u('submittedBy'), report.submitted_by ?? '—'],
                        ...(report.reviewed_at ? [
                            [u('reviewedBy'), report.reviewed_by ?? '—'] as [string, ReactNode],
                            [u('reviewedOn'), <LocalizedDateDisplay key="rv" value={report.reviewed_at} />] as [string, ReactNode],
                            [u('reviewNote'), report.review_note ?? '—'] as [string, ReactNode],
                        ] : []),
                    ]} />
                </Section>
                <Section title={u('achievements')}>{text(report.achievements)}</Section>
                <Section title={u('problems')}>{text(report.problems)}</Section>
                <Section title={u('solutions')}>{text(report.solutions)}</Section>

                {can.review && (
                    <Section title={u('reviewTitle')}>
                        <p className="mb-3 text-sm text-(--app-muted-foreground)">{u('reviewHelp')}</p>
                        <Field label={u('note')} htmlFor="ur-review-note" help={u('noteHelp')} error={form.errors.review_note}>
                            <textarea id="ur-review-note" rows={3} className={textareaCls} value={form.data.review_note} onChange={(e) => form.setData('review_note', e.target.value)} />
                        </Field>
                        <div className="mt-3 flex flex-wrap justify-end gap-2">
                            <button type="button" className={secondaryBtn} disabled={form.processing} onClick={() => decide('return')}>{u('sendBack')}</button>
                            <button type="button" className={primaryBtn} disabled={form.processing} onClick={() => decide('accept')}>{u('accept')}</button>
                        </div>
                    </Section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
