import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import EmptyState from '@/Components/EmptyState';
import { Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import { SCALE_TONE, badge, inputCls, mutedCls, primaryBtn, secondaryBtn, usePay } from '@/modules/pay/lib/helpers';
import type { PayAllowanceRow, PayEstimate, PayRecordRow, ScaleStatus } from '@/modules/pay/types';
import { Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent, type JSX, type ReactNode } from 'react';

const tones = {
    danger: 'border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100',
    warning: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100',
    info: 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100',
};

export function Notice({ tone = 'info', children, role = 'status' }: { tone?: keyof typeof tones; children: ReactNode; role?: 'status' | 'alert' }): JSX.Element {
    return <div role={role} className={cx('rounded-control border px-3 py-2 text-sm', tones[tone])}>{children}</div>;
}

/** What the server refused, shown at the top of the page so a refusal is never silent. */
export function ActionErrors({ except = [] }: { except?: string[] }): JSX.Element | null {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const messages = [...new Set(Object.entries(errors).filter(([key]) => !except.includes(key)).map(([, message]) => message))];
    if (messages.length === 0) return null;

    return (
        <div className="mb-4">
            <Notice tone="danger" role="alert">
                {messages.length === 1 ? messages[0] : <ul className="list-disc space-y-1 ps-5">{messages.map((message) => <li key={message}>{message}</li>)}</ul>}
            </Notice>
        </div>
    );
}

export function ScaleStatusBadge({ status }: { status: ScaleStatus }): JSX.Element {
    const { pt } = usePay();

    return <span className={badge(SCALE_TONE[status])}>{pt(`status.${status}`)}</span>;
}

/** "1 Jan 2026 – 31 Dec 2026", or an open period. */
export function Period({ from, to }: { from: string; to: string | null }): JSX.Element {
    const { pt } = usePay();

    return <span><LocalizedDateDisplay value={from} />{to ? <> – <LocalizedDateDisplay value={to} /></> : <span className={cx(mutedCls, 'text-xs')}> · {pt('common.inForce')}</span>}</span>;
}

/** The notice that the pension and tax rates are still empty, with the way to the settings when the reader may enter them. */
export function RatesMissing({ canSettings }: { canSettings: boolean }): JSX.Element {
    const { pt } = usePay();

    return (
        <Notice tone="warning">
            {pt('common.ratesMissing')}{' '}
            {canSettings && <Link href={route('pay.settings')} className="font-medium underline">{pt('common.ratesMissingLink')}</Link>}
        </Notice>
    );
}

/** A titled card with the application's table tools around its table. */
export function TitledTable({ title, description, toolsId, children, empty, actions }: { title: string; description?: ReactNode; toolsId: string; children: ReactNode; empty?: { title: string; description?: string } | null; actions?: ReactNode }): JSX.Element {
    return (
        <TableCard>
            <div className="flex flex-wrap items-start justify-between gap-2 border-b border-(--app-border) px-4 py-3">
                <div>
                    <h2 className="text-sm font-semibold text-(--app-foreground)">{title}</h2>
                    {description && <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{description}</p>}
                </div>
                {actions}
            </div>
            {empty ? <EmptyState title={empty.title} description={empty.description} /> : <TableTools id={toolsId}><Table>{children}</Table></TableTools>}
        </TableCard>
    );
}

/** The monthly figure of one employee, line by line (ADR 0054, decision 7). */
export function EstimateCard({ estimate }: { estimate: PayEstimate }): JSX.Element {
    const { pt, name, money } = usePay();
    const line = (label: string, value: string | null, strong = false) => (
        <div className={cx('flex items-baseline justify-between gap-4 py-1.5', strong && 'border-t border-(--app-border) pt-2 font-semibold text-(--app-foreground)')}>
            <span className={strong ? '' : mutedCls}>{label}</span>
            <span className="tabular-nums">{value === null ? pt('common.notSet') : money(value)}</span>
        </div>
    );

    return (
        <section className="rounded-panel border border-(--app-border) bg-(--app-surface) p-4" aria-label={pt('estimate.title')}>
            <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('estimate.title')}</h2>
            <div className="mt-2 text-sm">
                {line(pt('estimate.basic'), estimate.basic)}
                {estimate.allowances.map((allowance) => (
                    <div key={allowance.type_id} className="flex items-baseline justify-between gap-4 py-1 ps-4 text-xs">
                        <span className={mutedCls}>{name(allowance)}</span>
                        <span className="tabular-nums">{money(allowance.amount)}</span>
                    </div>
                ))}
                {line(pt('estimate.gross'), estimate.gross, true)}
                {line(pt('estimate.pensionEmployee'), estimate.pension_employee)}
                {line(pt('estimate.tax'), estimate.tax)}
                {line(pt('estimate.net'), estimate.net, true)}
                <div className="mt-2 grid gap-1 text-xs sm:grid-cols-2">
                    <span className={mutedCls}>{pt('estimate.pensionBase')}: <span className="tabular-nums text-(--app-foreground)">{money(estimate.pension_base)}</span></span>
                    <span className={mutedCls}>{pt('estimate.taxable')}: <span className="tabular-nums text-(--app-foreground)">{money(estimate.taxable)}</span></span>
                    <span className={mutedCls}>{pt('estimate.pensionEmployer')}: <span className="tabular-nums text-(--app-foreground)">{estimate.pension_employer === null ? pt('common.notSet') : money(estimate.pension_employer)}</span></span>
                </div>
            </div>
            <p className={cx(mutedCls, 'mt-3 text-xs')}>{pt('estimate.note')}</p>
        </section>
    );
}

/** Every pay line of an employee, newest first. */
export function RecordsTable({ rows, toolsId }: { rows: PayRecordRow[]; toolsId: string }): JSX.Element {
    const { pt, name, money } = usePay();

    return (
        <TitledTable title={pt('employee.history')} toolsId={toolsId} empty={rows.length === 0 ? { title: pt('employee.historyEmpty') } : null}>
            <THead>
                <Tr>
                    <Th>{pt('table.period')}</Th>
                    <Th>{pt('table.gradeStep')}</Th>
                    <Th className="text-end">{pt('table.basic')}</Th>
                    <Th>{pt('table.reason')}</Th>
                    <Th>{pt('table.organization')}</Th>
                    <Th>{pt('table.scale')}</Th>
                    <Th>{pt('table.notes')}</Th>
                </Tr>
            </THead>
            <TBody>
                {rows.map((row) => (
                    <Tr key={row.id}>
                        <Td><Period from={row.effective_from} to={row.effective_to} /></Td>
                        <Td>{row.grade ?? '—'}{row.step_no !== null ? ` / ${row.step_no}` : ''}</Td>
                        <Td className="text-end tabular-nums">{money(row.basic_salary)}</Td>
                        <Td>{pt(`reason.${row.reason}`)}</Td>
                        <Td>{name(row.organization)}</Td>
                        <Td>{row.scale?.name ?? '—'}</Td>
                        <Td className="max-w-xs truncate" title={row.notes ?? undefined}>{row.notes ?? ''}</Td>
                    </Tr>
                ))}
            </TBody>
        </TitledTable>
    );
}

/** Every allowance of an employee; an officer may end one that is in force. */
export function AllowancesTable({ rows, toolsId, today, endRoute }: { rows: PayAllowanceRow[]; toolsId: string; today: string; endRoute?: (allowanceId: string) => string }): JSX.Element {
    const { pt, name, money, percent } = usePay();
    const [ending, setEnding] = useState<string | null>(null);
    const [endsOn, setEndsOn] = useState(today);
    const open = (row: PayAllowanceRow) => row.effective_from <= today && (row.effective_to === null || row.effective_to >= today);
    const submitEnd = (event: FormEvent, row: PayAllowanceRow) => {
        event.preventDefault();
        if (!endRoute) return;
        router.post(endRoute(row.id), { effective_to: endsOn }, { preserveScroll: true, onSuccess: () => setEnding(null) });
    };

    return (
        <TitledTable title={pt('employee.allowances')} toolsId={toolsId} empty={rows.length === 0 ? { title: pt('employee.allowancesEmpty') } : null}>
            <THead>
                <Tr>
                    <Th>{pt('table.type')}</Th>
                    <Th className="text-end">{pt('table.figure')}</Th>
                    <Th className="text-end">{pt('table.monthly')}</Th>
                    <Th>{pt('table.period')}</Th>
                    <Th>{pt('table.notes')}</Th>
                    {endRoute && <Th className="text-end">{pt('table.actions')}</Th>}
                </Tr>
            </THead>
            <TBody>
                {rows.map((row) => (
                    <Tr key={row.id}>
                        <Td>{name(row.type)}</Td>
                        <Td className="text-end tabular-nums">{row.type?.calc_method === 'percent' ? percent(row.percent ?? row.type.default_percent) : money(row.amount ?? row.type?.default_amount ?? null)}</Td>
                        <Td className="text-end tabular-nums">{money(row.monthly)}</Td>
                        <Td><Period from={row.effective_from} to={row.effective_to} /></Td>
                        <Td className="max-w-xs truncate" title={row.notes ?? undefined}>{row.notes ?? ''}</Td>
                        {endRoute && (
                            <Td className="text-end">
                                {open(row) && ending !== row.id && <button type="button" className={secondaryBtn} onClick={() => { setEnding(row.id); setEndsOn(today); }}>{pt('employee.end')}</button>}
                                {ending === row.id && (
                                    <form onSubmit={(event) => submitEnd(event, row)} className="flex flex-wrap items-end justify-end gap-2">
                                        <label className="text-start text-xs">
                                            <span className={cx(mutedCls, 'mb-1 block text-xs')}>{pt('employee.endOn')}</span>
                                            <LocalizedDatePicker value={endsOn} min={row.effective_from} onChange={setEndsOn} />
                                        </label>
                                        <button type="submit" className={primaryBtn}>{pt('employee.end')}</button>
                                        <button type="button" className={secondaryBtn} onClick={() => setEnding(null)}>{pt('common.cancel')}</button>
                                    </form>
                                )}
                            </Td>
                        )}
                    </Tr>
                ))}
            </TBody>
        </TitledTable>
    );
}

export function Field({ id, label, error, help, children, className }: { id: string; label: string; error?: string; help?: ReactNode; children: ReactNode; className?: string }): JSX.Element {
    return (
        <div className={className}>
            <label htmlFor={id} className="mb-1 block text-xs font-medium text-(--app-muted-foreground)">{label}</label>
            {children}
            {help && <p className={cx(mutedCls, 'mt-1 text-xs')}>{help}</p>}
            {error && <p className="mt-1 text-xs text-red-700 dark:text-red-400">{error}</p>}
        </div>
    );
}

export function Toggle({ id, label, checked, onChange, disabled, help }: { id: string; label: string; checked: boolean; onChange: (value: boolean) => void; disabled?: boolean; help?: string }): JSX.Element {
    return (
        <label htmlFor={id} className={cx('flex items-start gap-2 text-sm', disabled && 'opacity-60')}>
            <input id={id} type="checkbox" className="mt-0.5 h-4 w-4 rounded border-(--app-border)" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
            <span>
                <span className="text-(--app-foreground)">{label}</span>
                {help && <span className={cx(mutedCls, 'block text-xs')}>{help}</span>}
            </span>
        </label>
    );
}

export { inputCls };
