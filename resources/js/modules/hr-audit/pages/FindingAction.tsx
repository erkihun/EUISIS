import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Fact, Field, FieldError, FilesField, FindingHeader, Notice, cardCls, filesError, inputCls, labelCls, mutedCls, primaryBtn, secondaryBtn, textareaCls, useHrAudit,
    type Finding,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

type Action = 'issue' | 'respond' | 'review' | 'implement' | 'verify' | 'withdraw';

interface Props {
    hrAuditAction: Action;
    hrAuditFinding: Finding;
    hrAuditToday: string;
    hrAuditDefaultDueOn: string;
    hrAuditUpload: { max_mb: number; max_files: number };
}

const FIELDS = ['response_due_on', 'response_decision', 'response_text', 'action_plan', 'action_owner', 'action_due_on', 'outcome', 'note', 'files'];

export default function FindingAction({ hrAuditAction: action, hrAuditFinding: finding, hrAuditToday: today, hrAuditDefaultDueOn: defaultDue, hrAuditUpload: upload }: Props): JSX.Element {
    const { ha, date } = useHrAudit();
    const form = useForm<{
        response_due_on: string; response_decision: string; response_text: string; action_plan: string; action_owner: string; action_due_on: string;
        outcome: string; note: string; files: File[];
    }>({
        response_due_on: finding.response_due_on && finding.response_due_on >= today ? finding.response_due_on : defaultDue,
        response_decision: '',
        response_text: '',
        action_plan: '',
        action_owner: '',
        action_due_on: '',
        outcome: '',
        note: '',
        files: [],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const title = ha(`findingAction.${action}.title`);
    const back = route('hr-audit.findings.show', finding.id);
    const accepted = form.data.response_decision === 'accepted';
    const outcomes: string[] = action === 'review' ? ['accept', 'return', 'withdraw'] : action === 'verify' ? ['confirm', 'return'] : [];
    const noteRequired = action === 'withdraw' || action === 'implement' || form.data.outcome === 'return' || form.data.outcome === 'withdraw';
    const withFiles = action === 'respond' || action === 'implement';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            if (action === 'issue') return { response_due_on: data.response_due_on };
            if (action === 'respond') {
                return {
                    response_decision: data.response_decision, response_text: data.response_text, files: data.files,
                    action_plan: accepted ? data.action_plan : null, action_owner: accepted ? data.action_owner : null, action_due_on: accepted ? data.action_due_on : null,
                };
            }
            if (action === 'review') return { outcome: data.outcome, note: data.note };
            if (action === 'implement') return { note: data.note, files: data.files };
            if (action === 'verify') return { outcome: data.outcome, note: data.note, action_due_on: data.outcome === 'return' ? data.action_due_on : null };

            return { note: data.note };
        });
        form.post(route(`hr-audit.findings.${action}`, finding.id), { forceFormData: withFiles });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <FindingHeader finding={finding} />
                <ActionErrors except={FIELDS} />

                {(action === 'respond' || action === 'review' || action === 'verify' || action === 'implement') && (
                    <section className={cardCls}>
                        <dl className="space-y-4">
                            <Fact label={ha('findingForm.condition')}>{finding.condition}</Fact>
                            <Fact label={ha('findingForm.recommendation')}>{finding.recommendation}</Fact>
                            {action === 'respond' && finding.review_note && <Fact label={ha('finding.reviewNote')}>{finding.review_note}</Fact>}
                            {action === 'review' && (
                                <>
                                    <Fact label={ha('finding.decision')}>{finding.response_decision ? ha(`responseDecision.${finding.response_decision}`) : '—'}</Fact>
                                    <Fact label={ha('finding.responseText')}>{finding.response_text ?? '—'}</Fact>
                                    {finding.action_plan && <Fact label={ha('finding.actionPlan')}>{finding.action_plan}</Fact>}
                                    {finding.action_owner && <Fact label={ha('finding.actionOwner')}>{finding.action_owner}</Fact>}
                                    {finding.action_due_on && <Fact label={ha('finding.actionDueOn')}>{date(finding.action_due_on)}</Fact>}
                                </>
                            )}
                            {(action === 'implement' || action === 'verify') && finding.action_plan && <Fact label={ha('finding.actionPlan')}>{finding.action_plan}</Fact>}
                            {action === 'implement' && finding.review_note && <Fact label={ha('finding.reviewNote')}>{finding.review_note}</Fact>}
                            {action === 'verify' && <Fact label={ha('finding.implementationNote')}>{finding.implementation_note ?? '—'}</Fact>}
                        </dl>
                    </section>
                )}

                <section className={cx(cardCls, 'space-y-4')}>
                    <p className={mutedCls}>{ha(`findingAction.${action}.help`)}</p>

                    {action === 'issue' && (
                        <Field label={ha('finding.responseDueOn')} htmlFor="ha-fa-due" error={errors.response_due_on} className="sm:max-w-xs">
                            <LocalizedDatePicker id="ha-fa-due" value={form.data.response_due_on} min={today} onChange={(value: string) => form.setData('response_due_on', value)} />
                        </Field>
                    )}

                    {action === 'respond' && (
                        <>
                            <fieldset>
                                <legend className={labelCls}>{ha('finding.decision')}</legend>
                                <div className="flex flex-wrap gap-4">
                                    {(['accepted', 'disputed'] as const).map((decision) => (
                                        <label key={decision} className="flex items-center gap-2 text-sm text-(--app-foreground)">
                                            <input type="radio" name="ha-fa-decision" className="h-4 w-4" checked={form.data.response_decision === decision} onChange={() => form.setData('response_decision', decision)} />
                                            {ha(`responseDecision.${decision}`)}
                                        </label>
                                    ))}
                                </div>
                                <FieldError message={errors.response_decision} />
                            </fieldset>
                            {form.data.response_decision === 'disputed' && <Notice tone="warning">{ha('findingAction.respond.disputeHelp')}</Notice>}
                            <Field label={ha('finding.responseText')} htmlFor="ha-fa-response" error={errors.response_text}>
                                <textarea id="ha-fa-response" className={textareaCls} rows={5} maxLength={5000} required value={form.data.response_text} onChange={(e) => form.setData('response_text', e.target.value)} />
                            </Field>
                            {accepted && (
                                <>
                                    <Field label={ha('finding.actionPlan')} htmlFor="ha-fa-plan" error={errors.action_plan} help={ha('findingAction.respond.planHelp')}>
                                        <textarea id="ha-fa-plan" className={textareaCls} rows={4} maxLength={5000} required value={form.data.action_plan} onChange={(e) => form.setData('action_plan', e.target.value)} />
                                    </Field>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field label={ha('finding.actionOwner')} htmlFor="ha-fa-owner" error={errors.action_owner} help={ha('findingAction.respond.ownerHelp')}>
                                            <input id="ha-fa-owner" className={inputCls} maxLength={200} required value={form.data.action_owner} onChange={(e) => form.setData('action_owner', e.target.value)} />
                                        </Field>
                                        <Field label={ha('finding.actionDueOn')} htmlFor="ha-fa-action-due" error={errors.action_due_on}>
                                            <LocalizedDatePicker id="ha-fa-action-due" value={form.data.action_due_on} min={today} onChange={(value: string) => form.setData('action_due_on', value)} />
                                        </Field>
                                    </div>
                                </>
                            )}
                        </>
                    )}

                    {outcomes.length > 0 && (
                        <fieldset>
                            <legend className={labelCls}>{ha('findingAction.outcome')}</legend>
                            <div className="space-y-2">
                                {outcomes.map((outcome) => (
                                    <label key={outcome} className="flex items-start gap-2 text-sm text-(--app-foreground)">
                                        <input type="radio" name="ha-fa-outcome" className="mt-0.5 h-4 w-4" checked={form.data.outcome === outcome}
                                            disabled={action === 'review' && outcome === 'accept' && finding.response_decision !== 'accepted'}
                                            onChange={() => form.setData('outcome', outcome)} />
                                        <span>
                                            <span className="font-medium">{ha(`findingAction.${action}.outcomes.${outcome}`)}</span>
                                            <span className={cx(mutedCls, 'block text-xs')}>{ha(`findingAction.${action}.outcomeHelp.${outcome}`)}</span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                            <FieldError message={errors.outcome} />
                        </fieldset>
                    )}

                    {action === 'verify' && form.data.outcome === 'return' && (
                        <Field label={ha('findingAction.verify.newDueOn')} htmlFor="ha-fa-new-due" error={errors.action_due_on} className="sm:max-w-xs">
                            <LocalizedDatePicker id="ha-fa-new-due" value={form.data.action_due_on} min={today} onChange={(value: string) => form.setData('action_due_on', value)} />
                        </Field>
                    )}

                    {(action === 'review' || action === 'verify' || action === 'implement' || action === 'withdraw') && (
                        <Field label={ha(`findingAction.${action}.note`)} htmlFor="ha-fa-note" error={errors.note} help={noteRequired ? ha('findingAction.noteRequired') : undefined}>
                            <textarea id="ha-fa-note" className={textareaCls} rows={4} maxLength={5000} required={noteRequired} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        </Field>
                    )}

                    {withFiles && (
                        <>
                            <FilesField id="ha-fa-files" files={form.data.files} onChange={(files) => form.setData('files', files)} error={filesError(errors)} limits={upload} />
                            {form.progress && <p className={mutedCls} role="status">{ha('files.uploading', { percent: form.progress.percentage ?? 0 })}</p>}
                        </>
                    )}
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{ha('common.back')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{ha(`findingAction.${action}.submit`)}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
