import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, EngagementHeader, Field, FilesField, Notice, SEVERITIES, cardCls, filesError, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useHrAudit,
    type EngagementRow, type Finding, type Observation, type Severity,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    hrAuditEngagement: EngagementRow;
    hrAuditFinding: Finding | null;
    hrAuditPreset: { observation: Observation | null; check_id: string | null; area: string | null; severity: Severity | null; employee_id: string | null } | null;
    hrAuditAreas: string[];
    hrAuditChecks: Array<{ id: string; code: string; area: string; text_en: string; text_am: string }>;
    hrAuditEmployees: Array<{ id: string; employee_number: string | null; name: string | null }>;
    hrAuditUpload: { max_mb: number; max_files: number };
}

const FIELDS = ['area', 'severity', 'title', 'condition', 'criteria', 'cause', 'effect', 'recommendation', 'employee_id', 'check_id', 'files'];

export default function FindingForm({ hrAuditEngagement: engagement, hrAuditFinding: finding, hrAuditPreset: preset, hrAuditAreas: areas, hrAuditChecks: checks, hrAuditEmployees: employees, hrAuditUpload: upload }: Props): JSX.Element {
    const { ha, text, person } = useHrAudit();
    const observation = preset?.observation ?? null;
    const form = useForm<{
        area: string; severity: string; title: string; condition: string; criteria: string; cause: string; effect: string; recommendation: string;
        employee_id: string; check_id: string; observation_id: string; files: File[];
    }>({
        area: finding?.area ?? preset?.area ?? (engagement.areas[0] ?? ''),
        severity: finding?.severity ?? preset?.severity ?? 'medium',
        title: finding?.title ?? (observation ? ha(`rules.${observation.rule_code}.title`) : ''),
        condition: finding?.condition ?? '',
        criteria: finding?.criteria ?? '',
        cause: finding?.cause ?? '',
        effect: finding?.effect ?? '',
        recommendation: finding?.recommendation ?? '',
        employee_id: finding?.employee_id ?? preset?.employee_id ?? '',
        check_id: finding?.source?.check_id ?? preset?.check_id ?? '',
        observation_id: observation?.id ?? '',
        files: [],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const title = ha(finding ? 'findingForm.editTitle' : 'findingForm.addTitle');
    const back = finding ? route('hr-audit.findings.show', finding.id) : route('hr-audit.engagements.show', engagement.id);
    // A finding raised from what an automatic check noticed keeps that source and that employee.
    const fromObservation = observation !== null || Boolean(finding && finding.source?.code && !finding.source.check_id);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, employee_id: data.employee_id || null, check_id: fromObservation ? null : data.check_id || null, observation_id: data.observation_id || null }));
        form.post(finding ? route('hr-audit.findings.update', finding.id) : route('hr-audit.findings.store', engagement.id), { forceFormData: true });
    };

    const long = (key: 'condition' | 'criteria' | 'cause' | 'effect' | 'recommendation', required: boolean, rows = 3): JSX.Element => (
        <Field label={ha(`findingForm.${key}`)} htmlFor={`ha-finding-${key}`} error={errors[key]} help={ha(`findingForm.${key}Help`)}>
            <textarea id={`ha-finding-${key}`} className={textareaCls} rows={rows} maxLength={5000} required={required} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
        </Field>
    );

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={ha('findingForm.help')} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-4 pb-4" noValidate>
                <EngagementHeader engagement={engagement} />
                <ActionErrors except={FIELDS} />
                {observation && (
                    <Notice>
                        {ha('findingForm.fromObservation', { rule: ha(`rules.${observation.rule_code}.title`) })}
                        {observation.employee && ` ${observation.employee.employee_number ?? ''} ${person(observation.employee)}`}
                    </Notice>
                )}

                <section className={cx(cardCls, 'space-y-4')}>
                    <h2 className={sectionTitleCls}>{ha('findingForm.whatTitle')}</h2>
                    <Field label={ha('findingForm.title')} htmlFor="ha-finding-title" error={errors.title}>
                        <input id="ha-finding-title" className={inputCls} maxLength={200} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={ha('findings.area')} htmlFor="ha-finding-area" error={errors.area}>
                            <select id="ha-finding-area" className={inputCls} required value={form.data.area} onChange={(e) => form.setData('area', e.target.value)}>
                                <option value="">{ha('common.choose')}</option>
                                {areas.map((area) => <option key={area} value={area}>{ha(`areas.${area}`)}</option>)}
                            </select>
                        </Field>
                        <Field label={ha('findings.severity')} htmlFor="ha-finding-severity" error={errors.severity} help={ha(`severityHelp.${form.data.severity}`)}>
                            <select id="ha-finding-severity" className={inputCls} required value={form.data.severity} onChange={(e) => form.setData('severity', e.target.value)}>
                                {SEVERITIES.map((severity) => <option key={severity} value={severity}>{ha(`severity.${severity}`)}</option>)}
                            </select>
                        </Field>
                        {!fromObservation && (
                            <Field label={ha('findingForm.check')} htmlFor="ha-finding-check" error={errors.check_id} help={ha('findingForm.checkHelp')}>
                                <select id="ha-finding-check" className={inputCls} value={form.data.check_id} onChange={(e) => form.setData('check_id', e.target.value)}>
                                    <option value="">{ha('findingForm.noCheck')}</option>
                                    {checks.map((check) => <option key={check.id} value={check.id}>{check.code} — {text(check)}</option>)}
                                </select>
                            </Field>
                        )}
                        <Field label={ha('findingForm.employee')} htmlFor="ha-finding-employee" error={errors.employee_id} help={ha(observation?.employee ? 'findingForm.employeeFixed' : 'findingForm.employeeHelp')}>
                            <select id="ha-finding-employee" className={inputCls} value={form.data.employee_id} disabled={Boolean(observation?.employee)} onChange={(e) => form.setData('employee_id', e.target.value)}>
                                <option value="">{ha('findingForm.noEmployee')}</option>
                                {employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.employee_number ?? '—'} — {employee.name ?? '—'}</option>)}
                            </select>
                        </Field>
                    </div>
                </section>

                <section className={cx(cardCls, 'space-y-4')}>
                    <h2 className={sectionTitleCls}>{ha('findingForm.bodyTitle')}</h2>
                    {long('condition', true, 5)}
                    {long('criteria', false)}
                    {long('cause', false)}
                    {long('effect', false)}
                    {long('recommendation', true, 4)}
                </section>

                <section className={cx(cardCls, 'space-y-3')}>
                    <h2 className={sectionTitleCls}>{ha('findingForm.evidenceTitle')}</h2>
                    <p className={mutedCls}>{ha('findingForm.evidenceHelp')}</p>
                    {finding && finding.attachments.length > 0 && <p className={cx(mutedCls, 'text-xs')}>{ha('findingForm.alreadyAttached', { count: finding.attachments.length })}</p>}
                    <FilesField id="ha-finding-files" files={form.data.files} onChange={(files) => form.setData('files', files)} error={filesError(errors)} limits={upload} />
                    {form.progress && <p className={mutedCls} role="status">{ha('files.uploading', { percent: form.progress.percentage ?? 0 })}</p>}
                </section>

                <div className="flex justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{ha('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{ha('findingForm.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
