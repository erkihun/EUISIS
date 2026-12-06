import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { DownloadIcon, EyeIcon, PencilIcon, Plus, TrashIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, FileStatusBadge, MovementBadge, Notice, cardCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, usePersonnelFiles,
    type Bilingual, type FileDocument, type FileRow, type Movement,
} from '@/modules/personnel-files/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX, type ReactNode } from 'react';

interface FileDetail extends FileRow {
    opened_on: string | null;
    closed_on: string | null;
    closure_note: string | null;
    last_organization: Bilingual | null;
    location: { room: string | null; shelf: string | null; box: string | null };
    note: string | null;
    employee: { id: string; status: string | null; position: Bilingual | null } | null;
    open_movement: Movement | null;
    documents: FileDocument[];
    movements: Movement[];
    missing_required?: Bilingual[];
    can: { edit: boolean; send: boolean; close: boolean; send_to_archive: boolean; locate: boolean; receive: boolean; cancel: boolean; history: boolean };
}

interface Props {
    personnelFile: FileDetail;
    personnelShowHistory: boolean;
}

function Detail({ label, children }: { label: string; children: ReactNode }): JSX.Element {
    return (
        <div>
            <dt className={cx(mutedCls, 'text-xs')}>{label}</dt>
            <dd className="mt-0.5 text-sm text-(--app-foreground)">{children}</dd>
        </div>
    );
}

export default function Show({ personnelFile: file, personnelShowHistory }: Props): JSX.Element {
    const { pt, name, holder, size, dateTime } = usePersonnelFiles();
    const [removing, setRemoving] = useState<FileDocument | null>(null);
    const [cancelling, setCancelling] = useState(false);
    const [busy, setBusy] = useState(false);
    const location = [file.location.room, file.location.shelf, file.location.box].some(Boolean)
        ? [file.location.room && `${pt('show.room')} ${file.location.room}`, file.location.shelf && `${pt('show.shelf')} ${file.location.shelf}`, file.location.box && `${pt('show.box')} ${file.location.box}`].filter(Boolean).join(' · ')
        : '—';
    const openDocument = (doc: FileDocument, download: boolean) => window.open(route('personnel-files.documents.view', download ? { document: doc.id, download: 1 } : { document: doc.id }), '_blank', 'noopener');

    return (
        <AuthenticatedLayout header={
            <PageHeader title={pt('show.title', { number: file.file_number })} description={holder(file)} backHref={route('personnel-files.index')} actions={
                <div className="flex flex-wrap gap-2">
                    {file.can.edit && <Link href={route('personnel-files.documents.create', file.id)} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{pt('show.add')}</Link>}
                    {file.can.receive && file.open_movement && <Link href={route('personnel-files.movements.receive.edit', file.open_movement.id)} className={primaryBtn}>{pt('show.receive')}</Link>}
                    {file.can.send && <Link href={route('personnel-files.send.edit', file.id)} className={secondaryBtn}>{pt('show.send', { name: name(file.serving_at) })}</Link>}
                    {file.can.send_to_archive && <Link href={route('personnel-files.send-to-archive.edit', file.id)} className={secondaryBtn}>{pt('show.sendToArchive')}</Link>}
                    {file.can.locate && <Link href={route('personnel-files.details.edit', file.id)} className={secondaryBtn}>{pt('show.editDetails')}</Link>}
                    {file.can.close && <Link href={route('personnel-files.close.edit', file.id)} className={secondaryBtn}>{pt('show.close')}</Link>}
                    {file.can.cancel && <button type="button" className={secondaryBtn} onClick={() => setCancelling(true)}>{pt('show.cancelSending')}</button>}
                </div>
            } />
        }>
            <Head title={pt('show.title', { number: file.file_number })} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                {file.open_movement && (
                    <Notice tone="warning">{pt('show.inTransit', { from: name(file.open_movement.from), to: name(file.open_movement.to), date: dateTime(file.open_movement.sent_at) })}</Notice>
                )}
                {!file.open_movement && !file.can.edit && !file.can.locate && <Notice>{pt('show.readOnly')}</Notice>}
                {file.to_send && <Notice>{pt('duty.toSendHelp')}</Notice>}
                {file.to_close && <Notice tone="warning">{pt('duty.toCloseHelp')}</Notice>}
                {(file.missing_required?.length ?? 0) > 0 && (
                    <Notice tone="warning">{pt('form.missingWarn', { types: (file.missing_required ?? []).map((type) => name(type)).join('፣ ') })}</Notice>
                )}

                <section className={cardCls} aria-labelledby="pf-details">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 id="pf-details" className={sectionTitleCls}>{holder(file)}</h2>
                        <FileStatusBadge status={file.status} reason={file.closure_reason} />
                    </div>
                    {file.employee === null && <p className={cx(mutedCls, 'mb-4')}>{pt('show.archiveOnly')}</p>}
                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Detail label={pt('show.employeeNumber')}>
                            {file.employee_number ?? '—'}
                            {file.employee && <> · <Link href={route('employees.show', file.employee.id)} className="text-primary hover:underline">{pt('show.employeePage')}</Link></>}
                        </Detail>
                        <Detail label={pt('show.position')}>{file.employee?.position ? name(file.employee.position) : '—'}</Detail>
                        <Detail label={pt('show.keptBy')}>{name(file.custodian)}</Detail>
                        <Detail label={pt('show.servingAt')}>{file.serving_at ? name(file.serving_at) : '—'}</Detail>
                        <Detail label={pt('show.openedOn')}>{file.opened_on ? <LocalizedDateDisplay value={file.opened_on} /> : '—'}</Detail>
                        {file.status === 'closed' && (
                            <>
                                <Detail label={pt('show.closureReason')}>{file.closure_reason ? pt(`reasons.${file.closure_reason}`) : '—'}</Detail>
                                <Detail label={pt('show.closedOn')}>{file.closed_on ? <LocalizedDateDisplay value={file.closed_on} /> : '—'}</Detail>
                                <Detail label={pt('show.lastInstitution')}>{name(file.last_organization)}</Detail>
                            </>
                        )}
                        <Detail label={pt('show.location')}>{location}</Detail>
                        {file.closure_note && <Detail label={pt('show.note')}>{file.closure_note}</Detail>}
                        {file.note && <Detail label={pt('show.note')}>{file.note}</Detail>}
                    </dl>
                </section>

                <TableCard>
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-(--app-border) px-4 py-3">
                        <div>
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('show.documentsTitle')}</h2>
                            <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{pt('show.documentsDescription')}</p>
                        </div>
                        {file.can.history && (
                            <Link href={route('personnel-files.show', personnelShowHistory ? { personnelFile: file.id } : { personnelFile: file.id, history: 1 })} preserveScroll className="text-sm text-primary hover:underline">
                                {pt(personnelShowHistory ? 'show.hideHistory' : 'show.showHistory')}
                            </Link>
                        )}
                    </div>
                    {file.documents.length === 0 ? <EmptyState title={pt('show.noDocuments')} /> : (
                        <TableTools id="personnel-file-documents"><Table>
                            <THead>
                                <Tr>
                                    <Th>{pt('show.type')}</Th><Th>{pt('show.documentTitle')}</Th><Th>{pt('show.reference')}</Th><Th>{pt('show.date')}</Th>
                                    <Th>{pt('show.pages')}</Th><Th>{pt('show.size')}</Th><Th>{pt('show.uploaded')}</Th><Th className="text-end">{pt('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {file.documents.map((doc) => (
                                    <Tr key={doc.id} className={doc.state === 'current' ? undefined : 'opacity-70'}>
                                        <Td>
                                            <div>{name(doc.type)}</div>
                                            {doc.confidential && <span className={badgeClassName('warning')} title={pt('show.confidentialHelp')}>{pt('show.confidential')}</span>}
                                            {doc.state !== 'current' && <span className={badgeClassName(doc.state === 'removed' ? 'danger' : 'neutral')}>{pt(`show.${doc.state}`)}</span>}
                                        </Td>
                                        <Td>
                                            {doc.can_open === false
                                                ? <span className="font-medium">{doc.title || doc.original_name}</span>
                                                : <button type="button" className="text-start font-medium text-primary hover:underline" onClick={() => openDocument(doc, false)}>{doc.title || doc.original_name}</button>}
                                            {doc.note && <div className={cx(mutedCls, 'text-xs')}>{doc.note}</div>}
                                            {doc.state === 'removed' && <div className="text-xs text-red-700 dark:text-red-400">{pt('show.removedBecause', { name: doc.removed_by ?? '—', reason: doc.removal_reason ?? '' })}</div>}
                                        </Td>
                                        <Td>{doc.reference_number ?? '—'}</Td>
                                        <Td className="whitespace-nowrap">{doc.document_date ? <LocalizedDateDisplay value={doc.document_date} /> : '—'}</Td>
                                        <Td>{doc.page_count ?? '—'}</Td>
                                        <Td className="whitespace-nowrap">{size(doc.size_bytes)}</Td>
                                        <Td>
                                            <div>{doc.uploaded_by ?? '—'}</div>
                                            <div className={cx(mutedCls, 'text-xs')}>{dateTime(doc.uploaded_at)}</div>
                                        </Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: pt('show.view'), onClick: () => openDocument(doc, false), show: doc.can_open !== false, icon: <EyeIcon className="h-4 w-4" /> },
                                                    { label: pt('show.download'), onClick: () => openDocument(doc, true), show: doc.can_open !== false, icon: <DownloadIcon className="h-4 w-4" /> },
                                                    { label: pt('show.replace'), href: route('personnel-files.documents.replace.edit', doc.id), show: file.can.edit && doc.state === 'current', icon: <PencilIcon className="h-4 w-4" /> },
                                                    { label: pt('show.remove'), onClick: () => setRemoving(doc), show: file.can.edit && doc.state === 'current', variant: 'danger', icon: <TrashIcon className="h-4 w-4" /> },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('show.movementsTitle')}</h2>
                    </div>
                    {file.movements.length === 0 ? <p className={cx(mutedCls, 'px-4 py-6')}>{pt('show.noMovements')}</p> : (
                        <TableTools id="personnel-file-movements"><Table>
                            <THead>
                                <Tr>
                                    <Th>{pt('show.kind')}</Th><Th>{pt('show.from')}</Th><Th>{pt('show.to')}</Th><Th>{pt('show.sent')}</Th>
                                    <Th>{pt('show.received')}</Th><Th>{pt('show.dispatchReference')}</Th><Th>{pt('movements.status')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {file.movements.map((movement) => (
                                    <Tr key={movement.id}>
                                        <Td>{pt(`movementKind.${movement.kind}`)}</Td>
                                        <Td>{name(movement.from)}</Td>
                                        <Td>{name(movement.to)}</Td>
                                        <Td>
                                            <div className="whitespace-nowrap">{dateTime(movement.sent_at)}</div>
                                            {movement.sent_by && <div className={cx(mutedCls, 'text-xs')}>{pt('show.by', { name: movement.sent_by })}</div>}
                                            {movement.note && <div className={cx(mutedCls, 'text-xs')}>{movement.note}</div>}
                                        </Td>
                                        <Td>
                                            <div className="whitespace-nowrap">{dateTime(movement.received_at)}</div>
                                            {movement.received_by && <div className={cx(mutedCls, 'text-xs')}>{pt('show.by', { name: movement.received_by })}</div>}
                                            {movement.receive_note && <div className={cx(mutedCls, 'text-xs')}>{movement.receive_note}</div>}
                                        </Td>
                                        <Td>{movement.dispatch_reference ?? '—'}</Td>
                                        <Td><MovementBadge status={movement.status} overdue={movement.overdue} /></Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
            </div>

            <ConfirmationDialog open={removing !== null} onClose={() => setRemoving(null)} variant="danger" requireReason loading={busy}
                title={pt('show.removeTitle')} description={pt('show.removeDescription')} confirmLabel={pt('show.remove')} cancelLabel={pt('common.keep')}
                onConfirm={(reason) => removing && router.post(route('personnel-files.documents.remove', removing.id), { reason: reason ?? '' }, {
                    preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setRemoving(null); },
                })} />
            <ConfirmationDialog open={cancelling} onClose={() => setCancelling(false)} variant="warning" requireReason loading={busy}
                title={pt('show.cancelTitle')} description={pt('show.cancelDescription')} confirmLabel={pt('show.cancelSending')} cancelLabel={pt('common.keep')}
                onConfirm={(reason) => file.open_movement && router.post(route('personnel-files.movements.cancel', file.open_movement.id), { reason: reason ?? '' }, {
                    preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setCancelling(false); },
                })} />
        </AuthenticatedLayout>
    );
}
