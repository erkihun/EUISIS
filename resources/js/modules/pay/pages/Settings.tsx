import PageHeader from '@/Components/PageHeader';
import { TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, Field, Notice, TitledTable, Toggle } from '@/modules/pay/components/Common';
import { dangerBtn, inputCls, mutedCls, panelCls, primaryBtn, secondaryBtn, sectionTitleCls, usePay } from '@/modules/pay/lib/helpers';
import type { PayRates, PayTypeRow, TaxBracket } from '@/modules/pay/types';
import { Head, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    payTypes: PayTypeRow[];
    payRates: PayRates;
    payRatesSet: boolean;
}

/** The pension and tax rates, and the allowance types (ADR 0054, decisions 5 and 6). */
export default function Settings({ payTypes, payRates, payRatesSet }: Props): JSX.Element {
    const { pt, name, money, percent } = usePay();
    const [editing, setEditing] = useState<PayTypeRow | null | 'new'>(null);

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('settings.title')} description={pt('settings.description')} />}>
            <Head title={pt('settings.title')} />
            <ActionErrors />
            <div className="space-y-4 pb-4">
                {!payRatesSet && <Notice tone="warning">{pt('common.ratesMissing')}</Notice>}
                <RatesForm rates={payRates} />

                <TitledTable title={pt('settings.types')} description={pt('settings.typesHelp')} toolsId="pay-allowance-types"
                    actions={editing === null ? <button type="button" className={secondaryBtn} onClick={() => setEditing('new')}>{pt('settings.newType')}</button> : undefined}>
                    <THead>
                        <Tr>
                            <Th>{pt('table.type')}</Th>
                            <Th>{pt('table.code')}</Th>
                            <Th>{pt('table.calc')}</Th>
                            <Th className="text-end">{pt('table.figure')}</Th>
                            <Th>{pt('table.taxable')}</Th>
                            <Th>{pt('table.pensionable')}</Th>
                            <Th>{pt('table.active')}</Th>
                            <Th className="text-end">{pt('table.actions')}</Th>
                        </Tr>
                    </THead>
                    <TBody>
                        {payTypes.map((type) => (
                            <Tr key={type.id}>
                                <Td className="font-medium text-(--app-foreground)">{name(type)}</Td>
                                <Td><code className="text-xs">{type.code}</code></Td>
                                <Td>{pt(`settings.type.${type.calc_method}`)}</Td>
                                <Td className="text-end tabular-nums">{type.calc_method === 'percent' ? percent(type.default_percent) : money(type.default_amount)}</Td>
                                <Td>{type.is_taxable ? pt('common.yes') : pt('common.no')}</Td>
                                <Td>{type.is_pensionable ? pt('common.yes') : pt('common.no')}</Td>
                                <Td>{type.is_active ? pt('common.yes') : pt('common.no')}</Td>
                                <Td className="text-end"><button type="button" className={secondaryBtn} onClick={() => setEditing(type)}>{pt('settings.editType')}</button></Td>
                            </Tr>
                        ))}
                    </TBody>
                </TitledTable>
                {editing !== null && <TypeForm type={editing === 'new' ? null : editing} nextOrder={(Math.max(0, ...payTypes.map((t) => t.sort_order)) + 10)} onDone={() => setEditing(null)} key={editing === 'new' ? 'new' : editing.id} />}
            </div>
        </AuthenticatedLayout>
    );
}

/** The pension percentages and the income-tax brackets. */
function RatesForm({ rates }: { rates: PayRates }): JSX.Element {
    const { pt } = usePay();
    const form = useForm({
        pension_employee_percent: rates.pension_employee_percent === null ? '' : String(rates.pension_employee_percent),
        pension_employer_percent: rates.pension_employer_percent === null ? '' : String(rates.pension_employer_percent),
        tax_brackets: rates.tax_brackets.map((b) => ({ from: String(b.from), to: b.to === null ? '' : String(b.to), rate: String(b.rate), deduction: String(b.deduction) })) as { from: string; to: string; rate: string; deduction: string }[],
    });
    const d = form.data;
    const setBracket = (index: number, patch: Partial<Record<keyof TaxBracket, string>>) => form.setData('tax_brackets', d.tax_brackets.map((b, i) => (i === index ? { ...b, ...patch } : b)));
    const addBracket = () => {
        const last = d.tax_brackets[d.tax_brackets.length - 1];
        form.setData('tax_brackets', [...d.tax_brackets, { from: last?.to ? String(Number(last.to) + 1) : '0', to: '', rate: '', deduction: '0' }]);
    };
    const removeBracket = (index: number) => form.setData('tax_brackets', d.tax_brackets.filter((_, i) => i !== index));
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            pension_employee_percent: data.pension_employee_percent === '' ? null : data.pension_employee_percent,
            pension_employer_percent: data.pension_employer_percent === '' ? null : data.pension_employer_percent,
            tax_brackets: data.tax_brackets.map((b) => ({ ...b, to: b.to === '' ? null : b.to, deduction: b.deduction === '' ? 0 : b.deduction })),
        }));
        form.put(route('pay.settings.rates.update'), { preserveScroll: true });
    };
    const bracketError = (index: number, field: string) => (form.errors as Record<string, string>)[`tax_brackets.${index}.${field}`];

    return (
        <form onSubmit={submit} className={cx(panelCls, 'space-y-4 p-4')}>
            <div>
                <h2 className={cx(sectionTitleCls, 'text-sm')}>{pt('settings.rates')}</h2>
                <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{pt('settings.ratesHelp')}</p>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id="pr-emp" label={pt('settings.pensionEmployee')} error={form.errors.pension_employee_percent}><input id="pr-emp" type="number" min={0} max={100} step="0.01" className={inputCls} value={d.pension_employee_percent} onChange={(e) => form.setData('pension_employee_percent', e.target.value)} /></Field>
                <Field id="pr-er" label={pt('settings.pensionEmployer')} error={form.errors.pension_employer_percent}><input id="pr-er" type="number" min={0} max={100} step="0.01" className={inputCls} value={d.pension_employer_percent} onChange={(e) => form.setData('pension_employer_percent', e.target.value)} /></Field>
            </div>
            <fieldset className="space-y-2">
                <legend className="text-sm font-medium text-(--app-foreground)">{pt('settings.brackets')}</legend>
                <p className={cx(mutedCls, 'text-xs')}>{pt('settings.bracketsHelp')}</p>
                {d.tax_brackets.map((bracket, index) => (
                    <div key={index} className="grid items-end gap-2 sm:grid-cols-5">
                        <Field id={`tb-from-${index}`} label={pt('settings.bracketFrom')} error={bracketError(index, 'from')}><input id={`tb-from-${index}`} type="number" min={0} step="0.01" className={inputCls} value={bracket.from} required onChange={(e) => setBracket(index, { from: e.target.value })} /></Field>
                        <Field id={`tb-to-${index}`} label={pt('settings.bracketTo')} error={bracketError(index, 'to')}><input id={`tb-to-${index}`} type="number" min={0} step="0.01" className={inputCls} value={bracket.to} onChange={(e) => setBracket(index, { to: e.target.value })} /></Field>
                        <Field id={`tb-rate-${index}`} label={pt('settings.bracketRate')} error={bracketError(index, 'rate')}><input id={`tb-rate-${index}`} type="number" min={0} max={100} step="0.01" className={inputCls} value={bracket.rate} required onChange={(e) => setBracket(index, { rate: e.target.value })} /></Field>
                        <Field id={`tb-ded-${index}`} label={pt('settings.bracketDeduction')} error={bracketError(index, 'deduction')}><input id={`tb-ded-${index}`} type="number" min={0} step="0.01" className={inputCls} value={bracket.deduction} onChange={(e) => setBracket(index, { deduction: e.target.value })} /></Field>
                        <div><button type="button" className={dangerBtn} onClick={() => removeBracket(index)}>{pt('settings.removeBracket')}</button></div>
                    </div>
                ))}
                <button type="button" className={secondaryBtn} onClick={addBracket}>{pt('settings.addBracket')}</button>
            </fieldset>
            <div className="flex justify-end"><button type="submit" className={primaryBtn} disabled={form.processing || !form.isDirty}>{pt('common.save')}</button></div>
        </form>
    );
}

/** One allowance type, new or existing. */
function TypeForm({ type, nextOrder, onDone }: { type: PayTypeRow | null; nextOrder: number; onDone: () => void }): JSX.Element {
    const { pt } = usePay();
    const form = useForm({
        code: type?.code ?? '', name_en: type?.name_en ?? '', name_am: type?.name_am ?? '', calc_method: type?.calc_method ?? 'fixed',
        default_amount: type?.default_amount ?? '', default_percent: type?.default_percent ?? '',
        is_taxable: type?.is_taxable ?? true, is_pensionable: type?.is_pensionable ?? false, is_active: type?.is_active ?? true, sort_order: type?.sort_order ?? nextOrder,
    });
    const d = form.data;
    const fixed = type?.in_use ?? false;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        form.transform((data) => ({ ...data, default_amount: data.default_amount === '' ? null : data.default_amount, default_percent: data.default_percent === '' ? null : data.default_percent }));
        if (type) form.put(route('pay.settings.types.update', type.id), options);
        else form.post(route('pay.settings.types.store'), options);
    };

    return (
        <form onSubmit={submit} className={cx(panelCls, 'space-y-3 p-4')}>
            <h2 className={cx(sectionTitleCls, 'text-sm')}>{type ? `${pt('settings.editType')} · ${type.code}` : pt('settings.newType')}</h2>
            {fixed && <Notice tone="info">{pt('settings.type.inUse')}</Notice>}
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Field id="pt-am" label={pt('settings.type.nameAm')} error={form.errors.name_am}><input id="pt-am" className={inputCls} value={d.name_am} required maxLength={150} onChange={(e) => form.setData('name_am', e.target.value)} /></Field>
                <Field id="pt-en" label={pt('settings.type.nameEn')} error={form.errors.name_en}><input id="pt-en" className={inputCls} value={d.name_en} required maxLength={150} onChange={(e) => form.setData('name_en', e.target.value)} /></Field>
                {!type && <Field id="pt-code" label={pt('settings.type.code')} error={form.errors.code} help={pt('settings.type.codeHelp')}><input id="pt-code" className={inputCls} value={d.code} required maxLength={40} pattern="[a-z][a-z0-9_]*" onChange={(e) => form.setData('code', e.target.value.toLowerCase())} /></Field>}
                <Field id="pt-calc" label={pt('settings.type.calc')} error={form.errors.calc_method}>
                    <select id="pt-calc" className={inputCls} value={d.calc_method} disabled={fixed} onChange={(e) => form.setData('calc_method', e.target.value as 'fixed' | 'percent')}>
                        <option value="fixed">{pt('settings.type.fixed')}</option>
                        <option value="percent">{pt('settings.type.percent')}</option>
                    </select>
                </Field>
                {d.calc_method === 'percent'
                    ? <Field id="pt-dp" label={pt('settings.type.defaultPercent')} error={form.errors.default_percent}><input id="pt-dp" type="number" min={0} max={100} step="0.01" className={inputCls} value={d.default_percent ?? ''} onChange={(e) => form.setData('default_percent', e.target.value)} /></Field>
                    : <Field id="pt-da" label={pt('settings.type.defaultAmount')} error={form.errors.default_amount}><input id="pt-da" type="number" min={0} step="0.01" className={inputCls} value={d.default_amount ?? ''} onChange={(e) => form.setData('default_amount', e.target.value)} /></Field>}
                <Field id="pt-order" label={pt('settings.type.order')} error={form.errors.sort_order}><input id="pt-order" type="number" min={0} max={9999} className={inputCls} value={d.sort_order} onChange={(e) => form.setData('sort_order', Number(e.target.value))} /></Field>
            </div>
            <div className="grid gap-2 sm:grid-cols-3">
                <Toggle id="pt-tax" label={pt('settings.type.taxable')} checked={d.is_taxable} onChange={(v) => form.setData('is_taxable', v)} />
                <Toggle id="pt-pen" label={pt('settings.type.pensionable')} checked={d.is_pensionable} onChange={(v) => form.setData('is_pensionable', v)} />
                <Toggle id="pt-active" label={pt('settings.type.active')} checked={d.is_active} onChange={(v) => form.setData('is_active', v)} />
            </div>
            <div className="flex justify-end gap-2">
                <button type="button" className={secondaryBtn} onClick={onDone}>{pt('common.cancel')}</button>
                <button type="submit" className={primaryBtn} disabled={form.processing}>{pt('common.save')}</button>
            </div>
        </form>
    );
}
