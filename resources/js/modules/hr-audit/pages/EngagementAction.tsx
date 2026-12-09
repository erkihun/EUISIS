import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, EngagementHeader, Field, FieldError, Notice, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, textareaCls, useHrAudit, type Engagement,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

type Action = 'team' | 'start' | 'report' | 'close' | 'cancel';

interface Props {
    hrAuditAction: Action;
    hrAuditEngagement: Engagement;
    hrAuditStaff: Array<{ id: number; name: string }>;
    hrAuditReadiness: { checks_pending?: number; samples_pending?: number; drafts?: number; default_due_on?: string; findings_open?: number } | null;
    hrAuditToday: string;
}

const FIELDS = ['members', 'lead_id', 'notice_reference', 'notified_on', 'summary', 'response_due_on', 'note', 'reason'];

export default function EngagementAction({ hrAuditAction: action, hrAuditEngagement: engagement, hrAuditStaff: staff, hrAuditReadiness: readiness, hrAuditToday: today }: Props): JSX.Element {
    const { ha } = useHrAudit();
    const form = useForm({
        members: engagement.members.map((member) => member.user_id),
        lead_id: engagement.members.find((member) => member.is_lead)?.user_id ?? 0,
        notice_reference: engagement.notice_reference ?? '',
        notified_on: engagement.notified_on ?? '',
        summary: '',
        response_due_on: readiness?.default_due_on ?? '',
        note: '',
        reason: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const title = ha(`action.${action}.title`);
    const back = route('hr-audit.engagements.show', engagement.id);
    const membersError = errors.members ?? Object.entries(errors).find(([key]) => key.startsWith('members.'))?.[1];
    const reportBlocked = action === 'report' && ((readiness?.checks_pending ?? 0) > 0 || (readiness?.samples_pending ?? 0) > 0);
    const closeBlocked = action === 'close' && (readiness?.findings_open ?? 0) > 0;

    const toggleMember = (id: number, on: boolean) => {
        const members = on ? [...form.data.members, id] : form.data.members.filter((member) => member !== id);
        form.setData((data) => ({ ...data, members, lead_id: members.includes(data.lead_id) ? data.lead_id : 0 }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const routes: Record<Action, string> = {
            team: route('hr-audit.engagements.team', engagement.id),
            start: route('hr-audit.engagements.start', engagement.id),
            report: route('hr-audit.engagements.report.store', engagement.id),
            close: route('hr-audit.engagements.close', engagement.id),
            cancel: route('hr-audit.engagements.cancel', engagement.id),
        };
        form.transform((data) => {
            if (action === 'team') return { members: data.members, lead_id: data.lead_id };
            if (action === 'start') return { notice_reference: data.notice_reference, notified_on: data.notified_on };
            if (action === 'report') return { summary: data.summary, response_due_on: data.response_due_on };
            if (action === 'close') return { note: data.note };

            return { reason: data.reason };
        });
        form.post(routes[action]);
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <EngagementHeader engagement={engagement} />
                <ActionErrors except={FIELDS} />
                <section className={cx(cardCls, 'space-y-4')}>
                    <p className={mutedCls}>{ha(`action.${action}.help`)}</p>

                    {action === 'team' && (
                        staff.length === 0 ? <Notice tone="warning">{ha('action.team.noStaff')}</Notice> : (
                            <>
                                <fieldset>
                                    <legend className="mb-2 block text-xs font-medium text-(--app-muted-foreground)">{ha('action.team.members')}</legend>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b border-(--app-border) text-start text-xs text-(--app-muted-foreground)">
                                                    <th scope="col" className="py-2 pe-3 text-start font-medium">{ha('action.team.onTeam')}</th>
                                                    <th scope="col" className="py-2 pe-3 text-start font-medium">{ha('action.team.auditor')}</th>
                                                    <th scope="col" className="py-2 text-start font-medium">{ha('action.team.lead')}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {staff.map((person) => {
                                                    const on = form.data.members.includes(person.id);

                                                    return (
                                                        <tr key={person.id} className="border-b border-(--app-border) last:border-0">
                                                            <td className="py-2 pe-3">
                                                                <input id={`ha-member-${person.id}`} type="checkbox" className="h-4 w-4" checked={on} onChange={(e) => toggleMember(person.id, e.target.checked)} />
                                                            </td>
                                                            <td className="py-2 pe-3"><label htmlFor={`ha-member-${person.id}`} className="text-(--app-foreground)">{person.name}</label></td>
                                                            <td className="py-2">
                                                                <input type="radio" name="ha-lead" className="h-4 w-4" disabled={!on} checked={form.data.lead_id === person.id}
                                                                    aria-label={ha('action.team.leadOf', { name: person.name })} onChange={() => form.setData('lead_id', person.id)} />
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                </fieldset>
                                <FieldError message={membersError} />
                                <FieldError message={errors.lead_id} />
                            </>
                        )
                    )}

                    {action === 'start' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label={ha('show.noticeReference')} htmlFor="ha-notice" error={errors.notice_reference} help={ha('action.start.noticeHelp')}>
                                <input id="ha-notice" className={inputCls} maxLength={100} required value={form.data.notice_reference} onChange={(e) => form.setData('notice_reference', e.target.value)} />
                            </Field>
                            <Field label={ha('show.notifiedOn')} htmlFor="ha-notified" error={errors.notified_on}>
                                <LocalizedDatePicker id="ha-notified" value={form.data.notified_on} max={today} onChange={(value: string) => form.setData('notified_on', value)} />
                            </Field>
                        </div>
                    )}

                    {action === 'report' && readiness && (
                        <>
                            {(readiness.checks_pending ?? 0) > 0 && <Notice tone="danger" role="alert">{ha('action.report.checksPending', { count: readiness.checks_pending ?? 0 })}</Notice>}
                            {(readiness.samples_pending ?? 0) > 0 && <Notice tone="danger" role="alert">{ha('action.report.samplesPending', { count: readiness.samples_pending ?? 0 })}</Notice>}
                            <Notice>{ha('action.report.drafts', { count: readiness.drafts ?? 0 })}</Notice>
                            <Field label={ha('show.summary')} htmlFor="ha-summary" error={errors.summary} help={ha('action.report.summaryHelp')}>
                                <textarea id="ha-summary" className={textareaCls} rows={8} maxLength={10000} required value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                            </Field>
                            <Field label={ha('show.responseDueOn')} htmlFor="ha-due" error={errors.response_due_on} help={ha('action.report.dueHelp')} className="sm:max-w-xs">
                                <LocalizedDatePicker id="ha-due" value={form.data.response_due_on} min={today} onChange={(value: string) => form.setData('response_due_on', value)} />
                            </Field>
                        </>
                    )}

                    {action === 'close' && (
                        <>
                            {closeBlocked && <Notice tone="danger" role="alert">{ha('action.close.findingsOpen', { count: readiness?.findings_open ?? 0 })}</Notice>}
                            <Field label={ha('show.closureNote')} htmlFor="ha-close-note" error={errors.note}>
                                <textarea id="ha-close-note" className={textareaCls} rows={4} maxLength={5000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                            </Field>
                        </>
                    )}

                    {action === 'cancel' && (
                        <Field label={ha('action.cancel.reason')} htmlFor="ha-cancel-reason" error={errors.reason}>
                            <textarea id="ha-cancel-reason" className={textareaCls} rows={4} maxLength={5000} required value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                        </Field>
                    )}
                </section>
                <div className="flex justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{ha('common.back')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing || reportBlocked || closeBlocked || (action === 'team' && staff.length === 0)}>
                        {ha(`action.${action}.submit`)}
                    </button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
