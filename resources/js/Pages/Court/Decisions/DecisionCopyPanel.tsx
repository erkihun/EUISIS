import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import { Alert, Button, Select, badgeClassName, buttonClassName, cx, inputClassName } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { DecisionCopyPartyRow, DecisionCopyState, DecisionCopySummary } from '@/court/types/decisions';

/**
 * The copy of a decision (ADR 0050): the last day for it to reach the two sides
 * (five working days from the decision, on the system's working calendar), who
 * has received it and when, and the registry's form to record a delivery.
 */

export const COPY_TONES: Record<DecisionCopyState, 'neutral' | 'info' | 'danger' | 'success' | 'warning'> = {
    not_given: 'neutral', pending: 'info', overdue: 'danger', delivered: 'success', delivered_late: 'warning',
};

const today = (): string => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

export default function DecisionCopyPanel({ decisionId, copy, approved, canRecord }: { decisionId: number; copy: DecisionCopySummary; approved: boolean; canRecord: boolean }) {
    const { t } = useLocale();
    const c = (key: string) => t(`cm.decision_copies.${key}`);
    const days = (text: string, count: number) => text.replace(':days', String(count));

    return (
        <section className="space-y-4 rounded-control border border-(--app-border) p-4" aria-labelledby="decision-copy-heading">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 id="decision-copy-heading" className="text-base font-semibold text-(--app-foreground)">{c('heading')}</h2>
                    <p className="mt-1 max-w-3xl text-xs text-(--app-muted-foreground)">{days(c('help'), copy.working_days)}</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <span className={badgeClassName(COPY_TONES[copy.state])}>{c(`states.${copy.state}`)}</span>
                    {copy.state === 'overdue' && <span className="text-xs font-medium text-red-700 dark:text-red-400">{days(c('overdue_by'), copy.working_days_late)}</span>}
                </div>
            </div>

            {copy.state === 'not_given'
                ? <p className="text-sm text-(--app-muted-foreground)">{c('not_given')}</p>
                : <>
                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <div className="rounded-control border border-(--app-border) bg-(--app-surface-muted) p-3">
                            <dt className="text-xs text-(--app-muted-foreground)">{c('given_on')}</dt>
                            <dd className="mt-1 font-semibold text-(--app-foreground)"><LocalizedDateDisplay value={copy.given_on} /></dd>
                        </div>
                        <div className="rounded-control border border-(--app-border) bg-(--app-surface-muted) p-3">
                            <dt className="text-xs text-(--app-muted-foreground)">{c('due_on')}</dt>
                            <dd className="mt-1 font-semibold text-(--app-foreground)"><LocalizedDateDisplay value={copy.due_on} /></dd>
                        </div>
                    </dl>
                    {!approved && <Alert tone="warning" className="text-xs">{c('needs_approval')}</Alert>}
                    <div className="grid gap-3 md:grid-cols-2">
                        {copy.parties.map((party) => <PartyCopy key={party.party} decisionId={decisionId} party={party} givenOn={copy.given_on} appealDays={copy.appeal_days} canRecord={canRecord} />)}
                    </div>
                </>}
        </section>
    );
}

/** One side: whether the copy reached it, how and when, the appeal date that follows, and the form to record it. */
function PartyCopy({ decisionId, party, givenOn, appealDays, canRecord }: { decisionId: number; party: DecisionCopyPartyRow; givenOn: string | null; appealDays: number; canRecord: boolean }) {
    const { t } = useLocale();
    const c = (key: string) => t(`cm.decision_copies.${key}`);
    const [open, setOpen] = useState(false);
    const form = useForm({
        party: party.party,
        delivered_on: party.delivered_on ?? today(),
        method: party.method === 'letter' ? 'letter' : 'in_person',
        recipient_name: party.recipient_name ?? '',
        note: party.note ?? '',
    });
    const delivered = party.delivered_on !== null;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('court.decisions.copies.store', decisionId), { preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    const error = (key: 'party' | 'delivered_on' | 'method' | 'recipient_name' | 'note') => form.errors[key]
        ? <p role="alert" className="mt-1 text-xs text-red-600 dark:text-red-400">{form.errors[key]}</p> : null;
    const id = `decision-copy-${party.party}`;

    return (
        <div className="space-y-2 rounded-control border border-(--app-border) bg-(--app-surface-muted) p-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-medium text-(--app-foreground)">{c(`parties.${party.party}`)}</p>
                {delivered
                    ? <span className={badgeClassName(party.on_time === false ? 'warning' : 'success')}>
                        {party.on_time === false ? c('late_by').replace(':days', String(party.working_days_late)) : c('on_time')}
                    </span>
                    : <span className={badgeClassName('neutral')}>{c('not_delivered')}</span>}
            </div>

            {delivered && <dl className="space-y-1 text-(--app-foreground)">
                <div className="flex flex-wrap gap-x-2"><dt className="text-(--app-muted-foreground)">{c('delivered_on')}:</dt><dd><LocalizedDateDisplay value={party.delivered_on} /> · {party.method ? c(`methods.${party.method}`) : '—'}</dd></div>
                {party.recipient_name && <div className="flex flex-wrap gap-x-2"><dt className="text-(--app-muted-foreground)">{c('received_by')}:</dt><dd>{party.recipient_name}</dd></div>}
                {party.recorded_by && <div className="flex flex-wrap gap-x-2"><dt className="text-(--app-muted-foreground)">{c('recorded_by')}:</dt><dd>{party.recorded_by}</dd></div>}
                {party.note && <p className="whitespace-pre-line text-xs text-(--app-muted-foreground)">{party.note}</p>}
                <div className="mt-2 border-t border-(--app-border) pt-2 text-xs">
                    <dt className="text-(--app-muted-foreground)">{c('appeal_until').replace(':days', String(appealDays))}</dt>
                    <dd className="mt-0.5 font-semibold"><LocalizedDateDisplay value={party.appeal_until} /></dd>
                </div>
            </dl>}

            {canRecord && !open && <button type="button" className={buttonClassName({ variant: delivered ? 'outline' : 'primary', size: 'sm' })} onClick={() => setOpen(true)}>
                {delivered ? c('correct') : c('record')}
            </button>}

            {canRecord && open && <form onSubmit={submit} className="space-y-3 border-t border-(--app-border) pt-3">
                <div>
                    <label htmlFor={`${id}-date`} className="mb-1 block text-xs font-medium text-(--app-foreground)">{c('fields.delivered_on')}</label>
                    <LocalizedDatePicker id={`${id}-date`} required className={cx(inputClassName, 'w-full')} value={form.data.delivered_on} onChange={(date) => form.setData('delivered_on', date)} />
                    {givenOn && <p className="mt-1 text-xs text-(--app-muted-foreground)">{c('given_on')}: <LocalizedDateDisplay value={givenOn} /></p>}
                    {error('delivered_on')}
                </div>
                <div>
                    <label htmlFor={`${id}-method`} className="mb-1 block text-xs font-medium text-(--app-foreground)">{c('fields.method')}</label>
                    <Select id={`${id}-method`} value={form.data.method} onChange={(event) => form.setData('method', event.target.value)} className="w-full">
                        <option value="in_person">{c('methods.in_person')}</option>
                        <option value="letter">{c('methods.letter')}</option>
                    </Select>
                    {error('method')}
                </div>
                <div>
                    <label htmlFor={`${id}-recipient`} className="mb-1 block text-xs font-medium text-(--app-foreground)">{c('fields.recipient_name')}</label>
                    <input id={`${id}-recipient`} type="text" maxLength={191} className={cx(inputClassName, 'w-full')} value={form.data.recipient_name} onChange={(event) => form.setData('recipient_name', event.target.value)} />
                    {error('recipient_name')}
                </div>
                <div>
                    <label htmlFor={`${id}-note`} className="mb-1 block text-xs font-medium text-(--app-foreground)">{c('fields.note')}</label>
                    <input id={`${id}-note`} type="text" maxLength={500} className={cx(inputClassName, 'w-full')} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
                    {error('note')}
                </div>
                {error('party')}
                <div className="flex flex-wrap justify-end gap-2">
                    <button type="button" className={buttonClassName({ variant: 'outline', size: 'sm' })} onClick={() => { form.reset(); form.clearErrors(); setOpen(false); }}>{c('cancel')}</button>
                    <Button type="submit" variant="primary" size="sm" loading={form.processing}>{c('save')}</Button>
                </div>
            </form>}
        </div>
    );
}
