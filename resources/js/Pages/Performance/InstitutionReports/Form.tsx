import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice, reportName, type ReportType } from '@/Components/performance/directive';
import { contextLine, type Context } from '@/Components/performance/strategy';
import { Field, fill, inputCls, panelCls, primaryBtn, secondaryBtn, textareaCls } from '@/Components/performance/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Props = {
    slot: { report_type: ReportType; period_no: number; window_start: string; due_date: string; state: string; days_late: number; deduction_points: string };
    context: Context;
    rules: { penalty_per_day: number; max_days: number; missing: number };
};

/** One plain form, top to bottom: what was done, what stood in the way, what was done about it, who approved it. */
export default function InstitutionReportForm({ slot, context, rules }: Props) {
    const { t, locale } = useLocale();
    const r = (key: string) => t(`performance.directive.reports.${key}`);
    const list = route('performance.institution-reports.index', { cycle_id: context.cycle_id, organization_id: context.organization_id });
    const form = useForm<{
        cycle_id: string; organization_id: string; report_type: string; period_no: number;
        achievements: string; problems: string; solutions: string; approved_by_name: string; attachment: File | null;
    }>({
        cycle_id: context.cycle_id, organization_id: context.organization_id, report_type: slot.report_type, period_no: slot.period_no,
        achievements: '', problems: '', solutions: '', approved_by_name: '', attachment: null,
    });
    const errors = form.errors as Record<string, string | undefined>;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(route('performance.institution-reports.store'), { forceFormData: true });
    }

    const name = reportName(t, slot.report_type, slot.period_no);

    return (
        <AuthenticatedLayout header={<PageHeader title={name} description={contextLine(context, locale)}
            actions={<Link href={list} className={secondaryBtn}>{r('back')}</Link>} />}>
            <Head title={name} />
            <form onSubmit={submit} className="min-w-0 space-y-4">
                <Notice tone={slot.state === 'LATE' ? 'warn' : 'info'}>
                    {r('due')}: <strong><LocalizedDateDisplay value={slot.due_date} /></strong>
                    {slot.state === 'LATE'
                        ? <> · {fill(r('lateWarning'), { days: slot.days_late, points: Number(slot.deduction_points).toFixed(2), maxDays: rules.max_days })}</>
                        : <> · {r('onTime')}</>}
                </Notice>
                {errors.report && <Notice tone="warn">{errors.report}</Notice>}

                <div className={`${panelCls} space-y-4 p-5`}>
                    <Field label={r('achievements')} htmlFor="ir-achievements" help={r('achievementsHelp')} error={errors.achievements}>
                        <textarea id="ir-achievements" rows={8} className={textareaCls} value={form.data.achievements} onChange={(e) => form.setData('achievements', e.target.value)} required />
                    </Field>
                    <Field label={r('problems')} htmlFor="ir-problems" error={errors.problems}>
                        <textarea id="ir-problems" rows={4} className={textareaCls} value={form.data.problems} onChange={(e) => form.setData('problems', e.target.value)} />
                    </Field>
                    <Field label={r('solutions')} htmlFor="ir-solutions" error={errors.solutions}>
                        <textarea id="ir-solutions" rows={4} className={textareaCls} value={form.data.solutions} onChange={(e) => form.setData('solutions', e.target.value)} />
                    </Field>
                    <Field label={r('approvedBy')} htmlFor="ir-approved" help={r('approvedByHelp')} error={errors.approved_by_name}>
                        <input id="ir-approved" className={inputCls} maxLength={255} value={form.data.approved_by_name} onChange={(e) => form.setData('approved_by_name', e.target.value)} required />
                    </Field>
                    <Field label={r('attachment')} htmlFor="ir-attachment" help={r('attachmentHelp')} error={errors.attachment}>
                        <input id="ir-attachment" type="file" accept=".pdf,.doc,.docx,.xls,.xlsx" className={inputCls} onChange={(e) => form.setData('attachment', e.target.files?.[0] ?? null)} />
                    </Field>
                </div>

                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={list} className={secondaryBtn}>{r('cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{r('send')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
