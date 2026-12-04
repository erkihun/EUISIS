import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import StatusBadge from '@/Components/StatusBadge';
import { useLocale } from '@/hooks/useLocale';
import { Component, lazy, Suspense, useMemo, type JSX, type ReactNode } from 'react';
import { FieldWorkStatusBadge, FlagBadge, LocationBadge } from './Badges';
import { destinationName, employeeName, named, panelCls } from './helpers';
import type { RecordedPosition } from './RequestMap';
import type { FieldWorkDetail } from './types';

const RequestMap = lazy(() => import('./RequestMap'));

/** A map that failed (tiles blocked, offline, script error) leaves the written coordinates below. */
class MapBoundary extends Component<{ fallback: ReactNode; children: ReactNode }, { failed: boolean }> {
    state = { failed: false };

    static getDerivedStateFromError(): { failed: boolean } {
        return { failed: true };
    }

    render(): ReactNode {
        return this.state.failed ? this.props.fallback : this.props.children;
    }
}

/**
 * The destination and every recorded position on one map. The server sends
 * `map` only when the viewer may see at least one point, so the section's
 * presence never reveals more than the written coordinates already do.
 */
function MapSection({ fieldWork }: { fieldWork: FieldWorkDetail }): JSX.Element | null {
    const { t, locale } = useLocale();
    const positions = useMemo<RecordedPosition[]>(
        () => fieldWork.participants.flatMap((p) => p.events
            .filter((e) => e.latitude !== undefined && e.longitude !== undefined)
            .map((e) => ({
                id: e.id,
                kind: e.event_type,
                lat: e.latitude as number,
                lng: e.longitude as number,
                accuracy_m: e.accuracy_m ?? null,
                label: `${employeeName(p.employee, locale)} · ${t(`fieldWork.eventTypes.${e.event_type}`)}`,
            }))),
        [fieldWork.participants, locale, t],
    );
    const expected = fieldWork.destination_details.expected_point;
    if (!fieldWork.map || (!expected && positions.length === 0)) return null;

    const boxCls = 'flex h-72 w-full items-center justify-center rounded-lg p-4 text-center text-sm text-(--app-muted-foreground) sm:h-96';

    return (
        <Section title={t('fieldWork.show.map')}>
            <MapBoundary fallback={<div className={`${boxCls} border border-dashed border-(--app-border)`}>{t('fieldWork.show.mapUnavailable')}</div>}>
                <Suspense fallback={<div aria-busy="true" className={`${boxCls} animate-pulse bg-(--app-surface-muted)`}>{t('fieldWork.show.mapLoading')}</div>}>
                    <RequestMap
                        config={fieldWork.map}
                        destination={expected ? { lat: expected.latitude, lng: expected.longitude, radius_m: expected.radius_m } : null}
                        destinationLabel={`${t('fieldWork.show.mapDestination')} · ${destinationName(fieldWork, locale)}`}
                        positions={positions}
                        label={t('fieldWork.show.mapLabel')}
                    />
                </Suspense>
            </MapBoundary>
            <p className="mt-2 text-xs text-(--app-muted-foreground)">{t('fieldWork.show.mapHint')}</p>
        </Section>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className={`${panelCls} p-4`}>
            <h2 className="mb-2 text-sm font-semibold text-(--app-foreground)">{title}</h2>
            {children}
        </section>
    );
}

function Meta({ rows }: { rows: [string, ReactNode][] }) {
    return (
        <dl className="grid gap-x-4 gap-y-1.5 text-sm sm:grid-cols-[12rem_1fr]">
            {rows.map(([label, value]) => (
                <div key={label} className="contents">
                    <dt className="text-(--app-muted-foreground)">{label}</dt>
                    <dd className="whitespace-pre-line wrap-break-word text-(--app-foreground)">{value ?? '—'}</dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * The read-only body of a field work request, shared by My Portal and the
 * management detail page. GPS rows show the verification status; coordinates
 * render only when the server sent them (precise-location permission).
 */
export default function DetailSections({ fieldWork }: { fieldWork: FieldWorkDetail }): JSX.Element {
    const { t, locale } = useLocale();
    const d = fieldWork.destination_details;

    const summary: [string, ReactNode][] = [
        [t('fieldWork.show.requester'), `${employeeName(fieldWork.requester, locale)} (${fieldWork.requester?.employee_number ?? ''})`],
        [t('fieldWork.show.placement'), [fieldWork.organization, fieldWork.organization_unit, fieldWork.position].map((p) => named(p ?? undefined, locale)).filter(Boolean).join(' · ') || '—'],
        [t('fieldWork.fields.type'), named(fieldWork.type ?? undefined, locale) || '—'],
        [t('fieldWork.fields.purpose'), fieldWork.purpose],
    ];
    if (fieldWork.activity_description) summary.push([t('fieldWork.fields.activity'), fieldWork.activity_description]);
    summary.push(
        [t('fieldWork.columns.schedule'), <span key="s">{t(`fieldWork.scheduleTypes.${fieldWork.schedule_type}`)} · <LocalizedDateDisplay value={fieldWork.starts_at} withTime /> → <LocalizedDateDisplay value={fieldWork.expected_return_at} withTime /></span>],
        [t('fieldWork.show.supervisor'), fieldWork.supervisor?.name ?? '—'],
    );

    const destination: [string, ReactNode][] = [
        [t('fieldWork.fields.destinationType'), t(`fieldWork.destinationTypes.${fieldWork.destination_type}`)],
        [t('fieldWork.columns.destination'), destinationName(fieldWork, locale)],
    ];
    if (d.organization_unit) destination.push([t('fieldWork.fields.destinationUnit'), named(d.organization_unit, locale)]);
    if (d.address) destination.push([t('fieldWork.fields.address'), d.address]);
    if (d.contact_person) destination.push([t('fieldWork.fields.contactPerson'), d.contact_person]);
    if (d.contact_phone) destination.push([t('fieldWork.fields.contactPhone'), d.contact_phone]);
    if (d.expected_point) destination.push([t('fieldWork.fields.expectedPoint'), `${d.expected_point.latitude}, ${d.expected_point.longitude} (± ${d.expected_point.radius_m} m)`]);

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-base font-semibold text-(--app-foreground)">{fieldWork.reference_number}</span>
                <FieldWorkStatusBadge status={fieldWork.status} />
                {fieldWork.monitoring_flag && <FlagBadge flag={fieldWork.monitoring_flag} />}
                {fieldWork.status === 'pending_supervisor_approval' && fieldWork.supervisor_resolution === 'supervisor_not_resolved' && <FlagBadge flag="supervisor_not_resolved" />}
            </div>

            {fieldWork.status === 'pending_supervisor_approval' && fieldWork.supervisor_resolution === 'supervisor_not_resolved' && (
                <p role="status" className="rounded-panel border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">{t('fieldWork.show.supervisorNotResolved')}</p>
            )}

            <Section title={t('fieldWork.form.sectionWork')}><Meta rows={summary} /></Section>
            <Section title={t('fieldWork.form.sectionDestination')}><Meta rows={destination} /></Section>

            <MapSection fieldWork={fieldWork} />

            {fieldWork.decision && (
                <Section title={t('fieldWork.show.decision')}>
                    <Meta rows={[
                        [t('fieldWork.columns.status'), <FieldWorkStatusBadge key="st" status={fieldWork.status} />],
                        [t('fieldWork.show.supervisor'), fieldWork.decision.by ?? '—'],
                        [t('fieldWork.show.decidedAt'), <LocalizedDateDisplay key="at" value={fieldWork.decision.at} withTime />],
                        ...(fieldWork.decision.reason ? [[t('fieldWork.fields.reason'), fieldWork.decision.reason] as [string, ReactNode]] : []),
                    ]} />
                </Section>
            )}

            <Section title={t('fieldWork.show.participants')}>
                {fieldWork.location_visibility === 'precise' && <p className="mb-2 text-xs text-amber-800 dark:text-amber-300">{t('fieldWork.gps.precise')}</p>}
                <ul className="divide-y divide-(--app-border)">
                    {fieldWork.participants.map((p) => (
                        <li key={p.id} className="py-2 text-sm">
                            <p className="font-medium text-(--app-foreground)">
                                {employeeName(p.employee, locale)} <span className="text-xs font-normal text-(--app-muted-foreground)">· {p.employee?.employee_number} · {t(`fieldWork.roles.${p.role}`)}</span>
                            </p>
                            <p className="text-xs text-(--app-muted-foreground)">
                                {p.checked_in_at ? <>{t('fieldWork.show.checkedIn')} <LocalizedDateDisplay value={p.checked_in_at} withTime /></> : t('fieldWork.show.notCheckedIn')}
                                {' · '}
                                {p.checked_out_at ? <>{t('fieldWork.show.checkedOut')} <LocalizedDateDisplay value={p.checked_out_at} withTime /></> : t('fieldWork.show.notCheckedOut')}
                            </p>
                            {p.events.length > 0 && (
                                <ul className="mt-1 space-y-1">
                                    {p.events.map((e) => (
                                        <li key={e.id} className="flex flex-wrap items-center gap-2 text-xs text-(--app-foreground)">
                                            <span className="font-medium">{t(`fieldWork.eventTypes.${e.event_type}`)}</span>
                                            <LocationBadge status={e.validation_status} />
                                            {e.review_state === 'pending_supervisor_review' && <StatusBadge status="returned" label={t('fieldWork.gps.reviewRequired')} />}
                                            <LocalizedDateDisplay value={e.captured_at} withTime />
                                            {e.latitude !== undefined && (
                                                <span className="tabular-nums text-(--app-muted-foreground)">
                                                    {t('fieldWork.gps.coordinates')}: {e.latitude}, {e.longitude}
                                                    {e.accuracy_m != null && ` · ${t('fieldWork.gps.accuracy')} ±${Math.round(e.accuracy_m)} m`}
                                                    {e.distance_m != null && ` · ${t('fieldWork.gps.distance')} ${Math.round(e.distance_m)} m`}
                                                </span>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </li>
                    ))}
                </ul>
            </Section>

            {fieldWork.completion && (
                <Section title={t('fieldWork.show.completion')}>
                    <Meta rows={[
                        [t('fieldWork.show.actualStart'), <LocalizedDateDisplay key="as" value={fieldWork.completion.actual_start_at} withTime />],
                        [t('fieldWork.show.actualReturn'), <LocalizedDateDisplay key="ar" value={fieldWork.completion.actual_return_at} withTime />],
                        [t('fieldWork.fields.completionNote'), fieldWork.completion.note],
                        ...(fieldWork.completion.outcome ? [[t('fieldWork.fields.outcome'), fieldWork.completion.outcome] as [string, ReactNode]] : []),
                        ...(fieldWork.completion.follow_up_required ? [[t('fieldWork.show.followUp'), fieldWork.completion.follow_up_note ?? '—'] as [string, ReactNode]] : []),
                    ]} />
                </Section>
            )}

            <Section title={t('fieldWork.show.history')}>
                <ol className="space-y-2 border-s border-(--app-border) ps-4">
                    {fieldWork.history.map((entry, index) => (
                        <li key={`${entry.action}-${index}`} className="text-sm">
                            <p className="text-(--app-foreground)">
                                <span className="font-medium">{t(`fieldWork.historyActions.${entry.action}`)}</span>
                                {entry.actor && <span className="text-(--app-muted-foreground)"> · {entry.actor}</span>}
                                <span className="text-xs text-(--app-muted-foreground)"> · <LocalizedDateDisplay value={entry.at} withTime /></span>
                            </p>
                            {entry.comment && <p className="whitespace-pre-line text-(--app-foreground)">{entry.comment}</p>}
                        </li>
                    ))}
                </ol>
            </Section>
        </>
    );
}
