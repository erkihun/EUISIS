import { CheckCircle } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import SettingField from '@/Components/settings/SettingField';
import SettingsCard from '@/Components/settings/SettingsCard';
import { IdCardTemplatesPanel } from '@/Components/settings/SettingsPreviews';
import { cardsFor, type FieldCard } from '@/Components/settings/sections';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import type { SettingsField } from '@/lib/settings';
import { Alert, Button, StatusBadge, cx } from '@euisis/ui';
import { Head, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';

type Value = string | number | boolean | null;
type Props = {
    fields: SettingsField[];
    can: { manage: boolean; viewTemplates: boolean };
};

/** The value a field starts from: what is saved, else its default. */
function initialValue(field: SettingsField): Value {
    const value = field.value ?? field.default ?? null;
    if (field.type === 'boolean') return Boolean(value);
    if (value === null || value === undefined) return '';
    return typeof value === 'number' ? value : String(value);
}

const initialData = (fields: SettingsField[]): Record<string, Value> => Object.fromEntries(fields.map((field) => [field.key, initialValue(field)]));

/**
 * ID Cards → Settings (ADR 0056): the defaults every card shares. Artwork,
 * typography and layout belong to each template and are edited there.
 */
export default function IdCardSettings({ fields, can }: Props) {
    const { locale, t } = useLocale();
    const initial = useMemo(() => initialData(fields), [fields]);
    const form = useForm<Record<string, Value>>(initial);
    const formRef = useRef<HTMLFormElement>(null);
    // Remounts the fields after a save or discard, so each starts again from what is stored.
    const [resetKey, setResetKey] = useState(0);
    const editable = can.manage;
    const isDirty = useMemo(() => JSON.stringify(form.data) !== JSON.stringify(initial), [form.data, initial]);

    const reset = (next: Record<string, Value>) => {
        form.setData(next);
        form.clearErrors();
        setResetKey((key) => key + 1);
    };

    // After a save the page arrives with the stored values: start again from them.
    useEffect(() => { reset(initial); }, [initial]); // eslint-disable-line react-hooks/exhaustive-deps

    // Leaving with unsaved edits asks first.
    useEffect(() => {
        if (!isDirty || !editable) return;
        const beforeUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', beforeUnload);
        return () => window.removeEventListener('beforeunload', beforeUnload);
    }, [editable, isDirty]);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!editable || !isDirty || form.processing) return;
        form.transform((data) => Object.fromEntries(Object.entries(data).map(([key, value]) => [key, value === '' ? null : value])));
        form.patch(route('id-cards.settings.update'), {
            preserveScroll: true,
            onError: () => {
                window.requestAnimationFrame(() => formRef.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus());
            },
        });
    };

    const optional = (key: string) => {
        const text = t(key);
        return text === key ? undefined : text;
    };
    const cardTitle = (card: FieldCard) => (card.key === 'other' ? t('settings.sections.other') : t(`settings.idCardCleanup.${card.key}`));
    const cardHelp = (card: FieldCard) => (card.key === 'other' ? undefined : optional(`settings.idCardCleanup.${card.key}Help`));

    const field = (entry: SettingsField, compact = false) => (
        <SettingField
            key={`${entry.key}-${resetKey}`}
            field={entry}
            locale={locale}
            compact={compact}
            value={form.data[entry.key]}
            error={form.errors[entry.key]}
            disabled={!editable || form.processing}
            onChange={(value) => form.setData(entry.key, value as Value)}
        />
    );

    return (
        <AuthenticatedLayout
            header={(
                <PageHeader
                    title={t('nav.idCardSettings')}
                    description={t('settings.descriptions.id_cards')}
                    actions={editable ? undefined : <StatusBadge tone="neutral">{t('settings.readOnly')}</StatusBadge>}
                />
            )}
        >
            <Head title={t('nav.idCardSettings')} />

            <form ref={formRef} onSubmit={submit} className="space-y-5">
                {!editable && <Alert tone="neutral">{t('settings.noPermission')}</Alert>}
                <IdCardTemplatesPanel canManage={can.viewTemplates} />

                {cardsFor('id_cards', fields).map((card) => (
                    <SettingsCard key={card.key} title={cardTitle(card)} description={cardHelp(card)}>
                        {card.key === 'visibility'
                            ? <div className="grid sm:grid-cols-2">{card.fields.map((entry) => field(entry, true))}</div>
                            : card.fields.map((entry) => field(entry))}
                    </SettingsCard>
                ))}

                {editable && (
                    // Pinned to the bottom of the window only while there is something to save.
                    <div className={cx('z-10 -mx-1 px-1 pb-4 pt-1', isDirty && 'sticky bottom-0')}>
                        <div className={cx(
                            'flex flex-wrap items-center justify-between gap-3 rounded-card border px-4 py-3 shadow-lg backdrop-blur-md',
                            isDirty
                                ? 'border-amber-300 bg-amber-50/95 dark:border-amber-500/40 dark:bg-amber-950/90'
                                : 'border-(--app-border) bg-[color-mix(in_srgb,var(--app-surface)_92%,transparent)]',
                        )}>
                            <p aria-live="polite" className="flex min-w-0 items-center gap-2 text-sm">
                                {isDirty ? (
                                    <>
                                        <span aria-hidden="true" className="h-2 w-2 shrink-0 rounded-full bg-amber-500" />
                                        <span className="font-medium text-amber-900 dark:text-amber-100">{t('settings.unsavedChanges')}</span>
                                    </>
                                ) : (
                                    <>
                                        <CheckCircle aria-hidden="true" className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                        <span className="text-(--app-muted-foreground)">{t('settings.allSaved')}</span>
                                    </>
                                )}
                            </p>
                            <div className="flex flex-1 justify-end gap-2 sm:flex-none">
                                {isDirty && (
                                    <Button variant="ghost" onClick={() => reset(initial)} disabled={form.processing}>{t('settings.discardChanges')}</Button>
                                )}
                                <Button type="submit" variant="primary" loading={form.processing} disabled={!isDirty}>
                                    {t('settings.saveChanges')}
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </form>
        </AuthenticatedLayout>
    );
}
