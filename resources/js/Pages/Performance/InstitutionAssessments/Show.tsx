import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice, StateBadge, reportName, score, type ReportType } from '@/Components/performance/directive';
import { Card, type Named } from '@/Components/performance/strategy';
import { dangerBtn, Field, fill, inputCls, nameOf, primaryBtn, secondaryBtn, Section, tableCls, tbodyCls, tdCls, textareaCls, thCls, theadCls } from '@/Components/performance/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { Formula } from './Index';

type Lost = { report_type: ReportType; period_no: number; due_date: string; days_late: number; deduction_points: string };
type Trace = {
    as_of: string; cutoff: string; weights: { sector: number; institutional: number; field: number };
    sector_score: string | null; institutional_score: string | null; field_score: string | null;
    sector_result: string | null; before_deduction: string | null; final_score: string | null;
    deduction: { total: string; late: Lost[]; missing: Lost[] };
    objectives: { code: string | null; title_en: string | null; title_am: string | null; kind: 'SECTOR' | 'INSTITUTIONAL'; weight: string; score: string }[];
};
type Complaint = {
    id: string; reason: string; status: 'OPEN' | 'UPHELD' | 'REJECTED'; decision_note: string | null;
    filed_at: string | null; decision_due_on: string; decided_at: string | null; filed_by: string | null; decided_by: string | null; overdue: boolean;
};
type Props = {
    assessment: {
        id: string; cycle_id: string; organization_id: string; period: string; status: string;
        field_score: string | null; field_note: string | null; final_score: string | null; level_en: string | null; level_am: string | null;
        late_deduction: string; cancel_reason: string | null; trace: Trace | null; organization: Named | null; cycle: (Named & { code: string }) | null;
        calculated_at: string | null; released_at: string | null; rank: number | null; recognized: boolean;
    };
    complaints: Complaint[]; formula: Formula;
    can: { edit: boolean; release: boolean; cancel: boolean; complain: boolean; decide: boolean };
};

/** One institution's assessment: the result, how it was reached step by step, and what can be done next. */
export default function InstitutionAssessmentShow({ assessment, complaints, formula, can }: Props) {
    const { t, locale } = useLocale();
    const { confirm } = useConfirm();
    const a = (key: string) => t(`performance.directive.assessments.${key}`);
    const trace = assessment.trace;
    const pageErrors = usePage().props.errors as Record<string, string | undefined>;
    const title = `${nameOf(assessment.organization, locale)} — ${a(`periods.${assessment.period}`)}`;
    const list = route('performance.institution-assessments.index', { cycle_id: assessment.cycle_id, period: assessment.period });
    const level = (locale === 'am' ? assessment.level_am : assessment.level_en) ?? '—';

    const field = useForm({ field_score: assessment.field_score ? String(Number(assessment.field_score)) : '', field_note: assessment.field_note ?? '' });
    const cancel = useForm({ reason: '' });
    const complaint = useForm({ reason: '' });
    const decision = useForm({ upheld: false, decision_note: '' });
    const post = (name: string) => router.post(route(name, assessment.id), {}, { preserveScroll: true });

    async function ask(name: string, text: string) {
        const { confirmed } = await confirm({ title: text, confirmLabel: a('yes'), cancelLabel: a('no') });
        if (confirmed) post(name);
    }
    const saveField = (e: FormEvent) => { e.preventDefault(); field.put(route('performance.institution-assessments.field', assessment.id), { preserveScroll: true }); };
    const sendCancel = (e: FormEvent) => { e.preventDefault(); cancel.post(route('performance.institution-assessments.cancel', assessment.id), { preserveScroll: true }); };
    const sendComplaint = (e: FormEvent) => { e.preventDefault(); complaint.post(route('performance.institution-assessments.complaints.store', assessment.id), { preserveScroll: true, onSuccess: () => complaint.reset() }); };
    function decide(id: string, upheld: boolean) {
        decision.transform((data) => ({ ...data, upheld }));
        decision.put(route('performance.institution-assessments.complaints.decide', id), { preserveScroll: true, onSuccess: () => decision.reset() });
    }

    const steps: [string, string, string][] = trace ? [
        [a('sectorScore'), a('sectorScoreHelp'), score(trace.sector_score)],
        [a('fieldScore'), fill(a('fieldScoreHelp'), { field: trace.weights.field }), score(trace.field_score)],
        [a('sectorResult'), fill(a('sectorResultHelp'), { report: 100 - trace.weights.field, field: trace.weights.field }), score(trace.sector_result)],
        [a('institutionalScore'), a('institutionalScoreHelp'), score(trace.institutional_score)],
        [a('beforeDeduction'), fill(a('beforeDeductionHelp'), { sector: trace.weights.sector, institutional: trace.weights.institutional }), score(trace.before_deduction)],
        [a('deduction'), fill(a('deductionHelp'), { perDay: formula.penalty_per_day, missing: formula.missing }), `− ${score(trace.deduction.total)}`],
        [a('finalScore'), a('finalScoreHelp'), score(trace.final_score)],
    ] : [];
    const lost = trace ? [...trace.deduction.late.map((row) => ({ ...row, missing: false })), ...trace.deduction.missing.map((row) => ({ ...row, missing: true }))] : [];

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={`${assessment.cycle?.code ?? ''} ${nameOf(assessment.cycle, locale)}`}
            actions={<Link href={list} className={secondaryBtn}>{a('back')}</Link>} />}>
            <Head title={title} />
            <div className="min-w-0 space-y-4">
                {assessment.status !== 'RELEASED' && assessment.status !== 'CANCELLED' && <Notice>{a('confidential')}</Notice>}
                {pageErrors.assessment && <Notice tone="warn">{pageErrors.assessment}</Notice>}
                {assessment.status === 'CANCELLED' && <Notice tone="warn">{a('cancelled')}: {assessment.cancel_reason}</Notice>}

                <div className="grid gap-3 sm:grid-cols-4">
                    <Card label={a('finalScore')}>{score(assessment.final_score)}</Card>
                    <Card label={a('level')}><span className="text-base">{level}</span></Card>
                    <Card label={a('rank')}>{assessment.rank ?? '—'}{assessment.recognized && <span className="ml-2 text-sm font-medium text-amber-600 dark:text-amber-400">★ {a('recognized')}</span>}</Card>
                    <Card label={a('status')}><StateBadge state={assessment.status} label={a(`statuses.${assessment.status}`)} /></Card>
                </div>

                {assessment.final_score === null && assessment.status === 'DRAFT' && <Notice tone="warn">{a('noScoreYet')}</Notice>}

                {can.edit && (
                    <Section title={a('fieldTitle')} description={fill(a('fieldHelp'), { field: formula.field })}>
                        <form onSubmit={saveField} className="grid gap-4 sm:grid-cols-[12rem_1fr_auto] sm:items-end">
                            <Field label={a('fieldScore')} htmlFor="ia-field" error={field.errors.field_score}>
                                <input id="ia-field" type="number" min="0" max="100" step="0.01" className={inputCls} value={field.data.field_score} onChange={(e) => field.setData('field_score', e.target.value)} required />
                            </Field>
                            <Field label={a('fieldNote')} htmlFor="ia-note" error={field.errors.field_note}>
                                <input id="ia-note" className={inputCls} value={field.data.field_note} onChange={(e) => field.setData('field_note', e.target.value)} />
                            </Field>
                            <button type="submit" className={primaryBtn} disabled={field.processing}>{a('saveField')}</button>
                        </form>
                    </Section>
                )}

                {trace && (
                    <Section title={a('howTitle')} description={<>{a('asOf')}: <LocalizedDateDisplay value={trace.as_of} /></>} flush>
                        <div className="overflow-x-auto">
                            <table className={tableCls}>
                                <thead className={theadCls}><tr><th className={`${thCls} w-64`}>{a('step')}</th><th className={thCls}>{a('how')}</th><th className={`${thCls} w-32 text-right`}>{a('result')}</th></tr></thead>
                                <tbody className={tbodyCls}>
                                    {steps.map(([name, how, value], index) => (
                                        <tr key={name} className={index === steps.length - 1 ? 'font-semibold' : ''}>
                                            <td className={tdCls}>{index + 1}. {name}</td>
                                            <td className={`${tdCls} text-(--app-muted-foreground)`}>{how}</td>
                                            <td className={`${tdCls} text-right tabular-nums`}>{value}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Section>
                )}

                {trace && trace.objectives.length > 0 && (
                    <Section title={a('objectives')} flush>
                        <div className="overflow-x-auto">
                            <table className={tableCls}>
                                <thead className={theadCls}><tr><th className={thCls}>{a('objective')}</th><th className={`${thCls} w-44`}>{t('performance.directive.kindOfWork')}</th><th className={`${thCls} w-28 text-right`}>{a('weight')}</th><th className={`${thCls} w-28 text-right`}>{a('score')}</th></tr></thead>
                                <tbody className={tbodyCls}>
                                    {trace.objectives.map((o, index) => (
                                        <tr key={`${o.code}-${index}`}>
                                            <td className={tdCls}>{o.code ? `${o.code} · ` : ''}{(locale === 'am' ? o.title_am : o.title_en) ?? o.title_en ?? o.title_am}</td>
                                            <td className={tdCls}>{t(`performance.directive.categories.${o.kind}`)}</td>
                                            <td className={`${tdCls} text-right tabular-nums`}>{score(o.weight)}%</td>
                                            <td className={`${tdCls} text-right tabular-nums`}>{score(o.score)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Section>
                )}

                {lost.length > 0 && (
                    <Section title={a('lostTitle')} flush>
                        <div className="overflow-x-auto">
                            <table className={tableCls}>
                                <thead className={theadCls}><tr><th className={thCls}>{a('report')}</th><th className={`${thCls} w-40`}>{a('due')}</th><th className={`${thCls} w-40`}>{a('what')}</th><th className={`${thCls} w-28 text-right`}>{a('lost')}</th></tr></thead>
                                <tbody className={tbodyCls}>
                                    {lost.map((row) => (
                                        <tr key={`${row.report_type}-${row.period_no}`}>
                                            <td className={tdCls}>{reportName(t, row.report_type, row.period_no)}</td>
                                            <td className={tdCls}><LocalizedDateDisplay value={row.due_date} /></td>
                                            <td className={tdCls}>{row.missing ? a('notHandedIn') : fill(a('daysLate'), { days: row.days_late })}</td>
                                            <td className={`${tdCls} text-right tabular-nums`}>{score(row.deduction_points)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Section>
                )}

                {(can.edit || can.release || can.cancel) && (
                    <Section title={a('nextTitle')}>
                        <div className="flex flex-wrap gap-2">
                            {can.edit && <button type="button" className={secondaryBtn} onClick={() => post('performance.institution-assessments.refresh')}>{a('refresh')}</button>}
                            {can.edit && <button type="button" className={primaryBtn} disabled={assessment.final_score === null} onClick={() => ask('performance.institution-assessments.finalize', a('finalizeConfirm'))}>{a('finalize')}</button>}
                            {can.release && <button type="button" className={primaryBtn} onClick={() => ask('performance.institution-assessments.release', a('releaseConfirm'))}>{a('release')}</button>}
                        </div>
                        {can.cancel && (
                            <form onSubmit={sendCancel} className="mt-4 grid gap-3 border-t border-(--app-border) pt-4 sm:grid-cols-[1fr_auto] sm:items-end">
                                <Field label={a('cancelReason')} htmlFor="ia-cancel" help={a('cancelHelp')} error={cancel.errors.reason}>
                                    <input id="ia-cancel" className={inputCls} value={cancel.data.reason} onChange={(e) => cancel.setData('reason', e.target.value)} required />
                                </Field>
                                <button type="submit" className={dangerBtn} disabled={cancel.processing}>{a('cancel')}</button>
                            </form>
                        )}
                    </Section>
                )}

                {(complaints.length > 0 || can.complain) && (
                    <Section title={a('complaintsTitle')} description={fill(a('complaintHelp'), { days: formula.complaint_days })}>
                        <div className="space-y-4">
                            {complaints.map((c) => (
                                <div key={c.id} className="rounded-card border border-(--app-border) p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <StateBadge state={c.status} label={a(`complaintStatuses.${c.status}`)} />
                                        <span className={`text-xs ${c.overdue ? 'font-semibold text-red-700 dark:text-red-400' : 'text-(--app-muted-foreground)'}`}>
                                            {c.status === 'OPEN' ? <>{a('dueOn')}: <LocalizedDateDisplay value={c.decision_due_on} />{c.overdue ? ` · ${a('overdue')}` : ''}</> : <>{a('decidedOn')}: <LocalizedDateDisplay value={c.decided_at} /></>}
                                        </span>
                                    </div>
                                    <p className="mt-2 whitespace-pre-wrap text-sm">{c.reason}</p>
                                    <p className="mt-1 text-xs text-(--app-muted-foreground)">{c.filed_by ?? '—'} · <LocalizedDateDisplay value={c.filed_at} /></p>
                                    {c.decision_note && <p className="mt-3 whitespace-pre-wrap border-t border-(--app-border) pt-3 text-sm"><strong>{a('decision')}:</strong> {c.decision_note}{c.decided_by ? ` (${c.decided_by})` : ''}</p>}
                                    {c.status === 'OPEN' && can.decide && (
                                        <div className="mt-3 space-y-3 border-t border-(--app-border) pt-3">
                                            <Field label={a('decisionNote')} htmlFor={`ia-decision-${c.id}`} error={decision.errors.decision_note ?? (decision.errors as Record<string, string>).complaint}>
                                                <textarea id={`ia-decision-${c.id}`} rows={3} className={textareaCls} value={decision.data.decision_note} onChange={(e) => decision.setData('decision_note', e.target.value)} />
                                            </Field>
                                            <div className="flex flex-wrap gap-2">
                                                <button type="button" className={primaryBtn} disabled={decision.processing || decision.data.decision_note.trim() === ''} onClick={() => decide(c.id, true)}>{a('uphold')}</button>
                                                <button type="button" className={secondaryBtn} disabled={decision.processing || decision.data.decision_note.trim() === ''} onClick={() => decide(c.id, false)}>{a('reject')}</button>
                                            </div>
                                            <p className="text-xs text-(--app-muted-foreground)">{a('upholdHelp')}</p>
                                        </div>
                                    )}
                                </div>
                            ))}
                            {can.complain && (
                                <form onSubmit={sendComplaint} className="space-y-3">
                                    <Field label={a('complaintReason')} htmlFor="ia-complaint" error={complaint.errors.reason ?? (complaint.errors as Record<string, string>).complaint}>
                                        <textarea id="ia-complaint" rows={4} className={textareaCls} value={complaint.data.reason} onChange={(e) => complaint.setData('reason', e.target.value)} required />
                                    </Field>
                                    <button type="submit" className={primaryBtn} disabled={complaint.processing}>{a('complain')}</button>
                                </form>
                            )}
                        </div>
                    </Section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
