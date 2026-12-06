import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, FileHeader, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, textareaCls, usePersonnelFiles,
    type DocumentType, type FileDocument, type FileRow,
} from '@/modules/personnel-files/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    personnelFormMode: 'add' | 'replace';
    personnelFile: FileRow;
    personnelDocumentTypes: DocumentType[];
    personnelDocument: FileDocument | null;
    personnelLimits: { max_files: number; max_kb: number; formats: string[]; accept: string; require_page_count: boolean };
}

const FIELDS = ['files', 'file', 'document_type_id', 'title', 'reference_number', 'document_date', 'page_count', 'note', 'reason'];

export default function Upload({ personnelFormMode: mode, personnelFile: file, personnelDocumentTypes: types, personnelDocument: document, personnelLimits: limits }: Props): JSX.Element {
    const { pt, name } = usePersonnelFiles();
    const replacing = mode === 'replace';
    const form = useForm<{ files: File[]; file: File | null; document_type_id: string; title: string; reference_number: string; document_date: string; page_count: string; note: string; reason: string }>({
        files: [],
        file: null,
        document_type_id: document?.type?.id ?? '',
        title: document?.title ?? '',
        reference_number: document?.reference_number ?? '',
        document_date: document?.document_date ?? '',
        page_count: document?.page_count ? String(document.page_count) : '',
        note: '',
        reason: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const fileErrors = Object.entries(errors).filter(([key]) => key.startsWith('files.')).map(([, message]) => message);
    const title = pt(replacing ? 'upload.replaceTitle' : 'upload.addTitle');
    // What the settings and the chosen type ask for (ADR 0059 rules); the server checks the same.
    const formatList = limits.formats.map((format) => (format === 'jpeg' ? 'JPG' : format.toUpperCase())).join(', ');
    const chosenType = types.find((type) => type.id === form.data.document_type_id) ?? document?.type ?? null;
    const withRequired = (label: string, required: boolean): string => (required ? `${label} ${pt('upload.requiredSuffix')}` : label);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            const payload: Record<string, unknown> = { document_type_id: data.document_type_id, title: data.title, reference_number: data.reference_number, document_date: data.document_date, page_count: data.page_count };
            if (replacing) {
                payload.file = data.file;
                payload.reason = data.reason;
            } else {
                payload.files = data.files;
                payload.note = data.note;
            }

            return payload;
        });
        form.post(replacing && document ? route('personnel-files.documents.replace', document.id) : route('personnel-files.documents.store', file.id), { forceFormData: true });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} backHref={route('personnel-files.show', file.id)} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <FileHeader file={file} />
                <ActionErrors except={FIELDS} />
                <section className={cx(cardCls, 'space-y-4')}>
                    <p className={mutedCls}>
                        {replacing && document
                            ? pt('upload.replaceHelp', { name: document.title || document.original_name })
                            : pt('upload.addHelp', { formats: formatList, mb: Math.max(1, Math.round(limits.max_kb / 1024)), max: limits.max_files })}
                    </p>

                    {replacing ? (
                        <Field label={pt('upload.file')} htmlFor="pf-file" error={errors.file}>
                            <input id="pf-file" type="file" accept={limits.accept} className={inputCls} required
                                onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                        </Field>
                    ) : (
                        <Field label={pt('upload.files')} htmlFor="pf-files" error={errors.files ?? fileErrors[0]}
                            help={form.data.files.length > 0 ? pt('upload.chosen', { count: form.data.files.length }) : undefined}>
                            <input id="pf-files" type="file" multiple accept={limits.accept} className={inputCls} required
                                onChange={(e) => form.setData('files', Array.from(e.target.files ?? []))} />
                        </Field>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={pt('upload.type')} htmlFor="pf-type" error={errors.document_type_id}>
                            <select id="pf-type" className={inputCls} value={form.data.document_type_id} required={!replacing}
                                onChange={(e) => form.setData('document_type_id', e.target.value)}>
                                <option value="">{pt('upload.choose')}</option>
                                {types.map((type) => <option key={type.id} value={type.id}>{name(type)}</option>)}
                            </select>
                        </Field>
                        <Field label={pt('upload.title')} htmlFor="pf-title" error={errors.title} help={replacing ? undefined : pt('upload.titleHelp')}>
                            <input id="pf-title" className={inputCls} value={form.data.title} maxLength={255} onChange={(e) => form.setData('title', e.target.value)} />
                        </Field>
                        <Field label={withRequired(pt('upload.reference'), Boolean(chosenType?.requires_reference))} htmlFor="pf-reference" error={errors.reference_number}>
                            <input id="pf-reference" className={inputCls} value={form.data.reference_number} maxLength={100} onChange={(e) => form.setData('reference_number', e.target.value)} />
                        </Field>
                        <Field label={withRequired(pt('upload.date'), Boolean(chosenType?.requires_date))} htmlFor="pf-date" error={errors.document_date}>
                            <LocalizedDatePicker id="pf-date" value={form.data.document_date} onChange={(value: string) => form.setData('document_date', value)} />
                        </Field>
                        <Field label={withRequired(pt('upload.pages'), limits.require_page_count)} htmlFor="pf-pages" error={errors.page_count}>
                            <input id="pf-pages" type="number" min={1} max={5000} className={inputCls} value={form.data.page_count} onChange={(e) => form.setData('page_count', e.target.value)} />
                        </Field>
                    </div>

                    {replacing ? (
                        <Field label={pt('upload.reason')} htmlFor="pf-reason" error={errors.reason}>
                            <textarea id="pf-reason" className={textareaCls} rows={2} maxLength={500} required value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                        </Field>
                    ) : (
                        <Field label={pt('upload.note')} htmlFor="pf-note" error={errors.note}>
                            <textarea id="pf-note" className={textareaCls} rows={2} maxLength={1000} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                        </Field>
                    )}

                    {form.progress && <p className={mutedCls} role="status">{pt('upload.uploading', { percent: form.progress.percentage ?? 0 })}</p>}
                </section>
                <div className="flex justify-end gap-2">
                    <Link href={route('personnel-files.show', file.id)} className={secondaryBtn}>{pt('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{pt(replacing ? 'upload.submitReplace' : 'upload.submit')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
