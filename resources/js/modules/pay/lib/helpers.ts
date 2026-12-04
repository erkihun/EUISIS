import { badgeClassName, buttonClassName, cx, inputClassName, textareaClassName } from '@/Components/ui';
import type { Tone } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { Bilingual, ScaleStatus } from '@/modules/pay/types';

/* Form and surface classes, from the application's one visual system. */
export const inputCls = cx(inputClassName, 'w-full');
export const textareaCls = cx(textareaClassName, 'w-full');
export const primaryBtn = buttonClassName({ variant: 'primary' });
export const secondaryBtn = buttonClassName({ variant: 'outline' });
export const dangerBtn = buttonClassName({ variant: 'destructiveOutline' });
export const panelCls = 'rounded-panel border border-(--app-border) bg-(--app-surface)';
export const labelCls = 'mb-1 block text-xs font-medium text-(--app-muted-foreground)';
export const errorCls = 'mt-1 text-xs text-red-700 dark:text-red-400';
export const mutedCls = 'text-sm text-(--app-muted-foreground)';
export const sectionTitleCls = 'text-base font-semibold text-(--app-foreground)';
export const badge = badgeClassName;

export const SCALE_TONE: Record<ScaleStatus, Tone> = { draft: 'warning', active: 'success', retired: 'neutral' };

export function fill(template: string, params: Record<string, string | number>): string {
    return template.replace(/\{(\w+)\}/g, (match, key: string) => (key in params ? String(params[key]) : match));
}

/**
 * The module's translator and formatters. `pt('employees.title')` reads
 * pay.employees.title; `{name}` placeholders are filled from `params`.
 * `money` prints a figure with two decimals and thousands separators.
 */
export function usePay() {
    const { t, locale } = useLocale();
    const am = locale === 'am';
    const pt = (key: string, params?: Record<string, string | number>): string => {
        const text = t(`pay.${key}`);

        return params ? fill(text, params) : text;
    };
    const name = (value: Bilingual | null | undefined): string => {
        if (!value) return '—';

        return (am ? value.name_am || value.name_en : value.name_en || value.name_am) ?? '—';
    };
    const formatter = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money = (value: string | number | null | undefined, withCurrency = true): string => {
        if (value === null || value === undefined || value === '') return '—';
        const number = Number(value);
        if (Number.isNaN(number)) return '—';

        return withCurrency ? `${formatter.format(number)} ${pt('common.currency')}` : formatter.format(number);
    };
    const percent = (value: string | number | null | undefined): string => (value === null || value === undefined || value === '' ? '—' : `${Number(value)}%`);

    return { pt, name, money, percent, am, locale };
}
