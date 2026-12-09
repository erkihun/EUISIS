import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, Notice, cardCls, inputCls, labelCls, mutedCls, primaryBtn, secondaryBtn, textareaCls, useKnowledge,
    type Bilingual, type Category, type Revision, type SharedAs,
} from '@/modules/knowledge-sharing/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import { type JSX } from 'react';

interface Props {
    knowledgeItem: { id: string; reference_number: string; shared_as: SharedAs; is_visible: boolean; was_published: boolean; revision: Revision | null } | null;
    knowledgeCategories: Category[];
    knowledgeInstitution: Bilingual | null;
    knowledgeCan: { individual: boolean; institution: boolean };
    knowledgeLimits: { max_files: number; max_kb: number; formats: string[]; accept: string };
}

const FIELDS = ['shared_as', 'title', 'summary', 'body', 'category_id', 'language', 'files', 'keep'];

interface FormData {
    shared_as: SharedAs;
    title: string;
    summary: string;
    body: string;
    category_id: string;
    language: string;
    files: File[];
    keep: string[];
    intent: 'draft' | 'submit';
}

/**
 * Knowledge sharing > Share knowledge: one form, top to bottom. The author
 * keeps it as a draft or sends it for review; nothing is shown to others
 * until the central institution approves it.
 */
export default function Form({ knowledgeItem: item, knowledgeCategories, knowledgeInstitution, knowledgeCan, knowledgeLimits: limits }: Props): JSX.Element {
    const { kt, name, size, locale } = useKnowledge();
    const revision = item?.revision ?? null;
    // A version that was already decided is the start of a new one; a draft or a returned one is corrected in place.
    const correcting = revision !== null && (revision.status === 'draft' || revision.status === 'returned');
    const form = useForm<FormData>({
        shared_as: item?.shared_as ?? (knowledgeCan.individual ? 'individual' : 'institution'),
        title: revision?.title ?? '',
        summary: revision?.summary ?? '',
        body: revision?.body ?? '',
        category_id: revision?.category_id ?? '',
        language: revision?.language ?? (locale === 'en' ? 'en' : 'am'),
        files: [],
        keep: (revision?.attachments ?? []).map((attachment) => attachment.id),
        intent: 'draft',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const fileError = errors.files ?? Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];
    const title = kt(item === null ? 'form.createTitle' : item.was_published && !correcting ? 'form.newVersionTitle' : 'form.editTitle');
    const formatList = limits.formats.filter((format) => format !== 'jpeg').map((format) => format.toUpperCase()).join(', ');
    const backHref = route('knowledge-sharing.mine.index');

    const send = (intent: 'draft' | 'submit') => {
        form.transform((data) => ({ ...data, intent }));
        form.post(item === null ? route('knowledge-sharing.mine.store') : route('knowledge-sharing.mine.update', item.id), { forceFormData: true });
    };
    const toggleKeep = (id: string, keep: boolean) => form.setData('keep', keep ? [...form.data.keep, id] : form.data.keep.filter((kept) => kept !== id));

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={item?.reference_number} backHref={backHref} />}>
            <Head title={title} />
            <form onSubmit={(event) => { event.preventDefault(); send('submit'); }} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <ActionErrors except={FIELDS} />
                <Notice>{kt('form.intro')}</Notice>
                {revision?.status === 'returned' && <Notice tone="danger" role="alert">{kt('form.returnedNote', { reason: revision.review_comment ?? '—' })}</Notice>}
                {revision?.status === 'rejected' && <Notice tone="danger" role="alert">{kt('form.rejectedNote', { reason: revision.review_comment ?? '—' })}</Notice>}
                {item?.is_visible && <Notice tone="warning">{kt('form.publishedNote')}</Notice>}

                <section className={cx(cardCls, 'space-y-4')}>
                    {item === null ? (
                        <Field label={kt('form.sharedAs')} htmlFor="ks-shared-as" error={errors.shared_as} required
                            help={knowledgeCan.institution && knowledgeInstitution ? kt('form.institutionName', { name: name(knowledgeInstitution) }) : knowledgeInstitution ? undefined : kt('form.noInstitution')}>
                            <select id="ks-shared-as" className={inputCls} value={form.data.shared_as} onChange={(e) => form.setData('shared_as', e.target.value as SharedAs)}>
                                {knowledgeCan.individual && <option value="individual">{kt('sharedAs.individual')}</option>}
                                {knowledgeCan.institution && <option value="institution">{kt('sharedAs.institution')}</option>}
                            </select>
                        </Field>
                    ) : (
                        <div>
                            <span className={labelCls}>{kt('form.sharedAs')}</span>
                            <p className="text-sm text-(--app-foreground)">{item.shared_as === 'institution' ? name(knowledgeInstitution) : kt('sharedAs.individual')}</p>
                        </div>
                    )}

                    <Field label={kt('fields.title')} htmlFor="ks-title" error={errors.title} help={kt('form.titleHelp')} required>
                        <input id="ks-title" type="text" maxLength={200} className={inputCls} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                    </Field>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={kt('fields.category')} htmlFor="ks-category" error={errors.category_id} required>
                            <select id="ks-category" className={inputCls} value={form.data.category_id} onChange={(e) => form.setData('category_id', e.target.value)}>
                                <option value="">{kt('form.choose')}</option>
                                {knowledgeCategories.map((category) => <option key={category.id} value={category.id}>{name(category)}</option>)}
                            </select>
                        </Field>
                        <Field label={kt('fields.language')} htmlFor="ks-language" error={errors.language} required>
                            <select id="ks-language" className={inputCls} value={form.data.language} onChange={(e) => form.setData('language', e.target.value)}>
                                <option value="am">{kt('fields.amharic')}</option>
                                <option value="en">{kt('fields.english')}</option>
                            </select>
                        </Field>
                    </div>

                    <Field label={kt('fields.summary')} htmlFor="ks-summary" error={errors.summary} help={kt('form.summaryHelp')}>
                        <textarea id="ks-summary" rows={2} maxLength={500} className={textareaCls} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                    </Field>

                    <Field label={kt('fields.body')} htmlFor="ks-body" error={errors.body} help={kt('form.bodyHelp')} required>
                        <textarea id="ks-body" rows={18} maxLength={50000} className={textareaCls} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                    </Field>
                </section>

                <section className={cx(cardCls, 'space-y-4')}>
                    {revision !== null && revision.attachments.length > 0 && (
                        <fieldset>
                            <legend className={labelCls}>{kt('form.currentFiles')}</legend>
                            <ul className="divide-y divide-(--app-border) rounded-control border border-(--app-border)">
                                {revision.attachments.map((attachment) => (
                                    <li key={attachment.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                        <label className="inline-flex min-w-0 items-center gap-2">
                                            <input type="checkbox" checked={form.data.keep.includes(attachment.id)} onChange={(e) => toggleKeep(attachment.id, e.target.checked)} aria-label={`${kt('form.keepFile')}: ${attachment.name}`} />
                                            <span className="truncate">{attachment.name}</span>
                                        </label>
                                        <span className={cx(mutedCls, 'shrink-0 text-xs')}>{size(attachment.size_bytes)}</span>
                                    </li>
                                ))}
                            </ul>
                            <p className={cx(mutedCls, 'mt-1 text-xs')}>{kt('form.keepFile')}</p>
                        </fieldset>
                    )}

                    <Field label={kt('form.addFiles')} htmlFor="ks-files" error={fileError}
                        help={form.data.files.length > 0
                            ? kt('form.chosen', { count: form.data.files.length })
                            : kt('form.filesHelp', { max: limits.max_files, mb: Math.max(1, Math.round(limits.max_kb / 1024)), formats: formatList })}>
                        <input id="ks-files" type="file" multiple accept={limits.accept} className={inputCls}
                            onChange={(e) => form.setData('files', Array.from(e.target.files ?? []))} />
                    </Field>
                    {form.progress && <p className={mutedCls} role="status">{kt('form.uploading', { percent: form.progress.percentage ?? 0 })}</p>}
                </section>

                <div className="flex flex-wrap justify-end gap-2">
                    <Link href={backHref} className={secondaryBtn}>{kt('common.cancel')}</Link>
                    <button type="button" className={secondaryBtn} disabled={form.processing} onClick={() => send('draft')}>{kt('form.saveDraft')}</button>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{kt('form.submit')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
