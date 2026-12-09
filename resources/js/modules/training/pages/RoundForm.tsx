import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, CATEGORIES, Field, Notice, cardCls, errorCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useTraining,
    type TrainingRound, type TrainingTopic,
} from '@/modules/training/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    trainingRound: (TrainingRound & { has_needs: boolean; topic_ids: string[] }) | null;
    trainingBudgetYear: number;
    trainingToday: string;
    trainingTopics: TrainingTopic[];
}

interface NewTopic {
    title: string;
    category: string;
}

/**
 * A needs round: its name, the budget year it plans for, the days in which institutions send their needs,
 * and the training topics they choose from (ADR 0069 §3a).
 */
export default function RoundForm({ trainingRound: round, trainingBudgetYear: year, trainingToday: today, trainingTopics: topics }: Props): JSX.Element {
    const { tt } = useTraining();
    const form = useForm<{ title: string; budget_year: string; opens_on: string; closes_on: string; instructions: string; topic_ids: string[]; new_topics: NewTopic[] }>({
        title: round?.title ?? '',
        budget_year: String(round?.budget_year ?? year + 1),
        opens_on: round?.opens_on ?? today,
        closes_on: round?.closes_on ?? '',
        instructions: round?.instructions ?? '',
        // A new round starts with every topic of the list ticked.
        topic_ids: round ? round.topic_ids : topics.map((topic) => topic.id),
        new_topics: [],
    });
    const [draft, setDraft] = useState<NewTopic>({ title: '', category: '' });
    const [draftError, setDraftError] = useState('');
    const chosen = form.data.topic_ids.length + form.data.new_topics.length;

    const toggle = (id: string) => form.setData('topic_ids', form.data.topic_ids.includes(id) ? form.data.topic_ids.filter((value) => value !== id) : [...form.data.topic_ids, id]);
    const addTopic = () => {
        const name = draft.title.trim();
        if (name === '' || draft.category === '') return;
        const same = (value: string) => value.trim().toLowerCase() === name.toLowerCase();
        if (topics.some((topic) => same(topic.title)) || form.data.new_topics.some((topic) => same(topic.title))) {
            setDraftError(tt('roundForm.duplicateTopic'));
            return;
        }
        form.setData('new_topics', [...form.data.new_topics, { title: name, category: draft.category }]);
        setDraft({ title: '', category: '' });
        setDraftError('');
    };
    const back = round ? route('training.rounds.show', round.id) : route('training.rounds.index');
    const title = tt(round ? 'roundForm.editTitle' : 'roundForm.createTitle');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (round) form.put(route('training.rounds.update', round.id));
        else form.post(route('training.rounds.store'));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={tt('roundForm.description')} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-4 pb-4" noValidate>
                <ActionErrors except={['title', 'budget_year', 'opens_on', 'closes_on', 'instructions', 'topic_ids']} />
                {round?.has_needs && <Notice tone="warning">{tt('roundForm.hasNeeds')}</Notice>}
                <div className={cx(cardCls, 'grid gap-4 md:grid-cols-2 xl:grid-cols-4')}>
                    <Field label={tt('roundForm.title')} htmlFor="round-title" help={tt('roundForm.titleHelp')} error={form.errors.title} className="md:col-span-2">
                        <input id="round-title" className={inputCls} maxLength={200} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </Field>
                    <Field label={tt('common.budgetYear')} htmlFor="round-year" help={tt('roundForm.yearHelp')} error={form.errors.budget_year}>
                        <select id="round-year" className={inputCls} value={form.data.budget_year} onChange={(e) => form.setData('budget_year', e.target.value)}>
                            {[year - 1, year, year + 1, year + 2].map((value) => <option key={value} value={value}>{value}</option>)}
                        </select>
                    </Field>
                    <div className="hidden xl:block" />
                    <Field label={tt('roundForm.opensOn')} htmlFor="round-opens" error={form.errors.opens_on}>
                        <LocalizedDatePicker id="round-opens" value={form.data.opens_on} required onChange={(value) => form.setData('opens_on', value)} />
                    </Field>
                    <Field label={tt('roundForm.closesOn')} htmlFor="round-closes" help={tt('roundForm.closesHelp')} error={form.errors.closes_on}>
                        <LocalizedDatePicker id="round-closes" value={form.data.closes_on} min={form.data.opens_on || undefined} required onChange={(value) => form.setData('closes_on', value)} />
                    </Field>
                    <Field label={tt('roundForm.instructions')} htmlFor="round-instructions" help={tt('roundForm.instructionsHelp')} error={form.errors.instructions} className="md:col-span-2 xl:col-span-4">
                        <textarea id="round-instructions" className={textareaCls} rows={5} maxLength={5000} value={form.data.instructions} onChange={(e) => form.setData('instructions', e.target.value)} />
                    </Field>
                </div>

                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="round-topics">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="round-topics" className={sectionTitleCls}>{tt('roundForm.topicsTitle')}</h2>
                            <p className={mutedCls}>{tt('roundForm.topicsHelp')}</p>
                        </div>
                        {topics.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2">
                                <span className={cx(mutedCls, 'tabular-nums')}>{tt('roundForm.topicsCount', { count: chosen })}</span>
                                <button type="button" className={secondaryBtn} onClick={() => form.setData('topic_ids', topics.map((topic) => topic.id))}>{tt('roundForm.selectAll')}</button>
                                <button type="button" className={secondaryBtn} onClick={() => form.setData('topic_ids', [])}>{tt('roundForm.clearAll')}</button>
                            </div>
                        )}
                    </div>
                    {chosen === 0 && <Notice tone="warning">{tt('roundForm.topicsNone')}</Notice>}
                    {form.errors.topic_ids && <p className={errorCls} role="alert">{form.errors.topic_ids}</p>}

                    {(topics.length > 0 || form.data.new_topics.length > 0) && (
                        <ul className="grid gap-x-6 gap-y-2 md:grid-cols-2 xl:grid-cols-3">
                            {topics.map((topic) => (
                                <li key={topic.id}>
                                    <label className="flex cursor-pointer items-start gap-2 text-sm text-(--app-foreground)">
                                        <input type="checkbox" className="mt-0.5 h-4 w-4 shrink-0 rounded border-(--app-border)" checked={form.data.topic_ids.includes(topic.id)} onChange={() => toggle(topic.id)} />
                                        <span>
                                            {topic.title}
                                            <span className="block text-xs text-(--app-muted-foreground)">
                                                {tt(`category.${topic.category}`)}{topic.is_active === false ? ` · ${tt('roundForm.notOffered')}` : ''}
                                            </span>
                                        </span>
                                    </label>
                                </li>
                            ))}
                            {form.data.new_topics.map((topic) => (
                                <li key={topic.title} className="flex items-start gap-2 text-sm text-(--app-foreground)">
                                    <input type="checkbox" className="mt-0.5 h-4 w-4 shrink-0 rounded border-(--app-border)" checked aria-label={tt('roundForm.removeTopic', { title: topic.title })}
                                        onChange={() => form.setData('new_topics', form.data.new_topics.filter((item) => item.title !== topic.title))} />
                                    <span>
                                        {topic.title}
                                        <span className="block text-xs text-(--app-muted-foreground)">{tt(`category.${topic.category}`)} · {tt('roundForm.newTopic')}</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}

                    <div className="grid items-end gap-4 border-t border-(--app-border) pt-4 md:grid-cols-2 xl:grid-cols-4">
                        <Field label={tt('roundForm.addTopicTitle')} htmlFor="round-new-topic" help={tt('roundForm.addTopicHelp')} error={draftError} className="md:col-span-2">
                            <input id="round-new-topic" className={inputCls} maxLength={200} value={draft.title} onChange={(e) => setDraft({ ...draft, title: e.target.value })}
                                onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); addTopic(); } }} />
                        </Field>
                        <Field label={tt('common.category')} htmlFor="round-new-topic-category">
                            <select id="round-new-topic-category" className={inputCls} value={draft.category} onChange={(e) => setDraft({ ...draft, category: e.target.value })}>
                                <option value="">{tt('common.choose')}</option>
                                {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                            </select>
                        </Field>
                        <div className="pb-6">
                            <button type="button" className={secondaryBtn} disabled={draft.title.trim() === '' || draft.category === ''} onClick={addTopic}>{tt('roundForm.addTopic')}</button>
                        </div>
                    </div>
                </section>

                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{tt('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{tt('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
