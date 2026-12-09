import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import ConfirmationDialog from '@/Components/ConfirmationDialog';
import { AlertTriangle, CheckCircle, PencilIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, AttachmentList, BodyText, Field, Notice, Popup, cardCls, dangerBtn, labelCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useKnowledge,
    type ItemCard, type Revision,
} from '@/modules/knowledge-sharing/lib';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    knowledgeItem: ItemCard;
    knowledgeRevision: Revision;
    knowledgeState: { visible: boolean; is_author: boolean; marked: boolean; reported: boolean };
    knowledgeCan: { mark: boolean; report: boolean; edit: boolean; remove: boolean; restore: boolean };
}

/** One piece of shared knowledge: its text and files, the reader's mark and report, and the central institution's take-down. */
export default function Show({ knowledgeItem: item, knowledgeRevision: revision, knowledgeState: state, knowledgeCan: can }: Props): JSX.Element {
    const { kt, name } = useKnowledge();
    const [reporting, setReporting] = useState(false);
    const [removing, setRemoving] = useState(false);
    const [restoring, setRestoring] = useState(false);
    const [marking, setMarking] = useState(false);
    const reportForm = useForm({ reason: '' });
    const removeForm = useForm({ reason: '' });

    const sendReport = (event: FormEvent) => {
        event.preventDefault();
        reportForm.post(route('knowledge-sharing.report', item.id), { preserveScroll: true, onSuccess: () => { reportForm.reset(); setReporting(false); } });
    };
    const takeDown = (event: FormEvent) => {
        event.preventDefault();
        removeForm.post(route('knowledge-sharing.remove', item.id), { onSuccess: () => { removeForm.reset(); setRemoving(false); } });
    };
    const mark = () => router.post(route('knowledge-sharing.helpful', item.id), {}, { preserveScroll: true, onStart: () => setMarking(true), onFinish: () => setMarking(false) });

    return (
        <AuthenticatedLayout header={<PageHeader title={revision.title} backHref={route('knowledge-sharing.index')} />}>
            <Head title={revision.title} />
            <div className="mx-auto max-w-4xl space-y-4 pb-4">
                <ActionErrors except={['reason']} />
                {item.removed_at && <Notice tone="danger" role="alert">{kt('show.removed', { reason: item.removal_reason ?? '—' })}</Notice>}
                {!state.visible && !item.removed_at && <Notice tone="warning">{kt('show.notPublished')}</Notice>}
                {state.is_author && <Notice>{kt('show.ownNote')}</Notice>}

                <section className={cx(cardCls, 'space-y-4')}>
                    <dl className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div><dt className={labelCls}>{kt('fields.category')}</dt><dd>{name(revision.category)}</dd></div>
                        <div>
                            <dt className={labelCls}>{kt('fields.sharedAs')}</dt>
                            <dd><span className={badgeClassName(item.shared_as === 'institution' ? 'info' : 'neutral')}>{kt(`sharedAs.${item.shared_as}Short`)}</span></dd>
                        </div>
                        <div><dt className={labelCls}>{kt('fields.author')}</dt><dd>{item.author ?? '—'}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.institution')}</dt><dd>{name(item.organization)}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.publishedOn')}</dt><dd>{item.published_at ? <LocalizedDateDisplay value={item.published_at} /> : '—'}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.reference')}</dt><dd className="font-mono text-xs">{item.reference_number}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.views')}</dt><dd>{item.view_count}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.helpful')}</dt><dd>{item.helpful_count}</dd></div>
                    </dl>
                    {revision.summary && <p className={cx(mutedCls, 'border-t border-(--app-border) pt-4')}>{revision.summary}</p>}
                </section>

                <section className={cardCls}>
                    <BodyText text={revision.body} />
                </section>

                {revision.attachments.length > 0 && (
                    <section className={cx(cardCls, 'space-y-3')}>
                        <h2 className={sectionTitleCls}>{kt('show.attachments')}</h2>
                        <AttachmentList attachments={revision.attachments} />
                    </section>
                )}

                {state.reported && <Notice>{kt('show.reported')}</Notice>}

                <div className="flex flex-wrap justify-end gap-2">
                    {can.report && !state.reported && (
                        <button type="button" className={cx(secondaryBtn, 'gap-2')} onClick={() => setReporting(true)}>
                            <AlertTriangle className="h-4 w-4" aria-hidden />{kt('show.report')}
                        </button>
                    )}
                    {can.edit && (
                        <Link href={route('knowledge-sharing.mine.edit', item.id)} className={cx(secondaryBtn, 'gap-2')}>
                            <PencilIcon className="h-4 w-4" aria-hidden />{kt(state.visible ? 'show.newVersion' : 'common.edit')}
                        </Link>
                    )}
                    {can.restore && <button type="button" className={secondaryBtn} onClick={() => setRestoring(true)}>{kt('show.restore')}</button>}
                    {can.remove && <button type="button" className={dangerBtn} onClick={() => setRemoving(true)}>{kt('show.remove')}</button>}
                    {can.mark && (
                        <button type="button" className={cx(state.marked ? secondaryBtn : primaryBtn, 'gap-2')} onClick={mark} disabled={marking} aria-pressed={state.marked}>
                            <CheckCircle className="h-4 w-4" aria-hidden />{kt(state.marked ? 'show.unmark' : 'show.helped')}
                        </button>
                    )}
                </div>
            </div>

            <Popup show={reporting} onClose={() => { setReporting(false); reportForm.clearErrors(); }} title={kt('show.reportTitle')} subtitle={revision.title}>
                <form onSubmit={sendReport} className="space-y-4">
                    <Notice>{kt('show.reportHelp')}</Notice>
                    <Field label={kt('show.reportReason')} htmlFor="ks-report-reason" error={reportForm.errors.reason} required>
                        <textarea id="ks-report-reason" rows={4} maxLength={1000} className={textareaCls} value={reportForm.data.reason} onChange={(e) => reportForm.setData('reason', e.target.value)} />
                    </Field>
                    <div className="flex flex-wrap justify-end gap-3">
                        <button type="button" className={secondaryBtn} onClick={() => setReporting(false)}>{kt('common.cancel')}</button>
                        <button type="submit" className={primaryBtn} disabled={reportForm.processing || reportForm.data.reason.trim().length < 5}>{kt('show.reportSend')}</button>
                    </div>
                </form>
            </Popup>

            <Popup show={removing} onClose={() => { setRemoving(false); removeForm.clearErrors(); }} title={kt('show.removeTitle')} subtitle={revision.title}>
                <form onSubmit={takeDown} className="space-y-4">
                    <Notice tone="warning">{kt('show.removeHelp')}</Notice>
                    <Field label={kt('common.reason')} htmlFor="ks-remove-reason" error={removeForm.errors.reason} required>
                        <textarea id="ks-remove-reason" rows={4} maxLength={1000} className={textareaCls} value={removeForm.data.reason} onChange={(e) => removeForm.setData('reason', e.target.value)} />
                    </Field>
                    <div className="flex flex-wrap justify-end gap-3">
                        <button type="button" className={secondaryBtn} onClick={() => setRemoving(false)}>{kt('common.cancel')}</button>
                        <button type="submit" className={dangerBtn} disabled={removeForm.processing || removeForm.data.reason.trim().length < 5}>{kt('show.removeConfirm')}</button>
                    </div>
                </form>
            </Popup>

            <ConfirmationDialog open={restoring} onClose={() => setRestoring(false)}
                title={kt('show.restoreTitle')} description={kt('show.restoreDescription')} confirmLabel={kt('show.restore')} cancelLabel={kt('common.cancel')}
                onConfirm={() => router.post(route('knowledge-sharing.restore', item.id), {}, { preserveScroll: true, onFinish: () => setRestoring(false) })} />
        </AuthenticatedLayout>
    );
}
