import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import ConfirmationDialog from '@/Components/ConfirmationDialog';
import PageHeader from '@/Components/PageHeader';
import { badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, AttachmentList, BodyText, Field, Notice, Popup, StatusBadge, cardCls, dangerBtn, labelCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useKnowledge,
    type ItemCard, type Revision,
} from '@/modules/knowledge-sharing/lib';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    knowledgeItem: ItemCard;
    knowledgeRevision: Revision;
    knowledgeReviewState: { is_update: boolean; has_published: boolean; is_own: boolean; author: string | null };
    knowledgeCan: { decide: boolean };
}

type Decision = 'return' | 'reject';

/** One version in front of the central reviewer: read it, then approve it, send it back or refuse it. */
export default function ReviewShow({ knowledgeItem: item, knowledgeRevision: revision, knowledgeReviewState: state, knowledgeCan: can }: Props): JSX.Element {
    const { kt, name } = useKnowledge();
    const [approving, setApproving] = useState(false);
    const [busy, setBusy] = useState(false);
    const [deciding, setDeciding] = useState<Decision | null>(null);
    const form = useForm({ comment: '' });
    const heading = kt('reviewShow.heading', { reference: item.reference_number });
    const waiting = revision.status === 'submitted';
    const closeDecision = () => { setDeciding(null); form.reset(); form.clearErrors(); };
    const decide = (event: FormEvent) => {
        event.preventDefault();
        if (deciding) form.post(route(deciding === 'return' ? 'knowledge-sharing.review.return' : 'knowledge-sharing.review.reject', revision.id), { onSuccess: closeDecision });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={heading} description={revision.title} backHref={route('knowledge-sharing.review.index')} />}>
            <Head title={heading} />
            <div className="mx-auto max-w-4xl space-y-4 pb-4">
                <ActionErrors except={['comment']} />
                {waiting && state.is_own && <Notice tone="warning">{kt('reviewShow.ownNotice')}</Notice>}
                {!waiting && <Notice>{kt('reviewShow.decided')}</Notice>}
                {waiting && state.has_published && (
                    <Notice>
                        {kt('reviewShow.updateNotice')}{' '}
                        <Link href={route('knowledge-sharing.show', item.id)} className="font-medium underline">{kt('reviewShow.openPublished')}</Link>
                    </Notice>
                )}

                <section className={cx(cardCls, 'space-y-4')}>
                    <h2 className={sectionTitleCls}>{revision.title}</h2>
                    <dl className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div><dt className={labelCls}>{kt('fields.status')}</dt><dd><StatusBadge status={revision.status} /></dd></div>
                        <div><dt className={labelCls}>{kt('review.kind')}</dt><dd>{kt(state.is_update ? 'review.kindUpdate' : 'review.kindNew')} · {kt('reviewShow.version', { number: revision.number })}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.category')}</dt><dd>{name(revision.category)}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.language')}</dt><dd>{kt(revision.language === 'en' ? 'fields.english' : 'fields.amharic')}</dd></div>
                        <div>
                            <dt className={labelCls}>{kt('fields.sharedAs')}</dt>
                            <dd><span className={badgeClassName(item.shared_as === 'institution' ? 'info' : 'neutral')}>{kt(`sharedAs.${item.shared_as}Short`)}</span></dd>
                        </div>
                        <div><dt className={labelCls}>{kt('fields.author')}</dt><dd>{state.author ?? '—'}</dd></div>
                        <div><dt className={labelCls}>{kt('fields.institution')}</dt><dd>{name(item.organization)}</dd></div>
                        <div>
                            <dt className={labelCls}>{kt('review.sentOn')}</dt>
                            <dd>
                                {revision.submitted_at ? <LocalizedDateDisplay value={revision.submitted_at} /> : '—'}
                                {revision.overdue && <span className={cx(badgeClassName('danger'), 'ms-2')}>{kt('review.overdue')}</span>}
                            </dd>
                        </div>
                        {revision.reviewed_at && <div><dt className={labelCls}>{kt('review.decidedOn')}</dt><dd><LocalizedDateDisplay value={revision.reviewed_at} /></dd></div>}
                        {revision.reviewer && <div><dt className={labelCls}>{kt('review.reviewer')}</dt><dd>{revision.reviewer}</dd></div>}
                        {revision.review_comment && <div className="sm:col-span-2"><dt className={labelCls}>{kt('common.reason')}</dt><dd>{revision.review_comment}</dd></div>}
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

                {can.decide && (
                    <div className="flex flex-wrap justify-end gap-2">
                        <button type="button" className={dangerBtn} onClick={() => setDeciding('reject')}>{kt('reviewShow.reject')}</button>
                        <button type="button" className={secondaryBtn} onClick={() => setDeciding('return')}>{kt('reviewShow.sendBack')}</button>
                        <button type="button" className={primaryBtn} onClick={() => setApproving(true)}>{kt('reviewShow.approve')}</button>
                    </div>
                )}
            </div>

            <ConfirmationDialog open={approving} onClose={() => setApproving(false)} loading={busy}
                title={kt('reviewShow.approveTitle')} description={kt('reviewShow.approveDescription')} confirmLabel={kt('reviewShow.approve')} cancelLabel={kt('common.cancel')}
                onConfirm={() => router.post(route('knowledge-sharing.review.approve', revision.id), {}, {
                    onStart: () => setBusy(true),
                    onFinish: () => { setBusy(false); setApproving(false); },
                })} />

            <Popup show={deciding !== null} onClose={closeDecision} title={kt(deciding === 'reject' ? 'reviewShow.rejectTitle' : 'reviewShow.sendBackTitle')} subtitle={revision.title}>
                <form onSubmit={decide} className="space-y-4">
                    <Notice tone={deciding === 'reject' ? 'warning' : 'info'}>{kt(deciding === 'reject' ? 'reviewShow.rejectHelp' : 'reviewShow.sendBackHelp')}</Notice>
                    <Field label={kt('common.reason')} htmlFor="ks-decision-comment" error={form.errors.comment} required>
                        <textarea id="ks-decision-comment" rows={4} maxLength={1000} className={textareaCls} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
                    </Field>
                    <div className="flex flex-wrap justify-end gap-3">
                        <button type="button" className={secondaryBtn} onClick={closeDecision}>{kt('common.cancel')}</button>
                        <button type="submit" className={deciding === 'reject' ? dangerBtn : primaryBtn} disabled={form.processing || form.data.comment.trim().length < 5}>{kt('reviewShow.confirm')}</button>
                    </div>
                </form>
            </Popup>
        </AuthenticatedLayout>
    );
}
