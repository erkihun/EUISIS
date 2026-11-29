import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent, ReactNode } from 'react';
import { useLocale } from '@/hooks/useLocale';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import { HOLIDAY_RULES } from '@/lib/holidayRules';

import { buttonClassName, cx, inputClassName, FormLabel } from '@/Components/ui';
type Holiday = {
    id: string; name_en: string; name_am: string | null;
    holiday_date: string; is_recurring: boolean;
    recurrence_type: string | null; recurrence_rule: string | null; is_active: boolean; description: string | null;
};

export default function HolidaysEdit({ holiday }: { holiday: Holiday }) {
    const { t } = useLocale();
    const form = useForm({
        name_en: holiday.name_en, name_am: holiday.name_am ?? '',
        holiday_date: holiday.holiday_date,
        is_recurring: holiday.is_recurring,
        recurrence_type: holiday.recurrence_type ?? '',
        recurrence_rule: holiday.recurrence_rule ?? '',
        is_active: holiday.is_active,
        description: holiday.description ?? '',
    });

    const inputCls = cx(inputClassName, 'w-full');
    // Computed holidays (Fasika, Eid, …) have no date to set: only names, notes and on/off.
    const isComputed = holiday.is_recurring && holiday.recurrence_type === 'computed';

    function submit(e: FormEvent) { e.preventDefault(); form.patch(route('cafeteria.holidays.update', holiday.id)); }

    return (
        <AuthenticatedLayout contentWidth="form" header={<PageHeader title={t('cafeteria.editHoliday')} />}>
            <Head title={t('cafeteria.editHoliday')} />
            <form onSubmit={submit} className="overflow-hidden rounded-card border border-(--app-border) bg-(--app-surface)">
                <div className="grid gap-5 p-6 md:grid-cols-2">
                    {isComputed ? (
                        <div className="space-y-1.5 md:col-span-2">
                            <FormLabel>{t('cafeteria.holidayDate')}</FormLabel>
                            <p className="text-sm text-(--app-muted-foreground)">{t('cafeteria.holidayComputedNote')}</p>
                        </div>
                    ) : (
                        <Field label={t('cafeteria.holidayDate')} error={form.errors.holiday_date}><LocalizedDatePicker className={inputCls} value={form.data.holiday_date} onChange={(iso) => form.setData('holiday_date', iso)} required /></Field>
                    )}
                    <Field label={t('cafeteria.nameEn')} error={form.errors.name_en}><input className={inputCls} value={form.data.name_en} onChange={(e) => form.setData('name_en', e.target.value)} required /></Field>
                    <Field label={t('cafeteria.nameAm')} error={form.errors.name_am}><input className={inputCls} value={form.data.name_am} onChange={(e) => form.setData('name_am', e.target.value)} /></Field>
                    <div className="flex items-center gap-4 pt-6">
                        {!isComputed && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_recurring} onChange={(e) => form.setData('is_recurring', e.target.checked)} className="h-4 w-4 rounded-sm" />{t('cafeteria.isRecurring')}</label>}
                        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} className="h-4 w-4 rounded-sm" />{t('cafeteria.isActive')}</label>
                    </div>
                    {form.data.is_recurring && !isComputed && (
                        <Field label={t('cafeteria.recurrenceType')} error={form.errors.recurrence_type}>
                            <select className={inputCls} value={form.data.recurrence_type} onChange={(e) => form.setData('recurrence_type', e.target.value)}>
                                <option value="">{t('common.select')}</option>
                                <option value="gregorian">{t('cafeteria.gregorian')}</option>
                                <option value="ethiopian">{t('cafeteria.ethiopian')}</option>
                            </select>
                        </Field>
                    )}
                    {!form.data.is_recurring && (
                        <div className="md:col-span-2">
                            <Field label={t('cafeteria.holidayConfirmedDateOf')} error={form.errors.recurrence_rule}>
                                <select className={inputCls} value={form.data.recurrence_rule} onChange={(e) => form.setData('recurrence_rule', e.target.value)}>
                                    <option value="">{t('cafeteria.holidayConfirmedDateNone')}</option>
                                    {HOLIDAY_RULES.map((rule) => <option key={rule.value} value={rule.value}>{t(rule.labelKey)}</option>)}
                                </select>
                            </Field>
                            <p className="mt-1 text-xs text-(--app-muted-foreground)">{t('cafeteria.holidayConfirmedDateHelp')}</p>
                        </div>
                    )}
                    <div className="md:col-span-2"><Field label={t('cafeteria.description')} error={form.errors.description}><textarea className={`${inputCls} min-h-20 resize-y`} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field></div>
                </div>
                <div className="flex justify-end gap-3 border-t border-(--app-border) px-6 py-4">
                    <Link href={route('cafeteria.holidays.index')} className="rounded-lg border border-(--app-border-strong) px-4 py-2 text-sm font-medium text-(--app-foreground) hover:bg-(--app-surface-muted)">{t('common.cancel')}</Link>
                    <button type="submit" disabled={form.processing} className={buttonClassName({ variant: 'primary' })}>{t('common.save')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}

function Field({ children, error, label }: { children: ReactNode; error?: string; label: string }) {
    return <div className="space-y-1.5"><FormLabel>{label}</FormLabel>{children}{error && <p className="text-xs text-red-600 dark:text-red-400">{error}</p>}</div>;
}
