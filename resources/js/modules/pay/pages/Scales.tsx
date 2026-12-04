import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, ScaleStatusBadge, TitledTable } from '@/modules/pay/components/Common';
import { primaryBtn, usePay } from '@/modules/pay/lib/helpers';
import type { PayScaleRow } from '@/modules/pay/types';
import { Head, Link } from '@inertiajs/react';
import type { JSX } from 'react';

interface Props {
    payScales: PayScaleRow[];
    can: { manage: boolean };
}

/** The versions of the salary scale, one per row; a new scale and each scale's details have their own page. */
export default function Scales({ payScales, can }: Props): JSX.Element {
    const { pt } = usePay();

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('scales.title')} description={pt('scales.description')}
            actions={can.manage ? <Link href={route('pay.scales.create')} className={primaryBtn}>{pt('scales.newScale')}</Link> : undefined} />}>
            <Head title={pt('scales.title')} />
            <ActionErrors />
            <div className="space-y-4 pb-4">
                <TitledTable title={pt('scales.list')} toolsId="pay-scales" empty={payScales.length === 0 ? { title: pt('scales.empty') } : null}>
                    <THead>
                        <Tr>
                            <Th>{pt('table.name')}</Th>
                            <Th>{pt('table.legalReference')}</Th>
                            <Th>{pt('table.effectiveFrom')}</Th>
                            <Th>{pt('table.effectiveTo')}</Th>
                            <Th>{pt('table.status')}</Th>
                            <Th className="text-end">{pt('table.steps')}</Th>
                            <Th>{pt('table.confirmed')}</Th>
                            <Th className="text-end">{pt('table.actions')}</Th>
                        </Tr>
                    </THead>
                    <TBody>
                        {payScales.map((scale) => (
                            <Tr key={scale.id}>
                                <Td><Link href={route('pay.scales.show', scale.id)} className="font-medium text-primary hover:underline">{scale.name}</Link></Td>
                                <Td>{scale.legal_reference ?? '—'}</Td>
                                <Td><LocalizedDateDisplay value={scale.effective_from} /></Td>
                                <Td>{scale.effective_to ? <LocalizedDateDisplay value={scale.effective_to} /> : '—'}</Td>
                                <Td><ScaleStatusBadge status={scale.status} /></Td>
                                <Td className="text-end tabular-nums">{scale.steps_count ?? 0}</Td>
                                <Td>{scale.is_confirmed ? pt('common.yes') : pt('common.no')}</Td>
                                <Td className="text-end"><Link href={route('pay.scales.show', scale.id)} className="text-primary hover:underline">{pt('table.view')}</Link></Td>
                            </Tr>
                        ))}
                    </TBody>
                </TitledTable>
            </div>
        </AuthenticatedLayout>
    );
}
