import PageHeader from '@/Components/PageHeader';
import { TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { RatesMissing, TitledTable } from '@/modules/pay/components/Common';
import { usePay } from '@/modules/pay/lib/helpers';
import type { OrgRef } from '@/modules/pay/types';
import { Head, usePage } from '@inertiajs/react';
import type { JSX } from 'react';

interface Totals {
    employees: number;
    basic: string;
    allowances: string;
    gross: string;
    net: string | null;
}

interface Props {
    payTotals: (Totals & { organization: OrgRef })[];
    payGrand: Totals;
    payRatesSet: boolean;
    today: string;
}

/** Pay totals per institution in the reader's scope. No individual figure is shown. */
export default function Reports({ payTotals, payGrand, payRatesSet }: Props): JSX.Element {
    const { pt, name, money } = usePay();
    const permissions = ((usePage().props.auth as { permissions?: string[] } | undefined)?.permissions) ?? [];

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('reports.title')} description={pt('reports.description')} />}>
            <Head title={pt('reports.title')} />
            <div className="space-y-4 pb-4">
                {!payRatesSet && <RatesMissing canSettings={permissions.includes('pay.settings.manage')} />}
                <TitledTable title={pt('reports.tableTitle')} toolsId="pay-reports" empty={payTotals.length === 0 ? { title: pt('reports.empty') } : null}>
                    <THead>
                        <Tr>
                            <Th>{pt('reports.institution')}</Th>
                            <Th className="text-end">{pt('reports.employees')}</Th>
                            <Th className="text-end">{pt('table.basic')}</Th>
                            <Th className="text-end">{pt('table.allowances')}</Th>
                            <Th className="text-end">{pt('table.gross')}</Th>
                            <Th className="text-end">{pt('table.net')}</Th>
                        </Tr>
                    </THead>
                    <TBody>
                        {payTotals.map((row) => (
                            <Tr key={row.organization.id}>
                                <Td className="font-medium text-(--app-foreground)">{name(row.organization)}</Td>
                                <Td className="text-end tabular-nums">{row.employees}</Td>
                                <Td className="text-end tabular-nums">{money(row.basic)}</Td>
                                <Td className="text-end tabular-nums">{money(row.allowances)}</Td>
                                <Td className="text-end tabular-nums">{money(row.gross)}</Td>
                                <Td className="text-end tabular-nums">{row.net === null ? '—' : money(row.net)}</Td>
                            </Tr>
                        ))}
                        {payTotals.length > 1 && (
                            <Tr>
                                <Td className="font-semibold text-(--app-foreground)">{pt('reports.grand')}</Td>
                                <Td className="text-end font-semibold tabular-nums">{payGrand.employees}</Td>
                                <Td className="text-end font-semibold tabular-nums">{money(payGrand.basic)}</Td>
                                <Td className="text-end font-semibold tabular-nums">{money(payGrand.allowances)}</Td>
                                <Td className="text-end font-semibold tabular-nums">{money(payGrand.gross)}</Td>
                                <Td className="text-end font-semibold tabular-nums">{payGrand.net === null ? '—' : money(payGrand.net)}</Td>
                            </Tr>
                        )}
                    </TBody>
                </TitledTable>
            </div>
        </AuthenticatedLayout>
    );
}
