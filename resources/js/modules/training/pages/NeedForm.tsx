import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, CATEGORIES, Field, Notice, PRIORITIES, QUARTERS, SOURCES,
    cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useTraining, type Institution, type TrainingNeed, type TrainingRound, type TrainingTopic,
} from '@/modules/training/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    trainingRound: TrainingRound;
    trainingNeed: TrainingNeed | null;
    trainingOrganization: Institution;
    trainingTopics: TrainingTopic[];
}

/** The last line of the list of subjects: the institution writes its own. */
const OTHER = 'other';

const FIELDS = ['topic_id', 'title', 'category', 'source', 'gap', 'target_group', 'male_count', 'female_count', 'priority', 'preferred_quarter', 'expected_result'];

/**
 * The needs collection form (ADR 0069 §3): one training need of one institution.
 * Three questions, top to bottom: what training and why, for whom, and how urgent.
 * The subject is picked from the training unit's list; one that is not on the list is written in.
 */
export default function NeedForm({ trainingRound: round, trainingNeed: need, trainingOrganization: organization, trainingTopics: topics }: Props): JSX.Element {
    const { tt, name, date } = useTraining();
    const form = useForm({
        organization_id: organization.id,
        topic_id: need?.topic_id ?? '',
        title: need?.title ?? '',
        category: need?.category ?? '',
        source: need?.source ?? '',
        gap: need?.gap ?? '',
        target_group: need?.target_group ?? '',
        male_count: String(need?.male_count ?? 0),
        female_count: String(need?.female_count ?? 0),
        priority: need?.priority ?? 'medium',
        preferred_quarter: need?.preferred_quarter ? String(need.preferred_quarter) : '',
        expected_result: need?.expected_result ?? '',
    });
    // With no list yet, or a need written in before, the subject is typed.
    const [choice, setChoice] = useState<string>(need ? (need.topic_id ?? OTHER) : (topics.length === 0 ? OTHER : ''));
    const picked = topics.find((topic) => topic.id === choice) ?? null;
    const writesOwn = choice === OTHER;

    const choose = (value: string) => {
        const topic = topics.find((item) => item.id === value);
        setChoice(value);
        if (topic) form.setData((data) => ({ ...data, topic_id: topic.id, title: topic.title, category: topic.category }));
        else form.setData((data) => ({ ...data, topic_id: '', title: '', category: '' }));
    };
    const back = route('training.needs.round', { round: round.id, organization: organization.id });
    const title = tt(need ? 'needForm.editTitle' : 'needForm.createTitle');
    const total = (Number(form.data.male_count) || 0) + (Number(form.data.female_count) || 0);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (need) form.put(route('training.needs.update', need.id));
        else form.post(route('training.needs.store', round.id));
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={title} description={tt('needForm.description', { institution: name(organization), round: round.title, date: date(round.closes_on) })} backHref={back} />
        }>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-4 pb-4" noValidate>
                <ActionErrors except={FIELDS} />
                {!round.accepting && <Notice tone="warning">{tt('needsRound.notAccepting')}</Notice>}
                {need?.status === 'returned' && need.decision_note && <Notice tone="warning">{tt('needForm.returnedNote', { note: need.decision_note })}</Notice>}

                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="need-what">
                    <div>
                        <h2 id="need-what" className={sectionTitleCls}>{tt('needForm.whatTitle')}</h2>
                        <p className={mutedCls}>{tt('needForm.whatHelp')}</p>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        {topics.length > 0 && (
                            <Field label={tt('needForm.topic')} htmlFor="need-topic" help={picked?.description ?? tt('needForm.topicHelp')} error={form.errors.topic_id ?? (writesOwn ? undefined : form.errors.title)} className="md:col-span-2">
                                <select id="need-topic" className={inputCls} required value={choice} onChange={(e) => choose(e.target.value)}>
                                    <option value="">{tt('common.choose')}</option>
                                    {topics.map((topic) => <option key={topic.id} value={topic.id}>{topic.title}</option>)}
                                    <option value={OTHER}>{tt('needForm.topicOther')}</option>
                                </select>
                            </Field>
                        )}
                        {picked && (
                            <Field label={tt('common.category')} htmlFor="need-category-shown">
                                <input id="need-category-shown" className={inputCls} readOnly value={tt(`category.${picked.category}`)} />
                            </Field>
                        )}
                        {topics.length > 0 && !picked && !writesOwn && <div className="hidden xl:block" />}
                        {writesOwn && (
                            <>
                                <Field label={tt(topics.length > 0 ? 'needForm.ownTitle' : 'needForm.title')} htmlFor="need-title" help={tt('needForm.titleHelp')} error={form.errors.title} className="md:col-span-2">
                                    <input id="need-title" className={inputCls} maxLength={200} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                                </Field>
                                <Field label={tt('common.category')} htmlFor="need-category" error={form.errors.category}>
                                    <select id="need-category" className={inputCls} required value={form.data.category} onChange={(e) => form.setData('category', e.target.value)}>
                                        <option value="">{tt('common.choose')}</option>
                                        {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                                    </select>
                                </Field>
                            </>
                        )}
                        <Field label={tt('needForm.source')} htmlFor="need-source" help={tt('needForm.sourceHelp')} error={form.errors.source}>
                            <select id="need-source" className={inputCls} required value={form.data.source} onChange={(e) => form.setData('source', e.target.value)}>
                                <option value="">{tt('common.choose')}</option>
                                {SOURCES.map((source) => <option key={source} value={source}>{tt(`source.${source}`)}</option>)}
                            </select>
                        </Field>
                        <Field label={tt('needForm.gap')} htmlFor="need-gap" help={tt('needForm.gapHelp')} error={form.errors.gap} className="md:col-span-2">
                            <textarea id="need-gap" className={textareaCls} rows={5} maxLength={2000} required value={form.data.gap} onChange={(e) => form.setData('gap', e.target.value)} />
                        </Field>
                        <Field label={tt('needForm.expectedResult')} htmlFor="need-result" help={tt('needForm.expectedResultHelp')} error={form.errors.expected_result} className="md:col-span-2">
                            <textarea id="need-result" className={textareaCls} rows={5} maxLength={2000} value={form.data.expected_result} onChange={(e) => form.setData('expected_result', e.target.value)} />
                        </Field>
                    </div>
                </section>

                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="need-who">
                    <div>
                        <h2 id="need-who" className={sectionTitleCls}>{tt('needForm.whoTitle')}</h2>
                        <p className={mutedCls}>{tt('needForm.whoHelp')}</p>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <Field label={tt('needForm.targetGroup')} htmlFor="need-group" help={tt('needForm.targetGroupHelp')} error={form.errors.target_group} className="md:col-span-2">
                            <input id="need-group" className={inputCls} maxLength={255} required value={form.data.target_group} onChange={(e) => form.setData('target_group', e.target.value)} />
                        </Field>
                        <Field label={tt('needForm.maleCount')} htmlFor="need-male" error={form.errors.male_count}>
                            <input id="need-male" type="number" inputMode="numeric" min={0} max={5000} className={inputCls} required value={form.data.male_count} onChange={(e) => form.setData('male_count', e.target.value)} />
                        </Field>
                        <Field label={tt('needForm.femaleCount')} htmlFor="need-female" help={tt('needForm.totalPeople', { count: total })} error={form.errors.female_count}>
                            <input id="need-female" type="number" inputMode="numeric" min={0} max={5000} className={inputCls} required value={form.data.female_count} onChange={(e) => form.setData('female_count', e.target.value)} />
                        </Field>
                    </div>
                </section>

                <section className={cx(cardCls, 'space-y-4')} aria-labelledby="need-when">
                    <div>
                        <h2 id="need-when" className={sectionTitleCls}>{tt('needForm.whenTitle')}</h2>
                        <p className={mutedCls}>{tt('needForm.whenHelp')}</p>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <Field label={tt('common.priority')} htmlFor="need-priority" help={tt('needForm.priorityHelp')} error={form.errors.priority}>
                            <select id="need-priority" className={inputCls} required value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value as typeof form.data.priority)}>
                                {PRIORITIES.map((priority) => <option key={priority} value={priority}>{tt(`priority.${priority}`)}</option>)}
                            </select>
                        </Field>
                        <Field label={tt('needForm.preferredQuarter')} htmlFor="need-quarter" help={tt('needForm.quarterHelp', { year: round.budget_year })} error={form.errors.preferred_quarter}>
                            <select id="need-quarter" className={inputCls} value={form.data.preferred_quarter} onChange={(e) => form.setData('preferred_quarter', e.target.value)}>
                                <option value="">{tt('needForm.noPreference')}</option>
                                {QUARTERS.map((value) => <option key={value} value={value}>{tt('common.quarter', { number: value })}</option>)}
                            </select>
                        </Field>
                    </div>
                </section>

                <div className="flex flex-wrap items-center justify-end gap-2">
                    <span className={cx(mutedCls, 'me-auto text-xs')}>{tt('needForm.saveHelp')}</span>
                    <Link href={back} className={secondaryBtn}>{tt('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{tt('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
