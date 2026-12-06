import EmptyState from '@/Components/EmptyState';
import { EyeIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { DeviceStatusBadge, inputCls, mutedCls, primaryBtn, useAttendance, type AttendanceDevice, type Paginated } from '@/modules/attendance/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    attendanceDevices: Paginated<AttendanceDevice>;
    attendanceFilters: { status: string; search: string };
}

/** The readers that send check-ins, in the institutions the viewer manages devices for. */
export default function Devices({ attendanceDevices: devices, attendanceFilters: filters }: Props): JSX.Element {
    const { at, name, dateTime, am } = useAttendance();
    const [draft, setDraft] = useState(filters);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('attendance.devices.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={at('devices.title')} description={at('devices.description')} actions={
                <Link href={route('attendance.devices.create')} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{at('devices.add')}</Link>
            } />
        }>
            <Head title={at('devices.title')} />
            <div className="space-y-4 pb-4">
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('attendance.devices.index'))} hasActiveFilters={filters.status !== '' || filters.search !== ''}>
                    <FilterField label={at('common.search')} wide>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={at('devices.status')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="">{at('common.all')}</option>
                            {(['active', 'suspended', 'revoked'] as const).map((status) => <option key={status} value={status}>{at(`deviceStatus.${status}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{at('devices.tableTitle')}</h2>
                    </div>
                    {devices.data.length === 0 ? <EmptyState title={at('devices.emptyTitle')} description={at('devices.emptyDescription')} /> : (
                        <TableTools id="attendance-devices"><Table>
                            <THead>
                                <Tr>
                                    <Th>{at('devices.code')}</Th><Th>{at('devices.name')}</Th><Th>{at('common.institution')}</Th><Th>{at('devices.location')}</Th>
                                    <Th>{at('devices.methods')}</Th><Th>{at('devices.lastSeen')}</Th><Th>{at('devices.status')}</Th><Th className="text-end">{at('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {devices.data.map((device) => (
                                    <Tr key={device.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs">{device.device_code}</Td>
                                        <Td><Link href={route('attendance.devices.show', device.id)} className="font-medium text-primary hover:underline">{device.name}</Link></Td>
                                        <Td>{name(device.organization)}</Td>
                                        <Td>{device.location ?? '—'}</Td>
                                        <Td>{device.methods.map((method) => at(`method.${method}`)).join(am ? '፣ ' : ', ')}</Td>
                                        <Td className={cx('whitespace-nowrap', !device.last_seen_at && mutedCls)}>{device.last_seen_at ? dateTime(device.last_seen_at) : at('devices.never')}</Td>
                                        <Td><DeviceStatusBadge status={device.status} /></Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: at('common.open'), href: route('attendance.devices.show', device.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={devices} />
            </div>
        </AuthenticatedLayout>
    );
}
