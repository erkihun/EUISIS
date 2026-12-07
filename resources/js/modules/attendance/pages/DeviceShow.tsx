import ConfirmationDialog from '@/Components/ConfirmationDialog';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, DeviceStatusBadge, Notice, cardCls, dangerBtn, mutedCls, secondaryBtn, sectionTitleCls, useAttendance, type AttendanceDevice } from '@/modules/attendance/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX, type ReactNode } from 'react';

interface Props {
    attendanceDevice: AttendanceDevice;
    /** The full key, only on the page right after registering or renewing it. */
    attendanceCredential: string | null;
    attendanceApiUrl: string;
}

type Action = 'rotate' | 'suspend' | 'resume' | 'revoke';

function Row({ label, children }: { label: string; children: ReactNode }): JSX.Element {
    return (
        <div className="grid gap-1 py-2 sm:grid-cols-3">
            <dt className={cx(mutedCls, 'text-xs sm:text-sm')}>{label}</dt>
            <dd className="text-sm text-(--app-foreground) sm:col-span-2">{children}</dd>
        </div>
    );
}

/** One device: its details, its key (once), and stop, resume, renew or remove. */
export default function DeviceShow({ attendanceDevice: device, attendanceCredential: credential, attendanceApiUrl: apiUrl }: Props): JSX.Element {
    const { at, name, dateTime, am } = useAttendance();
    const [action, setAction] = useState<Action | null>(null);
    const [busy, setBusy] = useState(false);
    const [copied, setCopied] = useState(false);
    const revoked = device.status === 'revoked';

    const copy = async () => {
        if (!credential) return;
        try {
            await navigator.clipboard.writeText(credential);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };
    const run = (reason?: string) => {
        if (!action) return;
        const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAction(null); } };
        if (action === 'rotate') router.post(route('attendance.devices.rotate', device.id), {}, options);
        if (action === 'suspend' || action === 'resume') router.post(route('attendance.devices.active', device.id), { active: action === 'resume' }, options);
        if (action === 'revoke') router.post(route('attendance.devices.revoke', device.id), { reason: reason ?? '' }, options);
    };
    const dialog: Record<Action, { title: string; description: string; label: string; variant: 'warning' | 'danger' | 'success' }> = {
        rotate: { title: at('deviceShow.rotateTitle'), description: at('deviceShow.rotateDescription'), label: at('deviceShow.rotate'), variant: 'warning' },
        suspend: { title: at('deviceShow.suspendTitle'), description: at('deviceShow.suspendDescription'), label: at('deviceShow.suspend'), variant: 'warning' },
        resume: { title: at('deviceShow.resume'), description: '', label: at('deviceShow.resume'), variant: 'success' },
        revoke: { title: at('deviceShow.revokeTitle'), description: at('deviceShow.revokeDescription'), label: at('deviceShow.revoke'), variant: 'danger' },
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={device.name} description={`${device.device_code} · ${name(device.organization)}`} actions={
                <div className="flex flex-wrap gap-2">
                    {!revoked && <Link href={route('attendance.devices.edit', device.id)} className={secondaryBtn}>{at('common.edit')}</Link>}
                    <Link href={route('attendance.devices.index')} className={secondaryBtn}>{at('common.back')}</Link>
                </div>
            } />
        }>
            <Head title={device.name} />
            <div className="space-y-4 pb-4">
                <ActionErrors />

                {credential && (
                    <section className={cx(cardCls, 'space-y-3 border-amber-300 dark:border-amber-700')} aria-labelledby="device-key-title">
                        <h2 id="device-key-title" className={sectionTitleCls}>{at('deviceShow.keyTitle')}</h2>
                        <Notice tone="warning" role="alert">{at('deviceShow.keyOnce')}</Notice>
                        <div className="flex flex-wrap items-center gap-2">
                            <code className="min-w-0 flex-1 break-all rounded-control border border-(--app-border) bg-(--app-muted) px-3 py-2 font-mono text-sm">{credential}</code>
                            <button type="button" className={secondaryBtn} onClick={copy}>{copied ? at('deviceShow.copied') : at('deviceShow.copy')}</button>
                        </div>
                    </section>
                )}

                <div className="grid items-start gap-4 lg:grid-cols-2">
                <section className={cardCls}>
                    <dl className="divide-y divide-(--app-border)">
                        <Row label={at('devices.status')}><DeviceStatusBadge status={device.status} /></Row>
                        <Row label={at('common.institution')}>{name(device.organization)}</Row>
                        <Row label={at('devices.location')}>{device.location ?? '—'}</Row>
                        <Row label={at('devices.methods')}>{device.methods.map((method) => at(`method.${method}`)).join(am ? '፣ ' : ', ')}</Row>
                        <Row label={at('deviceShow.keyPrefix')}><code className="font-mono text-xs">{device.credential_prefix ? `${device.credential_prefix}…` : '—'}</code></Row>
                        <Row label={at('devices.lastSeen')}>{device.last_seen_at ? dateTime(device.last_seen_at) : at('devices.never')}</Row>
                        <Row label={at('deviceShow.software')}>{device.software_version ?? '—'}</Row>
                        {revoked && <Row label={at('deviceStatus.revoked')}>{at('deviceShow.revokedOn', { date: dateTime(device.revoked_at) })}</Row>}
                    </dl>
                </section>

                {!revoked && (
                    <section className={cx(cardCls, 'space-y-2')}>
                        <h2 className={sectionTitleCls}>{at('deviceShow.api')}</h2>
                        <code className="block break-all rounded-control border border-(--app-border) bg-(--app-muted) px-3 py-2 font-mono text-xs">{apiUrl}</code>
                        <p className={cx(mutedCls, 'text-xs')}>{at('deviceShow.apiHelp')}</p>
                        {device.methods.includes('qr') && (
                            <div className="space-y-1 border-t border-(--app-border) pt-3">
                                <a href={route('attendance.kiosk')} target="_blank" rel="noopener" className={secondaryBtn}>{at('deviceShow.kiosk')}</a>
                                <p className={cx(mutedCls, 'text-xs')}>{at('deviceShow.kioskHelp')}</p>
                            </div>
                        )}
                        {device.methods.includes('face_check') && (
                            <div className="space-y-1 border-t border-(--app-border) pt-3">
                                <a href={route('attendance.face-kiosk')} target="_blank" rel="noopener" className={secondaryBtn}>{at('deviceShow.faceKiosk')}</a>
                                <p className={cx(mutedCls, 'text-xs')}>{at('deviceShow.faceKioskHelp')}</p>
                            </div>
                        )}
                    </section>
                )}
                </div>

                {!revoked && (
                    <div className="flex flex-wrap justify-end gap-2">
                        <button type="button" className={secondaryBtn} onClick={() => setAction('rotate')}>{at('deviceShow.rotate')}</button>
                        {device.status === 'active'
                            ? <button type="button" className={secondaryBtn} onClick={() => setAction('suspend')}>{at('deviceShow.suspend')}</button>
                            : <button type="button" className={secondaryBtn} onClick={() => setAction('resume')}>{at('deviceShow.resume')}</button>}
                        <button type="button" className={dangerBtn} onClick={() => setAction('revoke')}>{at('deviceShow.revoke')}</button>
                    </div>
                )}
            </div>

            <ConfirmationDialog open={action !== null} onClose={() => setAction(null)} loading={busy}
                variant={action ? dialog[action].variant : 'default'} title={action ? dialog[action].title : ''}
                description={action && dialog[action].description !== '' ? dialog[action].description : undefined}
                requireReason={action === 'revoke'} reasonLabel={at('deviceShow.revokeReason')}
                confirmLabel={action ? dialog[action].label : ''} cancelLabel={at('common.cancel')} onConfirm={run} />
        </AuthenticatedLayout>
    );
}
