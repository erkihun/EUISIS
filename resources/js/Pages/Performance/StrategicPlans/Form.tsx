import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { Notice } from '@/Components/performance/directive';
import type { Named } from '@/Components/performance/strategy';
import { Field, inputCls, nameOf, panelCls, primaryBtn, secondaryBtn, textareaCls } from '@/Components/performance/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Plan = { id: string; title: string; start_date: string; end_date: string; parent_plan_id: string | null; approved_on: string | null; approval_reference: string | null; description?: string | null };
type Props = { plan: Plan | null; plan_type: 'LONG_TERM' | 'MEDIUM_TERM'; organization: Named; parents: Plan[] };

export default function StrategicPlanForm({ plan, plan_type, organization, parents }: Props) {
    const { t, locale } = useLocale();
    const p = (key: string) => t(`performance.directive.plans.${key}`);
    const list = route('performance.strategic-plans.index', { organization_id: organization.id });
    const form = useForm({
        organization_id: organization.id, plan_type,
        parent_plan_id: plan?.parent_plan_id ?? '', title: plan?.title ?? '', description: plan?.description ?? '',
        start_date: plan?.start_date ?? '', end_date: plan?.end_date ?? '', approved_on: plan?.approved_on ?? '', approval_reference: plan?.approval_reference ?? '',
    });
    const medium = plan_type === 'MEDIUM_TERM';
    const title = `${plan ? p('formEdit') : p('formNew')}: ${p(`types.${plan_type}`)}`;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({ ...data, parent_plan_id: data.parent_plan_id || null, approved_on: data.approved_on || null }));
        if (plan) form.put(route('performance.strategic-plans.update', plan.id));
        else form.post(route('performance.strategic-plans.store'));
    }

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={nameOf(organization, locale)}
            actions={<Link href={list} className={secondaryBtn}>{p('back')}</Link>} />}>
            <Head title={title} />
            <form onSubmit={submit} className="min-w-0 space-y-4">
                <Notice>{p(medium ? 'mediumHelp' : 'longHelp')}</Notice>
                <div className={`${panelCls} space-y-4 p-5`}>
                    <Field label={p('planTitle')} htmlFor="sp-title" error={form.errors.title}>
                        <input id="sp-title" className={inputCls} maxLength={500} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
                    </Field>
                    {medium && (
                        <Field label={p('comesFrom')} htmlFor="sp-parent" help={p('parentHelp')} error={form.errors.parent_plan_id}>
                            <select id="sp-parent" className={inputCls} value={form.data.parent_plan_id} onChange={(e) => form.setData('parent_plan_id', e.target.value)}>
                                <option value="">{p('noParent')}</option>
                                {parents.map((parent) => <option key={parent.id} value={parent.id}>{parent.title}</option>)}
                            </select>
                        </Field>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={p('from')} error={form.errors.start_date}><LocalizedDatePicker value={form.data.start_date} onChange={(v) => form.setData('start_date', v)} /></Field>
                        <Field label={p('to')} error={form.errors.end_date}><LocalizedDatePicker value={form.data.end_date} onChange={(v) => form.setData('end_date', v)} /></Field>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={p('approvedOn')} error={form.errors.approved_on}><LocalizedDatePicker value={form.data.approved_on} onChange={(v) => form.setData('approved_on', v)} /></Field>
                        <Field label={p('reference')} htmlFor="sp-reference" error={form.errors.approval_reference}>
                            <input id="sp-reference" className={inputCls} maxLength={255} value={form.data.approval_reference} onChange={(e) => form.setData('approval_reference', e.target.value)} />
                        </Field>
                    </div>
                    <Field label={p('description')} htmlFor="sp-description" error={form.errors.description}>
                        <textarea id="sp-description" rows={4} className={textareaCls} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </Field>
                </div>
                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={list} className={secondaryBtn}>{p('cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{p('save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
