import { FileStatusBadge, cardCls, mutedCls, secondaryBtn, usePersonnelFiles, type FileStatus } from '@/modules/personnel-files/lib';
import { Link, router } from '@inertiajs/react';
import { useState, type JSX } from 'react';

export interface EmployeePersonnelFileCard {
    file: {
        id: string;
        file_number: string;
        status: FileStatus;
        document_count: number;
        in_transit: boolean;
        custodian: { name_en: string | null; name_am: string | null };
    } | null;
    can_open: boolean;
}

/** The personnel file block on the employee page: the file at a glance, or a button to open one. */
export default function EmployeeFileCard({ card, employeeId }: { card: EmployeePersonnelFileCard; employeeId: string }): JSX.Element {
    const { pt, name } = usePersonnelFiles();
    const [busy, setBusy] = useState(false);
    const file = card.file;

    return (
        <div className={cardCls}>
            <h3 className="mb-4 text-sm font-semibold text-(--app-foreground)">{pt('employeeCard.title')}</h3>
            {file ? (
                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <div className="min-w-0 space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-mono text-xs font-medium text-(--app-foreground)">{file.file_number}</span>
                            <FileStatusBadge status={file.status} />
                        </div>
                        <p className={mutedCls}>
                            {pt('employeeCard.documents', { count: file.document_count })} · {name(file.custodian)}
                        </p>
                        {file.in_transit && <p className="text-xs font-medium text-amber-700">{pt('employeeCard.onTheWay')}</p>}
                    </div>
                    <Link href={route('personnel-files.show', file.id)} className={secondaryBtn}>{pt('employeeCard.open')}</Link>
                </div>
            ) : (
                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p className={mutedCls}>{pt('employeeCard.none')}</p>
                    {card.can_open && (
                        <button type="button" className={secondaryBtn} disabled={busy}
                            onClick={() => router.post(route('personnel-files.open', employeeId), {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                            {pt('employeeCard.create')}
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
