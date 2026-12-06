import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { FileStatusBadge, Notice, inputCls, mutedCls, primaryBtn, secondaryBtn, usePersonnelFiles, type Bilingual, type FileRow, type Paginated } from '@/modules/personnel-files/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

type Duty = 'to_send' | 'to_close' | 'in_transit' | 'overdue' | 'incomplete' | 'empty';

interface Props {
    personnelFiles: Paginated<FileRow>;
    personnelFilters: { search: string; status: string; duty: string; organization: string };
    personnelOrganizations: Array<Bilingual & { id: string }>;
    personnelDutyCounts: Record<Duty, number>;
    personnelMissingCount: number;
    personnelCan: { open_missing: boolean; register_archive: boolean; settings: boolean };
    personnelCentralSet: boolean;
    personnelCentralRoleIdle?: boolean;
}

const DUTIES: Duty[] = ['to_send', 'to_close', 'in_transit', 'overdue', 'incomplete', 'empty'];

export default function Index({ personnelFiles, personnelFilters: filters, personnelOrganizations, personnelDutyCounts, personnelMissingCount, personnelCan, personnelCentralSet, personnelCentralRoleIdle = false }: Props): JSX.Element {
    const { pt, name, holder } = usePersonnelFiles();
    const [draft, setDraft] = useState(filters);
    const [confirmMissing, setConfirmMissing] = useState(false);
    const [opening, setOpening] = useState(false);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('personnel-files.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };
    const showDuty = (duty: Duty) => router.get(route('personnel-files.index'), filters.duty === duty ? {} : { duty });
    const hasFilters = Object.values(filters).some((value) => value !== '');

    return (
        <AuthenticatedLayout header={
            <PageHeader title={pt('index.title')} description={pt('index.description')} actions={
                <div className="flex flex-wrap gap-2">
                    {personnelCan.register_archive && <Link href={route('personnel-files.archive.create')} className={secondaryBtn}>{pt('index.registerArchive')}</Link>}
                    {personnelCan.open_missing && personnelMissingCount > 0 && (
                        <button type="button" className={cx(primaryBtn, 'gap-2')} onClick={() => setConfirmMissing(true)}>
                            <Plus className="h-4 w-4" aria-hidden />{pt('index.openMissing', { count: personnelMissingCount })}
                        </button>
                    )}
                </div>
            } />
        }>
            <Head title={pt('index.title')} />
            <div className="space-y-4 pb-4">
                {!personnelCentralSet && personnelCan.open_missing && <Notice tone="warning">{pt('index.noCentral')}</Notice>}
                {personnelCentralRoleIdle && <Notice tone="warning">{pt('index.centralRoleIdle')}</Notice>}
                {personnelCan.open_missing && personnelMissingCount > 0 && <Notice>{pt('index.missingNotice', { count: personnelMissingCount })}</Notice>}

                <div className="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    {DUTIES.map((duty) => (
                        <button key={duty} type="button" onClick={() => showDuty(duty)} aria-pressed={filters.duty === duty}
                            className={cx('rounded-panel border bg-(--app-surface) p-4 text-start transition hover:border-primary',
                                filters.duty === duty ? 'border-primary ring-2 ring-primary/30' : 'border-(--app-border)')}>
                            <div className={cx(mutedCls, 'text-xs')}>{pt(`duty.${duty}`)}</div>
                            <div className={cx('mt-1 text-2xl font-semibold', personnelDutyCounts[duty] > 0 && duty !== 'empty' ? 'text-amber-700 dark:text-amber-300' : 'text-(--app-foreground)')}>
                                {personnelDutyCounts[duty]}
                            </div>
                        </button>
                    ))}
                </div>

                <FilterPanel onSubmit={apply} onReset={() => router.get(route('personnel-files.index'))} hasActiveFilters={hasFilters}>
                    <FilterField label={pt('index.search')} wide>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={pt('index.status')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="">{pt('common.all')}</option>
                            <option value="active">{pt('status.active')}</option>
                            <option value="closed">{pt('status.closed')}</option>
                        </select>
                    </FilterField>
                    <FilterField label={pt('index.institution')}>
                        <select className={inputCls} value={draft.organization} onChange={(e) => setDraft({ ...draft, organization: e.target.value })}>
                            <option value="">{pt('common.all')}</option>
                            {personnelOrganizations.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={pt('index.duty')}>
                        <select className={inputCls} value={draft.duty} onChange={(e) => setDraft({ ...draft, duty: e.target.value })}>
                            <option value="">{pt('common.all')}</option>
                            {DUTIES.map((duty) => <option key={duty} value={duty}>{pt(`duty.${duty}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('index.tableTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{pt('index.tableDescription')}</p>
                    </div>
                    {personnelFiles.data.length === 0 ? <EmptyState title={pt('index.emptyTitle')} description={pt('index.emptyDescription')} /> : (
                        <TableTools id="personnel-files"><Table>
                            <THead>
                                <Tr>
                                    <Th>{pt('index.file')}</Th><Th>{pt('index.holder')}</Th><Th>{pt('index.keptBy')}</Th><Th>{pt('index.servingAt')}</Th>
                                    <Th>{pt('index.documents')}</Th><Th>{pt('index.state')}</Th><Th className="text-end">{pt('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {personnelFiles.data.map((file) => (
                                    <Tr key={file.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs">
                                            <Link href={route('personnel-files.show', file.id)} className="font-medium text-primary hover:underline">{file.file_number}</Link>
                                        </Td>
                                        <Td>
                                            <div className="font-medium text-(--app-foreground)">{holder(file)}</div>
                                            <div className={cx(mutedCls, 'text-xs')}>{file.employee_number ?? '—'}</div>
                                        </Td>
                                        <Td>{name(file.custodian)}</Td>
                                        <Td>{file.serving_at ? name(file.serving_at) : '—'}</Td>
                                        <Td>{file.documents_count}</Td>
                                        <Td>
                                            <div className="flex flex-col items-start gap-1">
                                                <FileStatusBadge status={file.status} reason={file.closure_reason} />
                                                {file.in_transit && <span className={badgeClassName('warning')}>{pt('index.onTheWayTo', { name: name(file.in_transit.to) })}</span>}
                                                {file.to_send && <span className={badgeClassName('info')} title={pt('duty.toSendHelp')}>{pt('duty.to_send')}</span>}
                                                {file.to_close && <span className={badgeClassName('danger')} title={pt('duty.toCloseHelp')}>{pt('duty.to_close')}</span>}
                                            </div>
                                        </Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: pt('common.open'), href: route('personnel-files.show', file.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={personnelFiles} />
            </div>

            <ConfirmationDialog open={confirmMissing} onClose={() => setConfirmMissing(false)} loading={opening}
                title={pt('index.openMissingTitle')} description={pt('index.openMissingDescription', { count: personnelMissingCount })}
                confirmLabel={pt('index.openMissing', { count: personnelMissingCount })} cancelLabel={pt('common.cancel')}
                onConfirm={() => router.post(route('personnel-files.open-missing'), {}, {
                    preserveScroll: true,
                    onStart: () => setOpening(true),
                    onFinish: () => { setOpening(false); setConfirmMissing(false); },
                })} />
        </AuthenticatedLayout>
    );
}
