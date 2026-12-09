import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, FieldError, cardCls, inputCls, labelCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useHrAudit,
    type Bilingual, type EngagementRow, type EngagementType,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    hrAuditEngagement: (EngagementRow & { plan_id: string | null; special_reason: string | null }) | null;
    hrAuditOrganizations: Array<Bilingual & { id: string }>;
    hrAuditPlans: Array<{ id: string; fiscal_year: number; title: string }>;
    hrAuditAreas: string[];
}

const TYPES: EngagementType[] = ['regular', 'special', 'follow_up'];
const FIELDS = ['plan_id', 'organization_id', 'type', 'title', 'areas', 'period_from', 'period_to', 'planned_start', 'planned_end', 'special_reason'];

export default function EngagementForm({ hrAuditEngagement: engagement, hrAuditOrganizations: organizations, hrAuditPlans: plans, hrAuditAreas: areas }: Props): JSX.Element {
    const { ha, name } = useHrAudit();
    const form = useForm({
        plan_id: engagement?.plan_id ?? '',
        organization_id: engagement?.organization?.id ?? '',
        type: (engagement?.type ?? 'regular') as EngagementType,
        title: engagement?.title ?? '',
        areas: engagement?.areas ?? [],
        period_from: engagement?.period_from ?? '',
        period_to: engagement?.period_to ?? '',
        planned_start: engagement?.planned_start ?? '',
        planned_end: engagement?.planned_end ?? '',
        special_reason: engagement?.special_reason ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const special = form.data.type === 'special';
    const title = ha(engagement ? 'engagements.editTitle' : 'engagements.addTitle');
    const back = engagement ? route('hr-audit.engagements.show', engagement.id) : route('hr-audit.engagements.index');
    const areasError = errors.areas ?? Object.entries(errors).find(([key]) => key.startsWith('areas.'))?.[1];
    const toggleArea = (area: string, on: boolean) => form.setData('areas', areas.filter((a) => (a === area ? on : form.data.areas.includes(a))));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, plan_id: data.type === 'special' ? null : data.plan_id || null, special_reason: data.type === 'special' ? data.special_reason : null }));
        if (engagement) form.put(route('hr-audit.engagements.update', engagement.id));
        else form.post(route('hr-audit.engagements.store'));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={ha('engagements.formHelp')} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-4 pb-4" noValidate>
                <ActionErrors except={FIELDS} />

                <section className={cx(cardCls, 'space-y-4')}>
                    <h2 className={sectionTitleCls}>{ha('engagements.whatTitle')}</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={ha('common.institution')} htmlFor="ha-eng-org" error={errors.organization_id} help={ha('engagements.institutionHelp')}>
                            <select id="ha-eng-org" className={inputCls} required value={form.data.organization_id} onChange={(e) => form.setData('organization_id', e.target.value)}>
                                <option value="">{ha('common.choose')}</option>
                                {organizations.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                            </select>
                        </Field>
                        <Field label={ha('engagements.type')} htmlFor="ha-eng-type" error={errors.type} help={ha(`engagements.typeHelp.${form.data.type}`)}>
                            <select id="ha-eng-type" className={inputCls} required value={form.data.type} onChange={(e) => form.setData('type', e.target.value as EngagementType)}>
                                {TYPES.map((type) => <option key={type} value={type}>{ha(`engagementType.${type}`)}</option>)}
                            </select>
                        </Field>
                    </div>
                    <Field label={ha('engagements.auditTitle')} htmlFor="ha-eng-title" error={errors.title}>
                        <input id="ha-eng-title" className={inputCls} maxLength={200} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </Field>
                    {special ? (
                        <Field label={ha('engagements.specialReason')} htmlFor="ha-eng-reason" error={errors.special_reason} help={ha('engagements.specialReasonHelp')}>
                            <textarea id="ha-eng-reason" className={textareaCls} rows={3} maxLength={5000} required value={form.data.special_reason} onChange={(e) => form.setData('special_reason', e.target.value)} />
                        </Field>
                    ) : (
                        <Field label={ha('engagements.plan')} htmlFor="ha-eng-plan" error={errors.plan_id} help={plans.length === 0 ? ha('engagements.noApprovedPlan') : ha('engagements.planHelp')}>
                            <select id="ha-eng-plan" className={inputCls} required value={form.data.plan_id} onChange={(e) => form.setData('plan_id', e.target.value)}>
                                <option value="">{ha('common.choose')}</option>
                                {plans.map((plan) => <option key={plan.id} value={plan.id}>{plan.fiscal_year} — {plan.title}</option>)}
                            </select>
                        </Field>
                    )}
                </section>

                <section className={cx(cardCls, 'space-y-3')}>
                    <h2 className={sectionTitleCls}>{ha('engagements.areasTitle')}</h2>
                    <p className={mutedCls}>{ha('engagements.areasHelp')}</p>
                    <fieldset>
                        <legend className="sr-only">{ha('engagements.areasTitle')}</legend>
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {areas.map((area) => (
                                <label key={area} className="flex items-center gap-2 text-sm text-(--app-foreground)">
                                    <input type="checkbox" className="h-4 w-4" checked={form.data.areas.includes(area)} onChange={(e) => toggleArea(area, e.target.checked)} />
                                    {ha(`areas.${area}`)}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <FieldError message={areasError} />
                </section>

                <section className={cx(cardCls, 'space-y-4')}>
                    <h2 className={sectionTitleCls}>{ha('engagements.datesTitle')}</h2>
                    <div>
                        <span className={labelCls}>{ha('engagements.period')}</span>
                        <p className={cx(mutedCls, 'mb-2 text-xs')}>{ha('engagements.periodHelp')}</p>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label={ha('common.from')} htmlFor="ha-eng-pf" error={errors.period_from}>
                                <LocalizedDatePicker id="ha-eng-pf" value={form.data.period_from} onChange={(value: string) => form.setData('period_from', value)} />
                            </Field>
                            <Field label={ha('common.to')} htmlFor="ha-eng-pt" error={errors.period_to}>
                                <LocalizedDatePicker id="ha-eng-pt" value={form.data.period_to} onChange={(value: string) => form.setData('period_to', value)} />
                            </Field>
                        </div>
                    </div>
                    <div>
                        <span className={labelCls}>{ha('engagements.plannedDates')}</span>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label={ha('engagements.plannedStart')} htmlFor="ha-eng-ps" error={errors.planned_start}>
                                <LocalizedDatePicker id="ha-eng-ps" value={form.data.planned_start} onChange={(value: string) => form.setData('planned_start', value)} />
                            </Field>
                            <Field label={ha('engagements.plannedEnd')} htmlFor="ha-eng-pe" error={errors.planned_end}>
                                <LocalizedDatePicker id="ha-eng-pe" value={form.data.planned_end} onChange={(value: string) => form.setData('planned_end', value)} />
                            </Field>
                        </div>
                    </div>
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{ha('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{ha('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
