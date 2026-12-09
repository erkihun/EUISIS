import PageHeader from '@/Components/PageHeader';
import ProfileTabs from '@/Components/employees/portal/ProfileTabs';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { AllowancesTable, EstimateCard, Notice, Period, RecordsTable } from '@/modules/pay/components/Common';
import { mutedCls, panelCls, usePay } from '@/modules/pay/lib/helpers';
import type { EmployeeRef, PayAllowanceRow, PayEstimate, PayRecordRow } from '@/modules/pay/types';
import { Head } from '@inertiajs/react';
import type { JSX } from 'react';

interface Props {
    hasEmployee: boolean;
    payEmployee: EmployeeRef | null;
    payCurrent: PayRecordRow | null;
    payEstimate: PayEstimate | null;
    payAllowancesSuspended?: boolean;
    payRecords: PayRecordRow[];
    payAllowances: PayAllowanceRow[];
    today: string;
}

/** My Portal > My pay: the signed-in employee's own salary, allowances and monthly figure. */
export default function MyPay({ hasEmployee, payCurrent, payEstimate, payAllowancesSuspended, payRecords, payAllowances, today }: Props): JSX.Element {
    const { pt, money, name } = usePay();

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('my.title')} description={pt('my.description')} />}>
            <Head title={pt('my.title')} />
            <div className="space-y-4 pb-4">
                <ProfileTabs />
                {!hasEmployee &&<Notice tone="warning">{pt('my.noEmployee')}</Notice>}
                {hasEmployee && !payCurrent && <Notice tone="info">{pt('my.noPay')}</Notice>}
                {payEstimate && !payEstimate.rates_set && <Notice tone="warning">{pt('common.ratesMissing')}</Notice>}
                {payAllowancesSuspended && <Notice tone="info">{pt('common.allowancesSuspended')}</Notice>}
                {payCurrent && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <section className={cx(panelCls, 'p-4')} aria-label={pt('employee.current')}>
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('employee.current')}</h2>
                            <dl className="mt-2 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                                <div><dt className={mutedCls}>{pt('table.basic')}</dt><dd className="text-lg font-semibold tabular-nums text-(--app-foreground)">{money(payCurrent.basic_salary)}</dd></div>
                                <div><dt className={mutedCls}>{pt('table.gradeStep')}</dt><dd>{payCurrent.grade ?? '—'}{payCurrent.step_no !== null ? ` / ${payCurrent.step_no}` : ''}</dd></div>
                                <div><dt className={mutedCls}>{pt('table.period')}</dt><dd><Period from={payCurrent.effective_from} to={payCurrent.effective_to} /></dd></div>
                                <div><dt className={mutedCls}>{pt('table.organization')}</dt><dd>{name(payCurrent.organization)}</dd></div>
                            </dl>
                        </section>
                        {payEstimate && <EstimateCard estimate={payEstimate} />}
                    </div>
                )}
                {hasEmployee && (
                    <>
                        <RecordsTable rows={payRecords} toolsId="my-pay-records" />
                        <AllowancesTable rows={payAllowances} toolsId="my-pay-allowances" today={today} />
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
