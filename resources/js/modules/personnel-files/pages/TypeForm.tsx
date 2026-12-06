import ConfirmationDialog from '@/Components/ConfirmationDialog';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, FieldError, Notice, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, usePersonnelFiles, type DocumentType } from '@/modules/personnel-files/lib';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    personnelDocumentType: DocumentType | null;
    personnelTypeUsed: number;
}

type Flag = 'is_active' | 'is_required' | 'is_confidential' | 'requires_reference' | 'requires_date';

const FLAGS: Array<{ key: Flag; label: string; help: string }> = [
    { key: 'is_required', label: 'typeForm.required', help: 'typeForm.requiredHelp' },
    { key: 'requires_reference', label: 'typeForm.needsReference', help: 'typeForm.needsReferenceHelp' },
    { key: 'requires_date', label: 'typeForm.needsDate', help: 'typeForm.needsDateHelp' },
    { key: 'is_confidential', label: 'typeForm.confidential', help: 'typeForm.confidentialHelp' },
    { key: 'is_active', label: 'typeForm.active', help: 'typeForm.activeHelp' },
];

/** Adding or changing one document type, on its own page. */
export default function TypeForm({ personnelDocumentType: type, personnelTypeUsed }: Props): JSX.Element {
    const { pt } = usePersonnelFiles();
    const editing = type !== null;
    const form = useForm({
        name_am: type?.name_am ?? '',
        name_en: type?.name_en ?? '',
        sort_order: type?.sort_order ?? 100,
        is_active: type?.is_active ?? true,
        is_required: type?.is_required ?? false,
        is_confidential: type?.is_confidential ?? false,
        requires_reference: type?.requires_reference ?? false,
        requires_date: type?.requires_date ?? false,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const [deleting, setDeleting] = useState(false);
    const [busy, setBusy] = useState(false);
    const title = editing ? pt('typeForm.editTitle') : pt('typeForm.createTitle');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (type) {
            form.put(route('personnel-files.settings.types.update', type.id));
        } else {
            form.post(route('personnel-files.settings.types.store'));
        }
    };
    const setFlag = (key: Flag, value: boolean) => {
        form.setData(key, value);
        // A required type is always in use.
        if (key === 'is_required' && value) form.setData((data) => ({ ...data, is_required: true, is_active: true }));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={pt('typeForm.description')} />}>
            <Head title={title} />
            <form className="mx-auto max-w-3xl space-y-4 pb-6" onSubmit={submit} noValidate>
                <ActionErrors except={['name_am', 'name_en', 'sort_order', ...FLAGS.map((f) => f.key)]} />
                {editing && personnelTypeUsed > 0 && <Notice>{pt('typeForm.used', { count: personnelTypeUsed })}</Notice>}

                <section className={cx(cardCls, 'space-y-4')}>
                    <h2 className={sectionTitleCls}>{pt('typeForm.namesTitle')}</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={pt('settings.nameAm')} htmlFor="pf-type-am" help={pt('typeForm.nameAmHelp')} error={errors.name_am}>
                            <input id="pf-type-am" lang="am" className={inputCls} value={form.data.name_am} maxLength={150} required onChange={(e) => form.setData('name_am', e.target.value)} />
                        </Field>
                        <Field label={pt('settings.nameEn')} htmlFor="pf-type-en" help={pt('typeForm.nameEnHelp')} error={errors.name_en}>
                            <input id="pf-type-en" lang="en" className={inputCls} value={form.data.name_en} maxLength={150} required onChange={(e) => form.setData('name_en', e.target.value)} />
                        </Field>
                        <Field label={pt('settings.order')} htmlFor="pf-type-order" help={pt('typeForm.orderHelp')} error={errors.sort_order}>
                            <input id="pf-type-order" type="number" inputMode="numeric" min={0} max={9999} className={inputCls} value={form.data.sort_order}
                                onChange={(e) => form.setData('sort_order', Number(e.target.value))} />
                        </Field>
                    </div>
                </section>

                <section className={cx(cardCls, 'space-y-1')}>
                    <h2 className={sectionTitleCls}>{pt('typeForm.rulesTitle')}</h2>
                    <p className={mutedCls}>{pt('typeForm.rulesHelp')}</p>
                    <div className="divide-y divide-(--app-border)">
                        {FLAGS.map((flag) => (
                            <div key={flag.key} className="flex items-start gap-3 py-3">
                                <input id={`pf-type-${flag.key}`} type="checkbox" className="mt-0.5 h-4 w-4 shrink-0" checked={form.data[flag.key]}
                                    disabled={flag.key === 'is_active' && form.data.is_required}
                                    aria-describedby={`pf-type-${flag.key}-help`} onChange={(e) => setFlag(flag.key, e.target.checked)} />
                                <div className="min-w-0">
                                    <label htmlFor={`pf-type-${flag.key}`} className="text-sm font-medium text-(--app-foreground)">{pt(flag.label)}</label>
                                    <p id={`pf-type-${flag.key}-help`} className={cx(mutedCls, 'text-xs')}>{pt(flag.help)}</p>
                                    <FieldError message={errors[flag.key]} />
                                </div>
                            </div>
                        ))}
                    </div>
                </section>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        {type && personnelTypeUsed === 0 && (
                            <button type="button" className={cx(secondaryBtn, 'text-red-700 dark:text-red-400')} onClick={() => setDeleting(true)}>{pt('settings.delete')}</button>
                        )}
                    </div>
                    <div className="flex gap-2">
                        <Link href={route('personnel-files.settings')} className={secondaryBtn}>{pt('common.cancel')}</Link>
                        <button type="submit" className={primaryBtn} disabled={form.processing || (editing && !form.isDirty)}>{pt('settings.save')}</button>
                    </div>
                </div>
            </form>

            <ConfirmationDialog open={deleting} onClose={() => setDeleting(false)} variant="danger" loading={busy}
                title={pt('settings.deleteTitle')} description={pt('settings.deleteDescription', { name: type ? (type.name_am ?? type.name_en ?? '') : '' })}
                confirmLabel={pt('settings.delete')} cancelLabel={pt('common.keep')}
                onConfirm={() => type && router.delete(route('personnel-files.settings.types.destroy', type.id), {
                    onStart: () => setBusy(true), onFinish: () => { setBusy(false); setDeleting(false); },
                })} />
        </AuthenticatedLayout>
    );
}
