import PageHeader from '@/Components/PageHeader';
import { Table, TableCard, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, EngagementHeader, Fact, Field, FieldError, Notice, SampleBadge, cardCls, labelCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useHrAudit,
    type Bilingual, type EngagementRow, type Sample,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface EmployeeFacts {
    id: string;
    employee_number: string | null;
    name_am: string | null;
    name_en: string | null;
    gender: string | null;
    date_of_birth: string | null;
    service_start_date: string | null;
    employment_type: string | null;
    status: string | null;
    field_of_study: string | null;
    education_level: Bilingual | null;
    assignments: Array<{
        id: string;
        is_current: boolean;
        organization: Bilingual | null;
        unit: Bilingual | null;
        position: { code: string | null; title_en: string | null; title_am: string | null; grade_level: string | number | null } | null;
        effective_from: string | null;
        effective_to: string | null;
    }>;
}

interface Props {
    hrAuditEngagement: EngagementRow;
    hrAuditSample: Sample;
    hrAuditEmployee: EmployeeFacts | null;
    hrAuditCanReview: boolean;
    hrAuditCanDraftFinding: boolean;
}

export default function SampleReview({ hrAuditEngagement: engagement, hrAuditSample: sample, hrAuditEmployee: employee, hrAuditCanReview: canReview, hrAuditCanDraftFinding: canDraft }: Props): JSX.Element {
    const { ha, name, person, date, dateTime, am } = useHrAudit();
    const form = useForm({ outcome: sample.outcome === 'pending' ? '' : sample.outcome, note: sample.note ?? '' });
    const errors = form.errors as Record<string, string | undefined>;
    const title = ha('sample.title');
    const back = route('hr-audit.engagements.show', engagement.id);
    const word = (group: string, value: string | null): string => (value ? ha(`${group}.${value}`) : '—');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('hr-audit.samples.update', sample.id));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={ha('sample.description')} backHref={back} />}>
            <Head title={title} />
            <div className="mx-auto max-w-5xl space-y-4 pb-4">
                <EngagementHeader engagement={engagement} />
                <ActionErrors except={['outcome', 'note']} />

                <section className={cardCls}>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className={sectionTitleCls}>{sample.employee_name ?? '—'}</h2>
                        <SampleBadge outcome={sample.outcome} />
                    </div>
                    {employee === null ? <div className="mt-3"><Notice tone="warning">{ha('sample.recordGone')}</Notice></div> : (
                        <dl className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <Fact label={ha('show.employeeNumber')}>{employee.employee_number ?? '—'}</Fact>
                            <Fact label={ha('sample.name')}>{person(employee)}</Fact>
                            <Fact label={ha('sample.gender')}>{word('gender', employee.gender)}</Fact>
                            <Fact label={ha('sample.birthDate')}>{date(employee.date_of_birth)}</Fact>
                            <Fact label={ha('sample.serviceStart')}>{date(employee.service_start_date)}</Fact>
                            <Fact label={ha('sample.employmentType')}>{word('employmentType', employee.employment_type)}</Fact>
                            <Fact label={ha('sample.employeeStatus')}>{word('employeeStatus', employee.status)}</Fact>
                            <Fact label={ha('sample.education')}>{employee.education_level ? name(employee.education_level) : '—'}</Fact>
                            <Fact label={ha('sample.fieldOfStudy')} className="sm:col-span-2">{employee.field_of_study ?? '—'}</Fact>
                        </dl>
                    )}
                    <p className={cx(mutedCls, 'mt-4 text-xs')}>{ha('sample.privacy')}</p>
                </section>

                {employee !== null && (
                    <TableCard>
                        <div className="border-b border-(--app-border) px-4 py-3">
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('sample.assignments')}</h2>
                        </div>
                        {employee.assignments.length === 0 ? <p className={cx(mutedCls, 'px-4 py-6')}>{ha('sample.noAssignments')}</p> : (
                            <Table>
                                <THead><Tr><Th>{ha('common.institution')}</Th><Th>{ha('sample.unit')}</Th><Th>{ha('sample.position')}</Th><Th>{ha('sample.grade')}</Th><Th>{ha('common.from')}</Th><Th>{ha('common.to')}</Th></Tr></THead>
                                <TBody>
                                    {employee.assignments.map((assignment) => (
                                        <Tr key={assignment.id}>
                                            <Td>{name(assignment.organization)}{assignment.is_current && <span className={cx(badgeClassName('info'), 'ms-2')}>{ha('sample.current')}</span>}</Td>
                                            <Td>{name(assignment.unit)}</Td>
                                            <Td>{assignment.position ? `${(am ? assignment.position.title_am || assignment.position.title_en : assignment.position.title_en || assignment.position.title_am) ?? '—'}${assignment.position.code ? ` (${assignment.position.code})` : ''}` : '—'}</Td>
                                            <Td>{assignment.position?.grade_level ?? '—'}</Td>
                                            <Td className="whitespace-nowrap">{date(assignment.effective_from)}</Td>
                                            <Td className="whitespace-nowrap">{date(assignment.effective_to)}</Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </TableCard>
                )}

                {canReview ? (
                    <form onSubmit={submit} className={cx(cardCls, 'space-y-4')} noValidate>
                        <h2 className={sectionTitleCls}>{ha('sample.outcomeTitle')}</h2>
                        <fieldset>
                            <legend className={labelCls}>{ha('show.outcome')}</legend>
                            <div className="flex flex-wrap gap-4">
                                {(['clear', 'exception'] as const).map((outcome) => (
                                    <label key={outcome} className="flex items-center gap-2 text-sm text-(--app-foreground)">
                                        <input type="radio" name="ha-sample-outcome" className="h-4 w-4" checked={form.data.outcome === outcome} onChange={() => form.setData('outcome', outcome)} />
                                        {ha(`sampleOutcome.${outcome}`)}
                                    </label>
                                ))}
                            </div>
                            <FieldError message={errors.outcome} />
                        </fieldset>
                        <Field label={ha('show.noteColumn')} htmlFor="ha-sample-note" error={errors.note} help={ha(form.data.outcome === 'exception' ? 'sample.noteRequired' : 'sample.noteHelp')}>
                            <textarea id="ha-sample-note" className={textareaCls} rows={4} maxLength={5000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        </Field>
                        <div className="flex flex-wrap justify-end gap-2">
                            <Link href={back} className={secondaryBtn}>{ha('common.cancel')}</Link>
                            <button type="submit" className={primaryBtn} disabled={form.processing}>{ha('common.save')}</button>
                        </div>
                    </form>
                ) : (
                    <section className={cardCls}>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <Fact label={ha('show.reviewedBy')}>{sample.reviewed_by ?? '—'}</Fact>
                            <Fact label={ha('sample.reviewedAt')}>{dateTime(sample.reviewed_at)}</Fact>
                            <Fact label={ha('show.noteColumn')} className="sm:col-span-2">{sample.note ?? '—'}</Fact>
                        </dl>
                    </section>
                )}

                {canDraft && sample.outcome === 'exception' && sample.employee_id && (
                    <div className="flex justify-end">
                        <Link href={route('hr-audit.findings.create', { engagement: engagement.id, employee: sample.employee_id })} className={primaryBtn}>{ha('show.writeFinding')}</Link>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
