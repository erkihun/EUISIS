import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, cardCls, inputCls, primaryBtn, secondaryBtn, textareaCls, useHrAudit } from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    hrAuditItem: { id: string; area: string; code: string; text_en: string; text_am: string; legal_reference: string | null; sort_order: number; is_active: boolean } | null;
    hrAuditAreas: string[];
}

const FIELDS = ['area', 'code', 'text_en', 'text_am', 'legal_reference', 'sort_order', 'is_active'];

export default function ChecklistItemForm({ hrAuditItem: item, hrAuditAreas: areas }: Props): JSX.Element {
    const { ha } = useHrAudit();
    const form = useForm({
        area: item?.area ?? '',
        code: item?.code ?? '',
        text_en: item?.text_en ?? '',
        text_am: item?.text_am ?? '',
        legal_reference: item?.legal_reference ?? '',
        sort_order: String(item?.sort_order ?? 0),
        is_active: item?.is_active ?? true,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const title = ha(item ? 'checklist.editTitle' : 'checklist.addTitle');
    const back = route('hr-audit.settings');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (item) form.put(route('hr-audit.settings.checklist.update', item.id));
        else form.post(route('hr-audit.settings.checklist.store'));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={ha('checklist.help')} backHref={back} />}>
            <Head title={title} />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-4 pb-4" noValidate>
                <ActionErrors except={FIELDS} />
                <section className={cx(cardCls, 'space-y-4')}>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label={ha('show.code')} htmlFor="ha-item-code" error={errors.code} help={ha(item ? 'checklist.codeFixed' : 'checklist.codeHelp')}>
                            <input id="ha-item-code" className={cx(inputCls, 'font-mono')} maxLength={20} required disabled={item !== null} value={form.data.code}
                                onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
                        </Field>
                        <Field label={ha('findings.area')} htmlFor="ha-item-area" error={errors.area}>
                            <select id="ha-item-area" className={inputCls} required value={form.data.area} onChange={(e) => form.setData('area', e.target.value)}>
                                <option value="">{ha('common.choose')}</option>
                                {areas.map((area) => <option key={area} value={area}>{ha(`areas.${area}`)}</option>)}
                            </select>
                        </Field>
                        <Field label={ha('checklist.sortOrder')} htmlFor="ha-item-order" error={errors.sort_order}>
                            <input id="ha-item-order" type="number" min={0} max={9999} className={inputCls} required value={form.data.sort_order} onChange={(e) => form.setData('sort_order', e.target.value)} />
                        </Field>
                    </div>
                    <Field label={ha('checklist.textAm')} htmlFor="ha-item-am" error={errors.text_am}>
                        <textarea id="ha-item-am" className={textareaCls} rows={3} maxLength={1000} required value={form.data.text_am} onChange={(e) => form.setData('text_am', e.target.value)} />
                    </Field>
                    <Field label={ha('checklist.textEn')} htmlFor="ha-item-en" error={errors.text_en}>
                        <textarea id="ha-item-en" className={textareaCls} rows={3} maxLength={1000} required value={form.data.text_en} onChange={(e) => form.setData('text_en', e.target.value)} />
                    </Field>
                    <Field label={ha('check.legalReference')} htmlFor="ha-item-legal" error={errors.legal_reference} help={ha('checklist.legalHelp')}>
                        <input id="ha-item-legal" className={inputCls} maxLength={300} value={form.data.legal_reference} onChange={(e) => form.setData('legal_reference', e.target.value)} />
                    </Field>
                    <div className="flex items-start gap-3">
                        <input id="ha-item-active" type="checkbox" className="mt-0.5 h-4 w-4" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                        <div>
                            <label htmlFor="ha-item-active" className="text-sm font-medium text-(--app-foreground)">{ha('settings.inUse')}</label>
                            <p className="text-xs text-(--app-muted-foreground)">{ha('checklist.activeHelp')}</p>
                        </div>
                    </div>
                </section>
                <div className="flex justify-end gap-2">
                    <Link href={back} className={secondaryBtn}>{ha('common.cancel')}</Link>
                    <button type="submit" className={primaryBtn} disabled={form.processing}>{ha('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
