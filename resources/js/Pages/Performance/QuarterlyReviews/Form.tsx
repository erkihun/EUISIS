import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { Notice, score } from '@/Components/performance/directive';
import { Card, contextLine, type Context } from '@/Components/performance/strategy';
import { Details, Field, fill, inputCls, primaryBtn, secondaryBtn, Section, tableCls, tbodyCls, tdCls, textareaCls, thCls, theadCls } from '@/Components/performance/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { QuarterRow } from './Index';

type Props = {
    quarter: QuarterRow;
    facts: { plan_score: string | null; as_of: string; units: number; months: { period_no: number; handed_in: number; accepted: number; late: number }[] };
    review: {
        held_on: string | null; management_count: number | null; staff_count: number | null;
        strengths: string; gaps: string | null; decisions: string | null; recorded_by: string | null; recorded_at: string | null;
    } | null;
    context: Context;
};

/** The figures the meeting looks at on top, then one plain form for what it found and decided. */
export default function QuarterlyReviewForm({ quarter, facts, review, context }: Props) {
    const { t, locale } = useLocale();
    const q = (key: string) => t(`performance.directive.quarterlyReviews.${key}`);
    const list = route('performance.quarterly-reviews.index', { cycle_id: context.cycle_id, organization_id: context.organization_id });
    const title = `${q('title')}: ${fill(q('quarter'), { no: quarter.quarter_no })}`;
    const locked = !quarter.can_record;
    const form = useForm({
        cycle_id: context.cycle_id, organization_id: context.organization_id,
        held_on: review?.held_on ?? '', management_count: review?.management_count?.toString() ?? '', staff_count: review?.staff_count?.toString() ?? '',
        strengths: review?.strengths ?? '', gaps: review?.gaps ?? '', decisions: review?.decisions ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(route('performance.quarterly-reviews.store', { quarter: quarter.quarter_no }));
    }

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={contextLine(context, locale)}
            actions={<Link href={list} className={secondaryBtn}>{q('back')}</Link>} />}>
            <Head title={title} />
            <form onSubmit={submit} className="min-w-0 space-y-4">
                {errors.review && <Notice tone="warn">{errors.review}</Notice>}

                <Section title={q('figures')} description={<><LocalizedDateDisplay value={quarter.starts} /> – <LocalizedDateDisplay value={quarter.ends} /> · {q('planScore')} {q('asOf')} <LocalizedDateDisplay value={facts.as_of} /></>}>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Card label={q('planScore')}>{facts.plan_score === null ? <span className="text-sm font-normal text-(--app-muted-foreground)">{q('noPlan')}</span> : score(facts.plan_score)}</Card>
                        <Card label={q('unitsExpected')}>{facts.units}</Card>
                    </div>
                    <div className="mt-3 overflow-x-auto rounded-panel border border-(--app-border)">
                        <table className={`${tableCls} min-w-[480px]`}>
                            <thead className={theadCls}>
                                <tr>
                                    <th className={thCls}>{q('month')}</th>
                                    <th className={`${thCls} w-40`}>{q('handedIn')}</th>
                                    <th className={`${thCls} w-36`}>{q('accepted')}</th>
                                    <th className={`${thCls} w-28`}>{q('late')}</th>
                                </tr>
                            </thead>
                            <tbody className={tbodyCls}>
                                {facts.months.map((month) => (
                                    <tr key={month.period_no}>
                                        <td className={`${tdCls} font-medium`}>{t(`performance.directive.months.${month.period_no}`)}</td>
                                        <td className={`${tdCls} tabular-nums`}>{month.handed_in} / {facts.units}</td>
                                        <td className={`${tdCls} tabular-nums`}>{month.accepted}</td>
                                        <td className={`${tdCls} tabular-nums`}>{month.late}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Section>

                <Section title={q('formTitle')}>
                    <fieldset disabled={locked} className="min-w-0 space-y-4">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field label={q('heldOn')} help={q('heldOnHelp')} error={errors.held_on}>
                                <LocalizedDatePicker value={form.data.held_on} onChange={(value) => form.setData('held_on', value)} disabled={locked} />
                            </Field>
                            <Field label={q('managementCount')} htmlFor="qr-management" error={errors.management_count}>
                                <input id="qr-management" type="number" min={0} className={inputCls} value={form.data.management_count} onChange={(e) => form.setData('management_count', e.target.value)} />
                            </Field>
                            <Field label={q('staffCount')} htmlFor="qr-staff" error={errors.staff_count}>
                                <input id="qr-staff" type="number" min={0} className={inputCls} value={form.data.staff_count} onChange={(e) => form.setData('staff_count', e.target.value)} />
                            </Field>
                        </div>
                        <Field label={q('strengths')} htmlFor="qr-strengths" help={q('strengthsHelp')} error={errors.strengths}>
                            <textarea id="qr-strengths" rows={6} className={textareaCls} value={form.data.strengths} onChange={(e) => form.setData('strengths', e.target.value)} required />
                        </Field>
                        <Field label={q('gaps')} htmlFor="qr-gaps" error={errors.gaps}>
                            <textarea id="qr-gaps" rows={4} className={textareaCls} value={form.data.gaps} onChange={(e) => form.setData('gaps', e.target.value)} />
                        </Field>
                        <Field label={q('decisions')} htmlFor="qr-decisions" error={errors.decisions}>
                            <textarea id="qr-decisions" rows={4} className={textareaCls} value={form.data.decisions} onChange={(e) => form.setData('decisions', e.target.value)} />
                        </Field>
                    </fieldset>
                    {review?.recorded_at && (
                        <div className="mt-4 border-t border-(--app-border) pt-4">
                            <Details columns={2} items={[
                                [q('recordedBy'), review.recorded_by ?? '—'],
                                [q('recordedOn'), <LocalizedDateDisplay key="on" value={review.recorded_at} />],
                            ]} />
                        </div>
                    )}
                </Section>

                {!locked && (
                    <div className="flex flex-wrap justify-end gap-2">
                        <Link href={list} className={secondaryBtn}>{q('cancel')}</Link>
                        <button type="submit" className={primaryBtn} disabled={form.processing}>{q('save')}</button>
                    </div>
                )}
            </form>
        </AuthenticatedLayout>
    );
}
