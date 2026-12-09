import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, CATEGORIES, Field, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, textareaCls, useTraining, type TrainingTopic } from '@/modules/training/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    trainingTopic: TrainingTopic | null;
}

/** One training subject of the list offered on the needs collection form. */
export default function TopicForm({ trainingTopic: topic }: Props): JSX.Element {
    const { tt } = useTraining();
    const form = useForm({
        title: topic?.title ?? '',
        category: topic?.category ?? '',
        description: topic?.description ?? '',
    });
    const back = route('training.topics.index');
    const title = tt(topic ? 'topicForm.editTitle' : 'topicForm.createTitle');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (topic) form.put(route('training.topics.update', topic.id));
        else form.post(route('training.topics.store'));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={tt('topicForm.description')} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-4 pb-4" noValidate>
                <ActionErrors except={['title', 'category', 'description']} />
                <div className={cx(cardCls, 'grid gap-4 md:grid-cols-2 xl:grid-cols-4')}>
                    <Field label={tt('topicForm.title')} htmlFor="topic-title" help={tt('topicForm.titleHelp')} error={form.errors.title} className="md:col-span-2">
                        <input id="topic-title" className={inputCls} maxLength={200} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </Field>
                    <Field label={tt('common.category')} htmlFor="topic-category" error={form.errors.category}>
                        <select id="topic-category" className={inputCls} required value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                            <option value="">{tt('common.choose')}</option>
                            {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                        </select>
                    </Field>
                    <div className="hidden xl:block" />
                    <Field label={tt('topicForm.topicDescription')} htmlFor="topic-description" help={tt('topicForm.descriptionHelp')} error={form.errors.description} className="md:col-span-2 xl:col-span-4">
                        <textarea id="topic-description" className={textareaCls} rows={4} maxLength={2000} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </Field>
                </div>
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {topic && <span className={cx(mutedCls, 'me-auto text-xs')}>{tt('topicForm.usedNote')}</span>}
                    <Link href={back} className={secondaryBtn}>{tt('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{tt('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
