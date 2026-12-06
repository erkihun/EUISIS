import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { MovementBadge, inputCls, mutedCls, usePersonnelFiles, type Movement, type Paginated } from '@/modules/personnel-files/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

type Row = Movement & {
    file: { id: string; file_number: string; holder_name: string; holder_name_en: string | null; employee_number: string | null };
    can_receive: boolean;
    can_cancel: boolean;
};

interface Props {
    personnelMovements: Paginated<Row>;
    personnelFilters: { direction: 'incoming' | 'outgoing'; status: string };
}

export default function Movements({ personnelMovements, personnelFilters: filters }: Props): JSX.Element {
    const { pt, name, holder, dateTime } = usePersonnelFiles();
    const [draft, setDraft] = useState(filters);
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);
    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('personnel-files.movements.index'), draft, { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('movements.title')} description={pt('movements.description')} />}>
            <Head title={pt('movements.title')} />
            <div className="space-y-4 pb-4">
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('personnel-files.movements.index'))} hasActiveFilters={filters.direction !== 'incoming' || filters.status !== 'in_transit'}>
                    <FilterField label={pt('movements.direction')}>
                        <select className={inputCls} value={draft.direction} onChange={(e) => setDraft({ ...draft, direction: e.target.value as 'incoming' | 'outgoing' })}>
                            <option value="incoming">{pt('movements.incoming')}</option>
                            <option value="outgoing">{pt('movements.outgoing')}</option>
                        </select>
                    </FilterField>
                    <FilterField label={pt('movements.status')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="in_transit">{pt('movementStatus.in_transit')}</option>
                            <option value="received">{pt('movementStatus.received')}</option>
                            <option value="cancelled">{pt('movementStatus.cancelled')}</option>
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('movements.tableTitle')}</h2>
                    </div>
                    {personnelMovements.data.length === 0 ? <EmptyState title={pt('movements.emptyTitle')} description={pt('movements.emptyDescription')} /> : (
                        <TableTools id="personnel-file-movements-list"><Table>
                            <THead>
                                <Tr>
                                    <Th>{pt('movements.file')}</Th><Th>{pt('movements.holder')}</Th><Th>{pt('show.kind')}</Th><Th>{pt('show.from')}</Th><Th>{pt('show.to')}</Th>
                                    <Th>{pt('movements.sentOn')}</Th><Th>{pt('show.dispatchReference')}</Th><Th>{pt('movements.status')}</Th><Th className="text-end">{pt('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {personnelMovements.data.map((row) => (
                                    <Tr key={row.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs"><Link href={route('personnel-files.show', row.file.id)} className="font-medium text-primary hover:underline">{row.file.file_number}</Link></Td>
                                        <Td>
                                            <div className="font-medium text-(--app-foreground)">{holder(row.file)}</div>
                                            <div className={cx(mutedCls, 'text-xs')}>{row.file.employee_number ?? '—'}</div>
                                        </Td>
                                        <Td>{pt(`movementKind.${row.kind}`)}</Td>
                                        <Td>{name(row.from)}</Td>
                                        <Td>{name(row.to)}</Td>
                                        <Td>
                                            <div className="whitespace-nowrap">{dateTime(row.sent_at)}</div>
                                            {row.sent_by && <div className={cx(mutedCls, 'text-xs')}>{pt('show.by', { name: row.sent_by })}</div>}
                                        </Td>
                                        <Td>{row.dispatch_reference ?? '—'}</Td>
                                        <Td><MovementBadge status={row.status} overdue={row.overdue} /></Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: pt('show.receive'), href: route('personnel-files.movements.receive.edit', row.id), show: row.can_receive },
                                                    { label: pt('common.open'), href: route('personnel-files.show', row.file.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                    { label: pt('show.cancelSending'), onClick: () => setCancelling(row), show: row.can_cancel, variant: 'danger' },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={personnelMovements} />
            </div>

            <ConfirmationDialog open={cancelling !== null} onClose={() => setCancelling(null)} variant="warning" requireReason loading={busy}
                title={pt('show.cancelTitle')} description={pt('show.cancelDescription')} confirmLabel={pt('show.cancelSending')} cancelLabel={pt('common.keep')}
                onConfirm={(reason) => cancelling && router.post(route('personnel-files.movements.cancel', cancelling.id), { reason: reason ?? '' }, {
                    preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setCancelling(null); },
                })} />
        </AuthenticatedLayout>
    );
}
