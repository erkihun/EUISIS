import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, EngagementHeader, Fact, Field, FieldError, cardCls, inputCls, labelCls, primaryBtn, secondaryBtn, textareaCls, useHrAudit,
    type Check, type CheckResult, type EngagementRow,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    hrAuditEngagement: EngagementRow;
    hrAuditCheck: Check;
}

const RESULTS: CheckResult[] = ['compliant', 'non_compliant', 'not_applicable'];

export default function CheckForm({ hrAuditEngagement: engagement, hrAuditCheck: check }: Props): JSX.Element {
    const { ha, text } = useHrAudit();
    const form = useForm({
        result: check.result === 'pending' ? '' : check.result,
        sample_size: check.sample_size === null ? '' : String(check.sample_size),
        exceptions_count: check.exceptions_count === null ? '' : String(check.exceptions_count),
        note: check.note ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const title = ha('check.title');
    const back = route('hr-audit.engagements.show', engagement.id);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('hr-audit.checks.update', check.id));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <EngagementHeader engagement={engagement} />
                <ActionErrors except={['result', 'sample_size', 'exceptions_count', 'note']} />
                <section className={cardCls}>
                    <dl className="grid gap-4 sm:grid-cols-2">
                        <Fact label={ha('show.code')}>{check.code}</Fact>
                        <Fact label={ha('findings.area')}>{ha(`areas.${check.area}`)}</Fact>
                        <Fact label={ha('show.requirement')} className="sm:col-span-2">{text(check)}</Fact>
                        {check.legal_reference && <Fact label={ha('check.legalReference')} className="sm:col-span-2">{check.legal_reference}</Fact>}
                    </dl>
                </section>
                <section className={cx(cardCls, 'space-y-4')}>
                    <fieldset>
                        <legend className={labelCls}>{ha('show.result')}</legend>
                        <div className="flex flex-wrap gap-4">
                            {RESULTS.map((result) => (
                                <label key={result} className="flex items-center gap-2 text-sm text-(--app-foreground)">
                                    <input type="radio" name="ha-check-result" className="h-4 w-4" checked={form.data.result === result} onChange={() => form.setData('result', result)} />
                                    {ha(`checkResult.${result}`)}
                                </label>
                            ))}
                        </div>
                        <FieldError message={errors.result} />
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={ha('check.looked')} htmlFor="ha-check-size" error={errors.sample_size} help={ha('check.lookedHelp')}>
                            <input id="ha-check-size" type="number" min={0} max={100000} className={inputCls} value={form.data.sample_size} onChange={(e) => form.setData('sample_size', e.target.value)} />
                        </Field>
                        <Field label={ha('check.exceptions')} htmlFor="ha-check-exceptions" error={errors.exceptions_count}>
                            <input id="ha-check-exceptions" type="number" min={0} max={100000} className={inputCls} value={form.data.exceptions_count} onChange={(e) => form.setData('exceptions_count', e.target.value)} />
                        </Field>
                    </div>
                    <Field label={ha('check.note')} htmlFor="ha-check-note" error={errors.note} help={ha(form.data.result === 'non_compliant' ? 'check.noteRequired' : 'check.noteHelp')}>
                        <textarea id="ha-check-note" className={textareaCls} rows={5} maxLength={5000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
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
