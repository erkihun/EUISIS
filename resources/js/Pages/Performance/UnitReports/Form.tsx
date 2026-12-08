import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice } from '@/Components/performance/directive';
import { contextLine, type Context, type Named } from '@/Components/performance/strategy';
import { Field, fill, nameOf, panelCls, primaryBtn, secondaryBtn, textareaCls } from '@/Components/performance/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Props = {
    slot: { period_no: number; window_start: string; due_date: string; state: string; days_late: number };
    unit: Named;
    previous: { achievements: string; problems: string | null; solutions: string | null; review_note: string | null } | null;
    context: Context;
};

/** One plain form, top to bottom: what the unit did this month, what stood in the way, what was done about it. */
export default function UnitReportForm({ slot, unit, previous, context }: Props) {
    const { t, locale } = useLocale();
    const u = (key: string) => t(`performance.directive.unitReports.${key}`);
    const list = route('performance.unit-reports.index', { cycle_id: context.cycle_id, organization_id: context.organization_id, month: slot.period_no });
    const form = useForm({
        cycle_id: context.cycle_id, organization_id: context.organization_id, unit_id: unit.id, period_no: slot.period_no,
        achievements: previous?.achievements ?? '', problems: previous?.problems ?? '', solutions: previous?.solutions ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const title = `${nameOf(unit, locale)}: ${fill(u('reportOf'), { month: t(`performance.directive.months.${slot.period_no}`) })}`;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(route('performance.unit-reports.store'));
    }

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={contextLine(context, locale)}
            actions={<Link href={list} className={secondaryBtn}>{u('back')}</Link>} />}>
            <Head title={title} />
            <form onSubmit={submit} className="min-w-0 space-y-4">
                <Notice tone={slot.days_late > 0 ? 'warn' : 'info'}>
                    {u('due')}: <strong><LocalizedDateDisplay value={slot.due_date} /></strong>
                    {' · '}{slot.days_late > 0 ? fill(u('lateNote'), { days: slot.days_late }) : u('onTime')}
                </Notice>
                {previous?.review_note && <Notice tone="warn">{u('returnedNote')}: {previous.review_note}</Notice>}
                {errors.report && <Notice tone="warn">{errors.report}</Notice>}

                <div className={`${panelCls} space-y-4 p-5`}>
                    <Field label={u('achievements')} htmlFor="ur-achievements" help={u('achievementsHelp')} error={errors.achievements}>
                        <textarea id="ur-achievements" rows={8} className={textareaCls} value={form.data.achievements} onChange={(e) => form.setData('achievements', e.target.value)} required />
                    </Field>
                    <Field label={u('problems')} htmlFor="ur-problems" error={errors.problems}>
                        <textarea id="ur-problems" rows={4} className={textareaCls} value={form.data.problems} onChange={(e) => form.setData('problems', e.target.value)} />
                    </Field>
                    <Field label={u('solutions')} htmlFor="ur-solutions" error={errors.solutions}>
                        <textarea id="ur-solutions" rows={4} className={textareaCls} value={form.data.solutions} onChange={(e) => form.setData('solutions', e.target.value)} />
                    </Field>
                </div>

                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={list} className={secondaryBtn}>{u('cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{u('send')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
