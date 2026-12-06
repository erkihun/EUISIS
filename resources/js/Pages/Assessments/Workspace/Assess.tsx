import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Details, Field, FieldError, Section, formatScore, textareaCls, pageCls, primaryBtn, secondaryBtn } from '@/Components/performance/ui';
// The workspace strings use ":name" placeholders, so they take the workspace kit's fill (performance/ui's takes "{name}").
import { DeadlineBadge, fill, usePick } from '@/Components/assessmentWorkspace/kit';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

const AUTOSAVE_MS = 3000;
// Errors shown next to a criterion; everything else goes in the page-level alert.
const isCriterionError = (key: string) => key === 'answers' || /^(answers|comments|evidence)\./.test(key);

type Option = { id: string; label_en: string | null; label_am: string | null; description_en: string | null; description_am: string | null; score: string };
type Criterion = { id: string; title_en: string; title_am: string | null; description_en: string | null; description_am: string | null; max_score: string | null; is_required: boolean; comment_mode: 'disabled' | 'optional' | 'required'; evidence_mode: 'disabled' | 'optional' | 'required'; options: Option[] };
type Definition = { id: string; name_en: string; name_am: string | null; instructions_en: string | null; instructions_am: string | null; show_option_scores: boolean; sections: { id: string; title_en: string; title_am: string | null; description_en: string | null; description_am: string | null; max_score: string | null; criteria: Criterion[] }[] };
type Props = { definition: Definition; response: { id: string; status: string; evaluator_type: string; lock_version: number; return_reason: string | null; due_at: string | null; deadline: string | null; submitted_at: string | null; answers: Record<string, string>; comments: Record<string, string>; evidence: Record<string, { id: string; original_name: string; size: number }[]> }; employee: { name?: string; name_en?: string; number?: string; organization?: string; organization_am?: string; unit?: string; unit_am?: string; position?: string; position_am?: string; grade?: string }; period: { start: string; end: string }; cycle: { code?: string; name_en?: string; name_am?: string; late_submission_policy?: string | null } | null; blocked: string | null; can: { edit: boolean; submit: boolean; conflict: boolean }; evidence: { mimes: string[]; max_kb: number } };

export default function Assess({ definition, response, employee, period, cycle, blocked, can, evidence }: Props) {
    const { t } = useLocale(); const pick = usePick();
    const [answers, setAnswers] = useState<Record<string, string>>(response.answers);
    const [comments, setComments] = useState<Record<string, string>>(response.comments);
    // The lock version lives in a ref: autosave, manual save and submit must
    // always send the latest one, and a server round trip (refused submission,
    // evidence upload) brings the authoritative value back in the props.
    const lockRef = useRef(response.lock_version); const revision = useRef(0); const inFlight = useRef(false); const submitting = useRef(false);
    useEffect(() => { lockRef.current = response.lock_version; }, [response.lock_version]);
    const [saveState, setSaveState] = useState<'saved' | 'unsaved' | 'saving' | 'failed'>('saved'); const [errors, setErrors] = useState<Record<string, string>>({}); const [lateReason, setLateReason] = useState(''); const [showConfirm, setShowConfirm] = useState(false);
    const criteria = useMemo(() => definition.sections.flatMap((section) => section.criteria), [definition]);
    const required = criteria.filter((criterion) => criterion.is_required); const answered = required.filter((criterion) => !!answers[criterion.id]).length;
    const updateAnswer = (criterionId: string, optionId: string) => { revision.current++; setAnswers((current) => ({ ...current, [criterionId]: optionId })); setSaveState('unsaved'); };
    const updateComment = (criterionId: string, value: string) => { revision.current++; setComments((current) => ({ ...current, [criterionId]: value })); setSaveState('unsaved'); };
    const save = async (manual = false) => {
        if (!can.edit || inFlight.current || submitting.current) return;
        inFlight.current = true; const savedRevision = revision.current; setSaveState('saving'); if (manual) setErrors({});
        try {
            const result = await window.axios.post<{ lock_version: number }>(route('assessment-workspace.draft', response.id), { answers, comments, lock_version: lockRef.current });
            lockRef.current = result.data.lock_version; setSaveState(revision.current === savedRevision ? 'saved' : 'unsaved');
        } catch (error: any) {
            setSaveState('failed'); setErrors(error?.response?.data?.errors ?? { response: error?.response?.data?.message ?? t('assessmentWorkspace.form.saveFailed') });
        } finally { inFlight.current = false; }
    };
    // Autosave a few seconds after the last change.
    useEffect(() => { if (!can.edit || saveState !== 'unsaved') return; const timer = window.setTimeout(() => void save(), AUTOSAVE_MS); return () => window.clearTimeout(timer); }, [answers, comments, saveState]); // eslint-disable-line react-hooks/exhaustive-deps
    // Warn before leaving with unsaved answers (browser close/reload and in-app links).
    const dirty = can.edit && saveState !== 'saved';
    useEffect(() => {
        if (!dirty) return;
        const onUnload = (event: BeforeUnloadEvent) => { event.preventDefault(); event.returnValue = ''; };
        window.addEventListener('beforeunload', onUnload);
        const off = router.on('before', (event) => {
            const visit = event.detail.visit;
            // Partial reloads of this same page (the notification bell) are not navigation.
            if (visit.method !== 'get' || visit.only.length > 0 || visit.url.pathname === window.location.pathname) return;
            if (!window.confirm(t('assessmentWorkspace.form.leaveWarning'))) event.preventDefault();
        });
        return () => { window.removeEventListener('beforeunload', onUnload); off(); };
    }, [dirty]); // eslint-disable-line react-hooks/exhaustive-deps
    const submit = () => { if (answered !== required.length) { setErrors({ answers: fill(t('assessmentWorkspace.form.unansweredError'), { count: required.length - answered }) }); return; } setShowConfirm(true); };
    const confirmSubmit = () => {
        if (inFlight.current) return; // a save is finishing; the button is enabled again right after
        setShowConfirm(false); submitting.current = true;
        router.post(route('assessment-workspace.submit', response.id), { answers, comments, lock_version: lockRef.current, late_reason: lateReason || null }, {
            preserveScroll: true,
            // The server saves the answers as a draft before validating, so a refused submission is saved work.
            onError: (next) => { setErrors(next); setSaveState(next.lock_version || next.response ? 'failed' : 'saved'); if (next.late_reason) setShowConfirm(true); },
            onFinish: () => { submitting.current = false; },
        });
    };
    const generalErrors = Object.entries(errors).filter(([key]) => !isCriterionError(key) && !(showConfirm && key === 'late_reason')).map(([, message]) => message);
    const saveLabel = saveState === 'saving' ? t('assessmentWorkspace.form.saving') : saveState === 'saved' ? t('assessmentWorkspace.form.saved') : saveState === 'failed' ? t('assessmentWorkspace.form.saveFailed') : t('assessmentWorkspace.form.unsaved');
    const title = pick(definition.name_en, definition.name_am);
    return <AuthenticatedLayout header={<PageHeader title={title} backHref={route('assessment-workspace.index')} />}>
        <Head title={title} />
        <div className={`${pageCls} pb-6`}>
            {blocked && <div role="alert" className="rounded-panel border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">{t('assessmentWorkspace.form.blocked').replace(':code', blocked)}</div>}
            {response.status === 'returned' && <div className="rounded-panel border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"><p className="font-semibold">{t('assessmentWorkspace.form.returned')}</p><p>{t('assessmentWorkspace.form.returnedHelp')} {response.return_reason}</p></div>}
            <Section title={t('assessmentWorkspace.context.title')}><Details items={[[t('assessmentWorkspace.context.name'), employee.name || employee.name_en], [t('assessmentWorkspace.context.number'), employee.number], [t('assessmentWorkspace.context.organization'), pick(employee.organization, employee.organization_am)], [t('assessmentWorkspace.context.unit'), pick(employee.unit, employee.unit_am)], [t('assessmentWorkspace.context.position'), pick(employee.position, employee.position_am)], [t('assessmentWorkspace.context.grade'), employee.grade], [t('assessmentWorkspace.context.period'), <><LocalizedDateDisplay value={period.start} /> – <LocalizedDateDisplay value={period.end} /></>], [t('assessmentWorkspace.context.cycle'), cycle ? pick(cycle.name_en, cycle.name_am) : '—'], [t('assessmentWorkspace.context.evaluatorType'), t(`assessmentWorkspace.evaluatorTypes.${response.evaluator_type}`)], [t('assessmentWorkspace.context.dueDate'), response.due_at ? <><LocalizedDateDisplay value={response.due_at} /> <DeadlineBadge value={response.deadline} /></> : '—']]} /></Section>
            {pick(definition.instructions_en, definition.instructions_am) && <Section title={t('assessmentWorkspace.form.instructions')}><p className="whitespace-pre-line text-sm leading-6 text-(--app-foreground)">{pick(definition.instructions_en, definition.instructions_am)}</p></Section>}
            {generalErrors.length > 0 && <div role="alert" className="rounded-panel border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40"><p className="font-semibold">{t('assessmentWorkspace.form.problems')}</p><ul className="mt-1 list-disc ps-5">{generalErrors.map((message) => <li key={message}>{message}</li>)}</ul></div>}
            {errors.answers && <div role="alert" className="rounded-panel border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40">{errors.answers}</div>}
            {definition.sections.map((section, sectionIndex) => <Section key={section.id} title={`${sectionIndex + 1}. ${pick(section.title_en, section.title_am)}`} description={pick(section.description_en, section.description_am) || undefined}><div className="space-y-6">{section.criteria.map((criterion, criterionIndex) => <CriterionCard key={criterion.id} criterion={criterion} number={`${sectionIndex + 1}.${criterionIndex + 1}`} answer={answers[criterion.id] ?? ''} comment={comments[criterion.id] ?? ''} disabled={!can.edit} showScores={definition.show_option_scores} onAnswer={updateAnswer} onComment={updateComment} errors={errors} response={response} evidence={evidence} />)}</div></Section>)}
            {can.edit && <div className="sticky bottom-0 z-20 -mx-4 border-t border-(--app-border) bg-[color-mix(in_srgb,var(--app-surface)_95%,transparent)] p-3 backdrop-blur-sm sm:mx-0 sm:rounded-panel sm:border"><div className="flex flex-wrap items-center justify-between gap-3"><span role="status" className="text-sm text-(--app-muted-foreground)">{fill(t('assessmentWorkspace.form.answered'), { answered, required: required.length })} · {saveLabel}</span><div className="flex gap-2"><button type="button" className={secondaryBtn} disabled={saveState === 'saving'} onClick={() => void save(true)}>{t('assessmentWorkspace.form.saveDraft')}</button><button type="button" className={primaryBtn} disabled={!can.submit || saveState === 'saving'} onClick={submit}>{t('assessmentWorkspace.form.submit')}</button></div></div></div>}
            {can.conflict && <Conflict responseId={response.id} />}
            {showConfirm && <div className="fixed inset-0 z-30 grid place-items-center bg-slate-950/50 p-4"><div role="dialog" aria-modal="true" className="w-full max-w-lg rounded-panel bg-(--app-surface) p-6 shadow-xl"><h2 className="text-lg font-semibold">{t('assessmentWorkspace.form.confirmTitle')}</h2><p className="mt-2 text-sm text-(--app-muted-foreground)">{fill(t('assessmentWorkspace.form.confirmBody'), { employee: employee.name || employee.name_en || '', form: title, cycle: cycle ? pick(cycle.name_en, cycle.name_am) : '—' })}</p>{response.deadline === 'overdue' && cycle?.late_submission_policy === 'allow_with_reason' && <Field className="mt-4" label={t('assessmentWorkspace.form.lateReason')} error={errors.late_reason}><textarea required rows={2} className={textareaCls} value={lateReason} onChange={(event) => setLateReason(event.target.value)} /></Field>}<div className="mt-5 flex justify-end gap-2"><button className={secondaryBtn} onClick={() => setShowConfirm(false)}>{t('assessmentWorkspace.form.cancel')}</button><button className={primaryBtn} onClick={confirmSubmit}>{t('assessmentWorkspace.form.submit')}</button></div></div></div>}
        </div>
    </AuthenticatedLayout>;
}

function CriterionCard({ criterion, number, answer, comment, disabled, showScores, onAnswer, onComment, errors, response, evidence }: { criterion: Criterion; number: string; answer: string; comment: string; disabled: boolean; showScores: boolean; onAnswer: (criterion: string, option: string) => void; onComment: (criterion: string, value: string) => void; errors: Record<string, string>; response: Props['response']; evidence: Props['evidence'] }) {
    const pick = usePick(); const { t } = useLocale(); const { confirm } = useConfirm(); const upload = useForm<{ criterion_id: string; file: File | null }>({ criterion_id: criterion.id, file: null });
    const label = criterion.comment_mode === 'required' ? t('assessmentWorkspace.form.commentRequired') : t('assessmentWorkspace.form.commentOptional');
    return <fieldset disabled={disabled} className="rounded-card border border-(--app-border) p-4"><legend className="px-1 text-base font-semibold">{number} {pick(criterion.title_en, criterion.title_am)} {criterion.is_required && <span className="text-red-600">*</span>}</legend>{pick(criterion.description_en, criterion.description_am) && <p className="mt-2 whitespace-pre-line text-sm leading-6 text-(--app-muted-foreground)">{pick(criterion.description_en, criterion.description_am)}</p>}{criterion.max_score && <p className="mt-2 text-xs text-(--app-muted-foreground)">{fill(t('assessmentWorkspace.form.maxScore'), { score: formatScore(criterion.max_score) })}</p>}<div className="mt-3 space-y-2">{criterion.options.map((option) => <label key={option.id} className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm ${answer === option.id ? 'border-primary bg-primary-light/40' : 'border-(--app-border)'}`}><input type="radio" checked={answer === option.id} onChange={() => onAnswer(criterion.id, option.id)} className="mt-1" /><span className="min-w-0 flex-1"><span className="block font-medium">{pick(option.label_en, option.label_am)}</span>{pick(option.description_en, option.description_am) && <span className="block text-(--app-muted-foreground)">{pick(option.description_en, option.description_am)}</span>}</span>{showScores && <span className="tabular-nums text-(--app-muted-foreground)">{formatScore(option.score)}</span>}</label>)}</div><FieldError message={errors[`answers.${criterion.id}`]} />{criterion.comment_mode !== 'disabled' && <Field className="mt-4" label={label} error={errors[`comments.${criterion.id}`]}><textarea required={criterion.comment_mode === 'required'} rows={3} maxLength={5000} className={textareaCls} value={comment} onChange={(event) => onComment(criterion.id, event.target.value)} /></Field>}{criterion.evidence_mode !== 'disabled' && <div className="mt-4"><p className="text-sm font-medium">{criterion.evidence_mode === 'required' ? t('assessmentWorkspace.form.evidenceRequired') : t('assessmentWorkspace.form.evidence')}</p><p className="mt-1 text-xs text-(--app-muted-foreground)">{fill(t('assessmentWorkspace.form.evidenceHelp'), { types: evidence.mimes.join(', '), size: Math.round(evidence.max_kb / 1024) })}</p>{(response.evidence[criterion.id] ?? []).map((file) => <p key={file.id} className="mt-2 flex flex-wrap items-center gap-3 text-sm"><a className="text-primary" href={route('assessment-workspace.evidence.download', file.id)}>{file.original_name}</a>{!disabled && <button type="button" className="text-red-700 underline dark:text-red-300" onClick={async () => { const { confirmed } = await confirm({ title: t('assessmentWorkspace.form.removeEvidenceConfirm'), confirmLabel: t('common.delete'), variant: 'danger' }); if (confirmed) router.delete(route('assessment-workspace.evidence.destroy', file.id), { preserveScroll: true }); }}>{t('assessmentWorkspace.form.removeEvidence')}</button>}</p>)}<form className="mt-2 flex gap-2" onSubmit={(event) => { event.preventDefault(); upload.post(route('assessment-workspace.evidence.store', response.id), { preserveScroll: true, forceFormData: true }); }}><input type="file" accept={evidence.mimes.map((mime) => `.${mime}`).join(',')} onChange={(event) => upload.setData('file', event.target.files?.[0] ?? null)} /><button className={secondaryBtn} disabled={!upload.data.file || upload.processing}>{t('assessmentWorkspace.form.upload')}</button></form><FieldError message={upload.errors.file ?? upload.errors.criterion_id} /><FieldError message={errors[`evidence.${criterion.id}`]} /></div>}</fieldset>;
}

function Conflict({ responseId }: { responseId: string }) { const { t } = useLocale(); const [open, setOpen] = useState(false); const form = useForm({ reason: '' }); if (!open) return <button type="button" className="text-sm text-(--app-muted-foreground) underline" onClick={() => setOpen(true)}>{t('assessmentWorkspace.form.conflict')}</button>; return <Section title={t('assessmentWorkspace.form.conflict')} description={t('assessmentWorkspace.form.conflictHelp')}><form onSubmit={(event) => { event.preventDefault(); form.post(route('assessment-workspace.conflict', responseId)); }}><Field label={t('assessmentWorkspace.form.conflictReason')} error={form.errors.reason}><textarea required rows={3} className={textareaCls} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} /></Field><div className="mt-3 flex gap-2"><button className={primaryBtn} disabled={form.processing}>{t('assessmentWorkspace.form.sendConflict')}</button><button type="button" className={secondaryBtn} onClick={() => setOpen(false)}>{t('assessmentWorkspace.form.cancel')}</button></div></form></Section>; }
