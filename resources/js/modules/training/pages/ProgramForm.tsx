import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, CATEGORIES, Field, QUARTERS, cardCls, inputCls, primaryBtn, secondaryBtn, textareaCls, useTraining, type TrainingProgram } from '@/modules/training/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    trainingProgram: TrainingProgram | null;
    trainingBudgetYear: number;
    trainingYears: number[];
}

const FIELDS = ['budget_year', 'title', 'category', 'objective', 'planned_participants', 'planned_quarter', 'duration_days', 'budget_amount'];

/** One training of the yearly plan. */
export default function ProgramForm({ trainingProgram: program, trainingBudgetYear: year, trainingYears: years }: Props): JSX.Element {
    const { tt } = useTraining();
    const form = useForm({
        budget_year: String(program?.budget_year ?? year),
        title: program?.title ?? '',
        category: program?.category ?? '',
        objective: program?.objective ?? '',
        planned_participants: String(program?.planned_participants ?? 0),
        planned_quarter: program?.planned_quarter ? String(program.planned_quarter) : '',
        duration_days: program?.duration_days ? String(program.duration_days) : '',
        budget_amount: program?.budget_amount ?? '',
    });
    const back = program ? route('training.programs.show', program.id) : route('training.programs.index');
    const title = tt(program ? 'programForm.editTitle' : 'programForm.createTitle');
    const yearOptions = [...new Set([...years, Number(form.data.budget_year)])].sort((a, b) => b - a);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (program) form.put(route('training.programs.update', program.id));
        else form.post(route('training.programs.store'));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={tt('programForm.description')} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-4 pb-4" noValidate>
                <ActionErrors except={FIELDS} />
                <div className={cx(cardCls, 'grid gap-4 md:grid-cols-2 xl:grid-cols-4')}>
                    <Field label={tt('programForm.title')} htmlFor="program-title" error={form.errors.title} className="md:col-span-2">
                        <input id="program-title" className={inputCls} maxLength={200} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </Field>
                    <Field label={tt('common.category')} htmlFor="program-category" error={form.errors.category}>
                        <select id="program-category" className={inputCls} required value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                            <option value="">{tt('common.choose')}</option>
                            {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                        </select>
                    </Field>
                    <Field label={tt('common.budgetYear')} htmlFor="program-year" error={form.errors.budget_year}>
                        <select id="program-year" className={inputCls} value={form.data.budget_year} onChange={(e) => form.setData('budget_year', e.target.value)}>
                            {yearOptions.map((value) => <option key={value} value={value}>{value}</option>)}
                        </select>
                    </Field>
                    <Field label={tt('programForm.plannedParticipants')} htmlFor="program-people" help={tt('programForm.plannedHelp')} error={form.errors.planned_participants}>
                        <input id="program-people" type="number" inputMode="numeric" min={0} className={inputCls} required value={form.data.planned_participants} onChange={(e) => form.setData('planned_participants', e.target.value)} />
                    </Field>
                    <Field label={tt('programForm.plannedQuarter')} htmlFor="program-quarter" error={form.errors.planned_quarter}>
                        <select id="program-quarter" className={inputCls} value={form.data.planned_quarter} onChange={(e) => form.setData('planned_quarter', e.target.value)}>
                            <option value="">{tt('programForm.notSet')}</option>
                            {QUARTERS.map((value) => <option key={value} value={value}>{tt('common.quarter', { number: value })}</option>)}
                        </select>
                    </Field>
                    <Field label={tt('programForm.durationDays')} htmlFor="program-days" error={form.errors.duration_days}>
                        <input id="program-days" type="number" inputMode="numeric" min={1} max={365} className={inputCls} value={form.data.duration_days} onChange={(e) => form.setData('duration_days', e.target.value)} />
                    </Field>
                    <Field label={tt('programForm.budgetAmount')} htmlFor="program-budget" help={tt('programForm.budgetHelp')} error={form.errors.budget_amount}>
                        <input id="program-budget" type="number" inputMode="decimal" min={0} step="0.01" className={inputCls} value={form.data.budget_amount} onChange={(e) => form.setData('budget_amount', e.target.value)} />
                    </Field>
                    <Field label={tt('programForm.objective')} htmlFor="program-objective" error={form.errors.objective} className="md:col-span-2 xl:col-span-4">
                        <textarea id="program-objective" className={textareaCls} rows={4} maxLength={2000} value={form.data.objective} onChange={(e) => form.setData('objective', e.target.value)} />
                    </Field>
                </div>
                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{tt('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{tt('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
