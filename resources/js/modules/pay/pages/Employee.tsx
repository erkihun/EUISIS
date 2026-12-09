import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, AllowancesTable, EstimateCard, Field, Notice, Period, RatesMissing, RecordsTable } from '@/modules/pay/components/Common';
import { inputCls, mutedCls, panelCls, primaryBtn, sectionTitleCls, textareaCls, usePay } from '@/modules/pay/lib/helpers';
import type { Bilingual, EmployeeRef, OrgRef, PayAllowanceRow, PayEstimate, PayReason, PayRecordRow, PayScaleRow, PayTypeRow } from '@/modules/pay/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type JSX } from 'react';

interface Props {
    payEmployee: EmployeeRef & { organization: OrgRef | null; position: (Bilingual & { title_en?: string | null; title_am?: string | null; grade_level: string | null }) | null };
    payCurrent: PayRecordRow | null;
    payEstimate: PayEstimate | null;
    payAllowancesSuspended?: boolean;
    payRecords: PayRecordRow[];
    payAllowances: PayAllowanceRow[];
    payScale: PayScaleRow | null;
    payTypes: PayTypeRow[];
    payReasons: PayReason[];
    can: { manage: boolean };
    today: string;
}

/** One employee's pay: the current line and its monthly figure, the history, the allowances, and the forms that open a new line or allowance. */
export default function Employee({ payEmployee, payCurrent, payEstimate, payAllowancesSuspended, payRecords, payAllowances, payScale, payTypes, payReasons, can, today }: Props): JSX.Element {
    const { pt, name, money, am } = usePay();
    const permissions = ((usePage().props.auth as { permissions?: string[] } | undefined)?.permissions) ?? [];
    const title = name(payEmployee);
    const positionTitle = payEmployee.position ? (am ? payEmployee.position.title_am || payEmployee.position.title_en : payEmployee.position.title_en || payEmployee.position.title_am) : null;

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={pt('employee.description')} />}>
            <Head title={`${pt('nav.employees')} · ${title}`} />
            <ActionErrors />
            <div className="space-y-4 pb-4">
                <Link href={route('pay.employees.index')} className="text-sm font-medium text-primary hover:underline">← {pt('employee.back')}</Link>
                {payEstimate && !payEstimate.rates_set && <RatesMissing canSettings={permissions.includes('pay.settings.manage')} />}
                {payAllowancesSuspended && <Notice tone="info">{pt('common.allowancesSuspended')}</Notice>}

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className={cx(panelCls, 'p-4')} aria-label={pt('employee.current')}>
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('employee.current')}</h2>
                        <dl className="mt-2 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                            <div><dt className={mutedCls}>{pt('table.number')}</dt><dd>{payEmployee.employee_number ?? '—'}</dd></div>
                            <div><dt className={mutedCls}>{pt('employee.organization')}</dt><dd>{name(payEmployee.organization)}</dd></div>
                            <div><dt className={mutedCls}>{pt('employee.position')}</dt><dd>{positionTitle ?? '—'}{payEmployee.position?.grade_level && <span className={cx(mutedCls, 'block text-xs')}>{pt('employee.gradeOnPosition', { grade: payEmployee.position.grade_level })}</span>}</dd></div>
                            {payCurrent ? (
                                <>
                                    <div><dt className={mutedCls}>{pt('table.gradeStep')}</dt><dd>{payCurrent.grade ?? '—'}{payCurrent.step_no !== null ? ` / ${payCurrent.step_no}` : ''}</dd></div>
                                    <div><dt className={mutedCls}>{pt('table.basic')}</dt><dd className="text-lg font-semibold tabular-nums text-(--app-foreground)">{money(payCurrent.basic_salary)}</dd></div>
                                    <div><dt className={mutedCls}>{pt('table.period')}</dt><dd><Period from={payCurrent.effective_from} to={payCurrent.effective_to} /></dd></div>
                                    <div><dt className={mutedCls}>{pt('table.reason')}</dt><dd>{pt(`reason.${payCurrent.reason}`)}</dd></div>
                                    <div><dt className={mutedCls}>{pt('table.organization')}</dt><dd>{name(payCurrent.organization)}</dd></div>
                                    {payCurrent.scale && <div><dt className={mutedCls}>{pt('table.scale')}</dt><dd>{payCurrent.scale.name}</dd></div>}
                                </>
                            ) : <div className="sm:col-span-2"><Notice tone="info">{pt('employee.noCurrent')}</Notice></div>}
                        </dl>
                    </section>
                    {payEstimate && <EstimateCard estimate={payEstimate} />}
                </div>

                {can.manage && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <LineForm employeeId={payEmployee.id} scale={payScale} reasons={payReasons} today={today} positionGrade={payEmployee.position?.grade_level ?? null} />
                        <AllowanceForm employeeId={payEmployee.id} types={payTypes} today={today} />
                    </div>
                )}

                <RecordsTable rows={payRecords} toolsId="pay-employee-records" />
                <AllowancesTable rows={payAllowances} toolsId="pay-employee-allowances" today={today}
                    endRoute={can.manage ? (allowanceId) => route('pay.employees.allowances.end', { employee: payEmployee.id, allowance: allowanceId }) : undefined} />
            </div>
        </AuthenticatedLayout>
    );
}

/**
 * A new pay line: from a step of the scale in force, or a typed figure when no
 * scale covers the employee. The grade starts from the position's grade; the
 * grade saved on the line becomes the employee's recorded grade (ADR 0054, decision 11).
 */
function LineForm({ employeeId, scale, reasons, today, positionGrade }: { employeeId: string; scale: PayScaleRow | null; reasons: PayReason[]; today: string; positionGrade: string | null }): JSX.Element {
    const { pt, money } = usePay();
    const grades = useMemo(() => Object.keys(scale?.grades ?? {}), [scale]);
    const [source, setSource] = useState<'scale' | 'manual'>(scale && grades.length > 0 ? 'scale' : 'manual');
    const startGrade = positionGrade && grades.includes(positionGrade) ? positionGrade : '';
    const [grade, setGrade] = useState(startGrade);
    const form = useForm({ effective_from: today, reason: 'hire' as PayReason, pay_scale_step_id: '', grade: positionGrade ?? '', step_no: '', basic_salary: '', notes: '' });
    const chosenGrade = source === 'scale' ? grade : form.data.grade.trim();
    const gradeNote = positionGrade ? (chosenGrade !== '' && chosenGrade !== positionGrade ? pt('form.gradeDiffers') : pt('form.gradeOfPosition', { grade: positionGrade })) : undefined;
    const d = form.data;
    const steps = grade && scale?.grades ? scale.grades[grade] ?? [] : [];
    const chosen = steps.find((step) => step.id === d.pay_scale_step_id);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const payload = source === 'scale'
            ? { ...d, grade: '', step_no: '', basic_salary: '' }
            : { ...d, pay_scale_step_id: '' };
        form.transform(() => payload);
        form.post(route('pay.employees.records.store', employeeId), { preserveScroll: true, onSuccess: () => { form.reset(); setGrade(startGrade); } });
    };

    return (
        <form onSubmit={submit} className={cx(panelCls, 'space-y-3 p-4')} aria-labelledby="pay-line-form">
            <h2 id="pay-line-form" className={cx(sectionTitleCls, 'text-sm')}>{pt('employee.openLine')}</h2>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id="pl-from" label={pt('form.effectiveFrom')} error={form.errors.effective_from} help={pt('form.closesPrevious')}>
                    <LocalizedDatePicker value={d.effective_from} onChange={(v) => form.setData('effective_from', v)} />
                </Field>
                <Field id="pl-reason" label={pt('form.reason')} error={form.errors.reason}>
                    <select id="pl-reason" className={inputCls} value={d.reason} onChange={(e) => form.setData('reason', e.target.value as PayReason)}>
                        {reasons.map((reason) => <option key={reason} value={reason}>{pt(`reason.${reason}`)}</option>)}
                    </select>
                </Field>
            </div>
            <fieldset className="space-y-2">
                <legend className="mb-1 block text-xs font-medium text-(--app-muted-foreground)">{pt('form.source')}</legend>
                {scale && grades.length > 0 ? (
                    <div className="flex flex-wrap gap-4 text-sm">
                        <label className="flex items-center gap-2"><input type="radio" name="pl-source" checked={source === 'scale'} onChange={() => setSource('scale')} />{pt('form.useScale')} · {scale.name}</label>
                        <label className="flex items-center gap-2"><input type="radio" name="pl-source" checked={source === 'manual'} onChange={() => setSource('manual')} />{pt('form.manual')}</label>
                    </div>
                ) : <p className={cx(mutedCls, 'text-xs')}>{pt('form.noScale')}</p>}
                {source === 'scale' && scale ? (
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field id="pl-grade" label={pt('form.grade')} help={gradeNote}>
                            <select id="pl-grade" className={inputCls} value={grade} onChange={(e) => { setGrade(e.target.value); form.setData('pay_scale_step_id', ''); }} required>
                                <option value="">{pt('form.chooseGrade')}</option>
                                {grades.map((g) => <option key={g} value={g}>{g}</option>)}
                            </select>
                        </Field>
                        <Field id="pl-step" label={pt('form.step')} error={form.errors.pay_scale_step_id}>
                            <select id="pl-step" className={inputCls} value={d.pay_scale_step_id} onChange={(e) => form.setData('pay_scale_step_id', e.target.value)} required disabled={!grade}>
                                <option value="">{pt('form.chooseStep')}</option>
                                {steps.map((step) => <option key={step.id} value={step.id}>{step.step_no} · {money(step.basic_salary)}</option>)}
                            </select>
                        </Field>
                        <div>
                            <span className="mb-1 block text-xs font-medium text-(--app-muted-foreground)">{pt('form.basic')}</span>
                            <p className="py-2 text-lg font-semibold tabular-nums text-(--app-foreground)">{chosen ? money(chosen.basic_salary) : '—'}</p>
                        </div>
                    </div>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field id="pl-mgrade" label={pt('form.grade')} error={form.errors.grade} help={gradeNote}><input id="pl-mgrade" className={inputCls} value={d.grade} maxLength={60} onChange={(e) => form.setData('grade', e.target.value)} /></Field>
                        <Field id="pl-mstep" label={pt('form.step')} error={form.errors.step_no}><input id="pl-mstep" type="number" min={0} max={99} className={inputCls} value={d.step_no} onChange={(e) => form.setData('step_no', e.target.value)} /></Field>
                        <Field id="pl-basic" label={pt('form.basic')} error={form.errors.basic_salary}><input id="pl-basic" type="number" min={0} step="0.01" className={inputCls} value={d.basic_salary} required onChange={(e) => form.setData('basic_salary', e.target.value)} /></Field>
                    </div>
                )}
            </fieldset>
            <Field id="pl-notes" label={pt('form.notes')} error={form.errors.notes}><textarea id="pl-notes" className={textareaCls} rows={2} maxLength={1000} value={d.notes} onChange={(e) => form.setData('notes', e.target.value)} /></Field>
            <div className="flex justify-end"><button type="submit" className={primaryBtn} disabled={form.processing}>{pt('common.save')}</button></div>
        </form>
    );
}

/** A new allowance: its type, the figure (or the type's default) and the first day. */
function AllowanceForm({ employeeId, types, today }: { employeeId: string; types: PayTypeRow[]; today: string }): JSX.Element {
    const { pt, name, money, percent } = usePay();
    const form = useForm({ allowance_type_id: '', effective_from: today, amount: '', percent: '', notes: '' });
    const d = form.data;
    const type = types.find((t) => t.id === d.allowance_type_id);
    const isPercent = type?.calc_method === 'percent';
    const fallback = type ? (isPercent ? type.default_percent : type.default_amount) : null;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('pay.employees.allowances.store', employeeId), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className={cx(panelCls, 'space-y-3 p-4')} aria-labelledby="pay-allowance-form">
            <h2 id="pay-allowance-form" className={cx(sectionTitleCls, 'text-sm')}>{pt('employee.addAllowance')}</h2>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id="pa-type" label={pt('form.type')} error={form.errors.allowance_type_id}>
                    <select id="pa-type" className={inputCls} value={d.allowance_type_id} required onChange={(e) => form.setData({ ...d, allowance_type_id: e.target.value, amount: '', percent: '' })}>
                        <option value="">{pt('form.chooseType')}</option>
                        {types.map((t) => <option key={t.id} value={t.id}>{name(t)}</option>)}
                    </select>
                </Field>
                <Field id="pa-from" label={pt('form.effectiveFrom')} error={form.errors.effective_from}>
                    <LocalizedDatePicker value={d.effective_from} onChange={(v) => form.setData('effective_from', v)} />
                </Field>
                {type && (isPercent
                    ? <Field id="pa-percent" label={pt('form.percent')} error={form.errors.percent} help={fallback ? pt('form.defaultHint', { value: percent(fallback) }) : pt('form.noDefault')}>
                        <input id="pa-percent" type="number" min={0} max={100} step="0.01" className={inputCls} value={d.percent} required={!fallback} onChange={(e) => form.setData('percent', e.target.value)} />
                    </Field>
                    : <Field id="pa-amount" label={pt('form.amount')} error={form.errors.amount} help={fallback ? pt('form.defaultHint', { value: money(fallback) }) : pt('form.noDefault')}>
                        <input id="pa-amount" type="number" min={0} step="0.01" className={inputCls} value={d.amount} required={!fallback} onChange={(e) => form.setData('amount', e.target.value)} />
                    </Field>)}
                <Field id="pa-notes" label={pt('form.notes')} error={form.errors.notes} className={type ? '' : 'sm:col-span-2'}>
                    <input id="pa-notes" className={inputCls} maxLength={1000} value={d.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                </Field>
            </div>
            <div className="flex justify-end"><button type="submit" className={primaryBtn} disabled={form.processing || !type}>{pt('common.save')}</button></div>
        </form>
    );
}
