import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { FilterField, FilterPanel, ListPagination, Table, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, CATEGORIES, Field, Figure, NeedStatusBadge, Notice, PRIORITIES, PriorityBadge, RoundStatusBadge, TitledTable,
    cardCls, inputCls, linkCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useTraining,
    type Institution, type NeedStatus, type Paginated, type TrainingNeed, type TrainingRound,
} from '@/modules/training/lib';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

type Totals = Partial<Record<NeedStatus, { needs: number; male: number; female: number }>>;
type Action = 'accept' | 'return' | 'decline';

interface Props {
    trainingRound: TrainingRound;
    trainingNeeds: Paginated<TrainingNeed>;
    trainingTotals: Totals;
    trainingInstitutions: Institution[];
    trainingPrograms: { id: string; title: string; category: string }[];
    trainingFilters: { status: string; category: string; priority: string; organization: string; search: string };
}

/** One needs round as the training unit sees it: everything the institutions sent, and the decision on each need. */
export default function RoundShow({ trainingRound: round, trainingNeeds: needs, trainingTotals: totals, trainingInstitutions: institutions, trainingPrograms: programs, trainingFilters: filters }: Props): JSX.Element {
    const { tt, name, period, quarter, people } = useTraining();
    const [draft, setDraft] = useState(filters);
    const [selected, setSelected] = useState<string[]>([]);
    const [toggle, setToggle] = useState<'open' | 'close' | null>(null);
    const [busy, setBusy] = useState(false);
    const form = useForm<{ action: Action; needs: string[]; program_id: string; program_title: string; program_category: string; note: string }>({
        action: 'accept', needs: [], program_id: '', program_title: '', program_category: '', note: '',
    });

    const waiting = needs.data.filter((need) => need.status === 'submitted');
    const chosen = waiting.filter((need) => selected.includes(need.id));
    const allChosen = waiting.length > 0 && chosen.length === waiting.length;
    const figure = (status: NeedStatus) => totals[status] ?? { needs: 0, male: 0, female: 0 };
    const peopleOf = (status: NeedStatus) => tt('roundShow.peopleNote', { count: figure(status).male + figure(status).female });

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('training.rounds.show', round.id), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };
    const pick = (id: string) => {
        const need = needs.data.find((row) => row.id === id);
        // The first need chosen names the new training, until the unit writes its own.
        if (need && selected.length === 0 && form.data.program_title === '') {
            form.setData({ ...form.data, program_title: need.title, program_category: need.category });
        }
        setSelected((current) => (current.includes(id) ? current.filter((value) => value !== id) : [...current, id]));
    };
    const startNewProgram = () => {
        // One need chosen: its own name and field are the natural start for the training.
        const first = chosen[0];
        form.setData({ ...form.data, program_id: '', program_title: form.data.program_title || first?.title || '', program_category: form.data.program_category || first?.category || '' });
    };
    const decide = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            action: data.action,
            needs: chosen.map((need) => need.id),
            ...(data.action === 'accept'
                ? (data.program_id ? { program_id: data.program_id } : { program_title: data.program_title, program_category: data.program_category })
                : {}),
            note: data.note,
        }));
        form.post(route('training.rounds.decide', round.id), { preserveScroll: true, onSuccess: () => { setSelected([]); form.reset(); } });
    };
    const runToggle = () => {
        if (!toggle) return;
        router.post(route(`training.rounds.${toggle}`, round.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setToggle(null); } });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={round.title} description={tt('roundShow.description', { year: round.budget_year, period: period(round.opens_on, round.closes_on) })}
                backHref={route('training.rounds.index')} actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <RoundStatusBadge round={round} />
                        <Link href={route('training.rounds.edit', round.id)} className={secondaryBtn}>{tt('common.edit')}</Link>
                        {round.status === 'open'
                            ? <button type="button" className={secondaryBtn} onClick={() => setToggle('close')}>{tt('rounds.closeRound')}</button>
                            : <button type="button" className={primaryBtn} onClick={() => setToggle('open')}>{tt('rounds.openRound')}</button>}
                    </div>
                } />
        }>
            <Head title={round.title} />
            <div className="space-y-4 pb-4">
                <ActionErrors except={['program_id', 'program_title', 'program_category', 'note']} />
                {round.status === 'draft' && <Notice tone="warning">{tt('roundShow.draftNotice')}</Notice>}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Figure label={tt('needStatus.submitted')} value={figure('submitted').needs} note={peopleOf('submitted')} />
                    <Figure label={tt('needStatus.accepted')} value={figure('accepted').needs} note={peopleOf('accepted')} />
                    <Figure label={tt('needStatus.returned')} value={figure('returned').needs} note={peopleOf('returned')} />
                    <Figure label={tt('needStatus.declined')} value={figure('declined').needs} note={peopleOf('declined')} />
                </div>

                <FilterPanel onSubmit={apply} onReset={() => router.get(route('training.rounds.show', round.id))} hasActiveFilters={Object.values(filters).some((value) => value !== '')}>
                    <FilterField label={tt('common.search')} wide>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={tt('common.institution')}>
                        <select className={inputCls} value={draft.organization} onChange={(e) => setDraft({ ...draft, organization: e.target.value })}>
                            <option value="">{tt('common.all')}</option>
                            {institutions.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={tt('common.status')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="">{tt('common.all')}</option>
                            {(['submitted', 'accepted', 'returned', 'declined'] as const).map((status) => <option key={status} value={status}>{tt(`needStatus.${status}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={tt('common.category')}>
                        <select className={inputCls} value={draft.category} onChange={(e) => setDraft({ ...draft, category: e.target.value })}>
                            <option value="">{tt('common.all')}</option>
                            {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={tt('common.priority')}>
                        <select className={inputCls} value={draft.priority} onChange={(e) => setDraft({ ...draft, priority: e.target.value })}>
                            <option value="">{tt('common.all')}</option>
                            {PRIORITIES.map((priority) => <option key={priority} value={priority}>{tt(`priority.${priority}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TitledTable title={tt('roundShow.needsTitle')} aside={chosen.length > 0 ? <span className={mutedCls}>{tt('roundShow.selected', { count: chosen.length })}</span> : undefined}>
                    {needs.data.length === 0 ? <EmptyState title={tt('roundShow.emptyTitle')} description={tt('roundShow.emptyDescription')} /> : (
                        <TableTools id="training-round-needs"><Table>
                            <THead>
                                <Tr>
                                    <Th className="w-10">
                                        <input type="checkbox" aria-label={tt('roundShow.selectAll')} disabled={waiting.length === 0} checked={allChosen}
                                            onChange={() => setSelected(allChosen ? [] : waiting.map((need) => need.id))} />
                                    </Th>
                                    <Th>{tt('common.institution')}</Th><Th>{tt('needForm.title')}</Th><Th>{tt('common.category')}</Th><Th>{tt('needForm.targetGroup')}</Th>
                                    <Th>{tt('needsRound.people')}</Th><Th>{tt('common.priority')}</Th><Th>{tt('needForm.preferredQuarter')}</Th><Th>{tt('common.status')}</Th><Th>{tt('needsRound.program')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {needs.data.map((need) => (
                                    <Tr key={need.id}>
                                        <Td>
                                            {need.status === 'submitted' && (
                                                <input type="checkbox" aria-label={tt('roundShow.select', { title: need.title })} checked={selected.includes(need.id)} onChange={() => pick(need.id)} />
                                            )}
                                        </Td>
                                        <Td>{name(need.organization)}</Td>
                                        <Td>
                                            <details>
                                                <summary className="cursor-pointer font-medium text-(--app-foreground)">{need.title}</summary>
                                                <div className={cx(mutedCls, 'mt-2 max-w-xl space-y-1 whitespace-pre-line')}>
                                                    <p><span className="font-medium">{tt('needForm.source')}:</span> {tt(`source.${need.source}`)}</p>
                                                    <p><span className="font-medium">{tt('needForm.gap')}:</span> {need.gap}</p>
                                                    {need.expected_result && <p><span className="font-medium">{tt('needForm.expectedResult')}:</span> {need.expected_result}</p>}
                                                    {need.decision_note && <p><span className="font-medium">{tt('needsRound.decision')}:</span> {need.decision_note}</p>}
                                                </div>
                                            </details>
                                        </Td>
                                        <Td>{tt(`category.${need.category}`)}</Td>
                                        <Td>{need.target_group}</Td>
                                        <Td className="whitespace-nowrap">{people(need)}</Td>
                                        <Td><PriorityBadge priority={need.priority} /></Td>
                                        <Td className="whitespace-nowrap">{quarter(need.preferred_quarter)}</Td>
                                        <Td><NeedStatusBadge status={need.status} /></Td>
                                        <Td>{need.program ? <Link href={route('training.programs.show', need.program.id)} className={linkCls}>{need.program.title}</Link> : '—'}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
                <ListPagination meta={needs} />

                {chosen.length > 0 && (
                    <form onSubmit={decide} className={cx(cardCls, 'space-y-4')} noValidate aria-labelledby="training-decide-title">
                        <div>
                            <h2 id="training-decide-title" className={sectionTitleCls}>{tt('roundShow.decideTitle', { count: chosen.length })}</h2>
                            <p className={mutedCls}>{tt('roundShow.decideHelp')}</p>
                        </div>
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            <Field label={tt('roundShow.decision')} htmlFor="decide-action">
                                <select id="decide-action" className={inputCls} value={form.data.action} onChange={(e) => form.setData('action', e.target.value as Action)}>
                                    {(['accept', 'return', 'decline'] as const).map((action) => <option key={action} value={action}>{tt(`roundShow.${action}`)}</option>)}
                                </select>
                            </Field>
                            {form.data.action === 'accept' ? (
                                <>
                                    <Field label={tt('roundShow.program')} htmlFor="decide-program" help={tt('roundShow.programHelp', { year: round.budget_year })} error={form.errors.program_id}>
                                        <select id="decide-program" className={inputCls} value={form.data.program_id}
                                            onChange={(e) => (e.target.value ? form.setData('program_id', e.target.value) : startNewProgram())}>
                                            <option value="">{tt('roundShow.programNew')}</option>
                                            {programs.map((program) => <option key={program.id} value={program.id}>{program.title}</option>)}
                                        </select>
                                    </Field>
                                    {!form.data.program_id && (
                                        <>
                                            <Field label={tt('roundShow.programTitle')} htmlFor="decide-title" error={form.errors.program_title}>
                                                <input id="decide-title" className={inputCls} maxLength={200} required value={form.data.program_title} onChange={(e) => form.setData('program_title', e.target.value)} />
                                            </Field>
                                            <Field label={tt('common.category')} htmlFor="decide-category" error={form.errors.program_category}>
                                                <select id="decide-category" className={inputCls} required value={form.data.program_category} onChange={(e) => form.setData('program_category', e.target.value)}>
                                                    <option value="">{tt('common.choose')}</option>
                                                    {CATEGORIES.map((category) => <option key={category} value={category}>{tt(`category.${category}`)}</option>)}
                                                </select>
                                            </Field>
                                        </>
                                    )}
                                </>
                            ) : null}
                            <Field label={tt(form.data.action === 'accept' ? 'roundShow.noteOptional' : 'roundShow.note')} htmlFor="decide-note"
                                help={form.data.action === 'accept' ? undefined : tt('roundShow.noteHelp')} error={form.errors.note} className="md:col-span-2 xl:col-span-4">
                                <textarea id="decide-note" className={textareaCls} rows={3} maxLength={500} required={form.data.action !== 'accept'} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                            </Field>
                        </div>
                        <div className="flex flex-wrap justify-end gap-2">
                            <button type="button" className={secondaryBtn} onClick={() => setSelected([])}>{tt('common.cancel')}</button>
                            <button type="submit" className={primaryBtn} disabled={form.processing}>{tt('roundShow.apply')}</button>
                        </div>
                    </form>
                )}
            </div>

            <ConfirmationDialog open={toggle !== null} onClose={() => setToggle(null)} loading={busy} onConfirm={runToggle} variant={toggle === 'close' ? 'warning' : 'default'}
                title={toggle ? tt(`rounds.${toggle}ConfirmTitle`) : ''} description={toggle ? tt(`rounds.${toggle}ConfirmBody`, { title: round.title }) : ''}
                confirmLabel={toggle ? tt(`rounds.${toggle}Round`) : undefined} cancelLabel={tt('common.cancel')} />
        </AuthenticatedLayout>
    );
}
