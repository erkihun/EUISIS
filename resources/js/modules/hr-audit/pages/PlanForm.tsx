import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, cardCls, inputCls, primaryBtn, secondaryBtn, textareaCls, useHrAudit } from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    hrAuditPlan: { id: string; fiscal_year: number; title: string; note: string | null } | null;
}

export default function PlanForm({ hrAuditPlan: plan }: Props): JSX.Element {
    const { ha } = useHrAudit();
    const form = useForm({ fiscal_year: plan ? String(plan.fiscal_year) : '', title: plan?.title ?? '', note: plan?.note ?? '' });
    const title = ha(plan ? 'plans.editTitle' : 'plans.addTitle');
    const back = route('hr-audit.plans.index');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (plan) form.put(route('hr-audit.plans.update', plan.id));
        else form.post(route('hr-audit.plans.store'));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={ha('plans.formHelp')} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <ActionErrors except={['fiscal_year', 'title', 'note']} />
                <section className={cx(cardCls, 'space-y-4')}>
                    <div className="grid gap-4 sm:grid-cols-[10rem_minmax(0,1fr)]">
                        <Field label={ha('plans.year')} htmlFor="ha-plan-year" error={form.errors.fiscal_year} help={ha('plans.yearHelp')}>
                            <input id="ha-plan-year" type="number" min={2000} max={2100} className={inputCls} required value={form.data.fiscal_year}
                                onChange={(e) => form.setData('fiscal_year', e.target.value)} />
                        </Field>
                        <Field label={ha('plans.planTitle')} htmlFor="ha-plan-title" error={form.errors.title}>
                            <input id="ha-plan-title" className={inputCls} maxLength={200} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        </Field>
                    </div>
                    <Field label={ha('plans.note')} htmlFor="ha-plan-note" error={form.errors.note} help={ha('plans.noteHelp')}>
                        <textarea id="ha-plan-note" className={textareaCls} rows={5} maxLength={5000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    </Field>
                </section>
                <div className="flex justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{ha('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{ha('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
