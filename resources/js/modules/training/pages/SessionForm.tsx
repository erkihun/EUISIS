import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, cardCls, inputCls, primaryBtn, secondaryBtn, textareaCls, useTraining, type TrainingProgram, type TrainingSession } from '@/modules/training/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    trainingProgram: TrainingProgram;
    trainingSession: TrainingSession | null;
    trainingToday: string;
}

/** One time a training of the plan is given: its days, place, trainer and seats. */
export default function SessionForm({ trainingProgram: program, trainingSession: session, trainingToday: today }: Props): JSX.Element {
    const { tt } = useTraining();
    const form = useForm({
        starts_on: session?.starts_on ?? '',
        ends_on: session?.ends_on ?? '',
        venue: session?.venue ?? '',
        trainer: session?.trainer ?? '',
        capacity: String(session?.capacity ?? (program.planned_participants || 30)),
        notes: session?.notes ?? '',
    });
    const back = session ? route('training.sessions.show', session.id) : route('training.programs.show', program.id);
    const title = tt(session ? 'sessionForm.editTitle' : 'sessionForm.createTitle');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (session) form.put(route('training.sessions.update', session.id));
        else form.post(route('training.sessions.store', program.id));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={tt('sessionForm.description', { title: program.title })} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-4 pb-4" noValidate>
                <ActionErrors except={['starts_on', 'ends_on', 'venue', 'trainer', 'capacity', 'notes']} />
                <div className={cx(cardCls, 'grid gap-4 md:grid-cols-2 xl:grid-cols-4')}>
                    <Field label={tt('sessionForm.startsOn')} htmlFor="session-starts" error={form.errors.starts_on}>
                        <LocalizedDatePicker id="session-starts" value={form.data.starts_on} min={session ? undefined : today} required
                            onChange={(value) => form.setData((data) => ({ ...data, starts_on: value, ends_on: data.ends_on && data.ends_on >= value ? data.ends_on : value }))} />
                    </Field>
                    <Field label={tt('sessionForm.endsOn')} htmlFor="session-ends" error={form.errors.ends_on}>
                        <LocalizedDatePicker id="session-ends" value={form.data.ends_on} min={form.data.starts_on || undefined} required onChange={(value) => form.setData('ends_on', value)} />
                    </Field>
                    <Field label={tt('sessions.capacity')} htmlFor="session-capacity" help={tt('sessionForm.capacityHelp')} error={form.errors.capacity}>
                        <input id="session-capacity" type="number" inputMode="numeric" min={1} max={5000} className={inputCls} required value={form.data.capacity} onChange={(e) => form.setData('capacity', e.target.value)} />
                    </Field>
                    <div className="hidden xl:block" />
                    <Field label={tt('sessions.venue')} htmlFor="session-venue" error={form.errors.venue} className="md:col-span-2">
                        <input id="session-venue" className={inputCls} maxLength={255} required value={form.data.venue} onChange={(e) => form.setData('venue', e.target.value)} />
                    </Field>
                    <Field label={tt('sessions.trainer')} htmlFor="session-trainer" help={tt('sessionForm.trainerHelp')} error={form.errors.trainer} className="md:col-span-2">
                        <input id="session-trainer" className={inputCls} maxLength={255} value={form.data.trainer} onChange={(e) => form.setData('trainer', e.target.value)} />
                    </Field>
                    <Field label={tt('sessionForm.notes')} htmlFor="session-notes" help={tt('sessionForm.notesHelp')} error={form.errors.notes} className="md:col-span-2 xl:col-span-4">
                        <textarea id="session-notes" className={textareaCls} rows={3} maxLength={2000} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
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
