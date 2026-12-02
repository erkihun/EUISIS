import { useState, type FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { ConfidenceBadge, SeverityBadge } from '@/Components/intelligence/Badges';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import RecommendationCard from '@/Components/intelligence/RecommendationCard';
import { Callout, EmptyNote, EvidenceValue, Facts, Section, SubHeading } from '@/Components/intelligence/Section';
import { IncidentStatusBadge } from '@/Components/intelligence/StatusBadges';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Alert, Button, FormField, Select, TBody, THead, Table, Td, Textarea, Th, Tr, badgeClassName, TableTools } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { FingerprintRow, IncidentDetail, IncidentEvent, RecommendationRow } from '@/types/intelligenceSystem';

type Props = {
    labels: SrLabels;
    incident: IncidentDetail;
    events: IncidentEvent[];
    recommendations: RecommendationRow[];
    fingerprints: FingerprintRow[];
    runbook: string | null;
    options: { statuses: string[]; verifications: string[] };
    assessment: Assessment | null;
    assessment_meta: { model: string | null; prompt_version: string | null; generated_at: string | null } | null;
    ai: { available: boolean };
    can: { manage: boolean; review: boolean; diagnostics: boolean; runbooks: boolean };
};

type Assessment = {
    observed_symptom: string;
    likely_causes: Array<{ cause: string; confidence: 'high' | 'medium' | 'low'; why: string }>;
    alternative_explanations: string[];
    recommended_next_checks: string[];
    suggested_areas_to_inspect: string[];
    overall_confidence: 'high' | 'medium' | 'low';
    caveats: string;
};

const CATEGORY_ORDER = ['immediate', 'short_term', 'permanent', 'verification', 'management'];
const TIMES = [['detected_at', 'detected'], ['first_seen_at', 'firstSeen'], ['last_seen_at', 'lastSeen'], ['mitigated_at', 'mitigated'], ['resolved_at', 'resolved'], ['closed_at', 'closed']] as const;

/**
 * One incident (brief §98–99). The left column is the case file, read top to
 * bottom: what it is, the measured evidence, the related errors, the AI
 * assessment when asked for, and the recommendations. The right column is
 * what a person does and has done: update, runbook, timeline.
 */
export default function IncidentShow({ incident, events, recommendations, fingerprints, runbook, options, assessment, assessment_meta, ai, can }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();
    const params = incident.params as Record<string, string | number>;
    const [explaining, setExplaining] = useState(false);
    const explain = () => router.post(route('intelligence.incidents.explain', incident.id), {}, { preserveScroll: true, onStart: () => setExplaining(true), onFinish: () => setExplaining(false) });

    const form = useForm({ status: incident.status, note: '', resolution_summary: incident.resolution_summary ?? '', verification_status: incident.verification_status ?? '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.patch(route('intelligence.incidents.update', incident.id), { preserveScroll: true, onSuccess: () => form.setData('note', '') });
    };
    const takeOwnership = () => router.patch(route('intelligence.incidents.update', incident.id), { owner: 'me' }, { preserveScroll: true });
    const categories = CATEGORY_ORDER.filter((c) => recommendations.some((r) => r.category === c));

    return (
        <IntelligenceLayout
            current="incidents"
            title={`${incident.reference} · ${sr(incident.title, params)}`}
            headTitle={incident.reference}
            description={incident.impact ? sr(incident.impact, params) : undefined}
            backHref={route('intelligence.incidents.index')}
            actions={<><SeverityBadge severity={incident.severity} /><IncidentStatusBadge status={incident.status} /></>}
        >
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div className="space-y-5">
                    <Section title={t('intelligence.incidents.summary')}>
                        <div className="space-y-5">
                            <Facts rows={[
                                [t('intelligence.incidents.component'), sr(`intelligence.components.${incident.component}`)],
                                [t('intelligence.incidents.endpoint'), incident.endpoint ?? '—'],
                                [t('intelligence.incidents.rule'), incident.rule],
                                [t('intelligence.incidents.occurrences'), String(incident.occurrences)],
                                [t('intelligence.incidents.owner'), incident.owner ?? '—'],
                                [t('intelligence.incidents.verification'), incident.verification_status ? sr(`intelligence.verification.${incident.verification_status}`) : '—'],
                            ]} />
                            <div>
                                <SubHeading className="mb-3">{t('intelligence.incidents.keyTimes')}</SubHeading>
                                <Facts rows={TIMES.map(([field, key]) => [t(`intelligence.incidents.${key}`), incident[field] ? <LocalizedDateDisplay value={incident[field]} withTime /> : '—'])} />
                            </div>
                            {incident.deployment && (
                                <Alert tone="warning" title={t('intelligence.incidents.deploymentTitle')}>
                                    {t('intelligence.incidents.deploymentBody')
                                        .replace('{minutes}', String(incident.deployment.minutes_before))
                                        .replace('{release}', incident.deployment.release)}
                                    {incident.deployment.commit_hash && <span className="ms-1 font-mono text-xs">{incident.deployment.commit_hash.slice(0, 10)}</span>}
                                </Alert>
                            )}
                            {incident.probable_cause && (
                                <Callout label={t('intelligence.incidents.probableCause')} aside={incident.cause_confidence ? <ConfidenceBadge confidence={incident.cause_confidence} /> : undefined}>
                                    <p className="whitespace-pre-line">{incident.probable_cause}</p>
                                </Callout>
                            )}
                            {incident.resolution_summary && (
                                <Callout label={t('intelligence.incidents.resolution')}><p className="whitespace-pre-line">{incident.resolution_summary}</p></Callout>
                            )}
                        </div>
                    </Section>

                    <Section title={t('intelligence.incidents.evidence')} description={incident.source_signals.join(' · ')} flush>
                        {incident.evidence.rows.length === 0 ? <EmptyNote>—</EmptyNote> : (
                            <dl className="divide-y divide-(--app-border) text-sm">
                                {incident.evidence.rows.map((row, index) => (
                                    <div key={index} className="flex items-baseline justify-between gap-3 px-(--card-padding) py-2">
                                        <dt className="text-(--app-muted-foreground)">{sr(`intelligence.evidence.${row.label}`)}</dt>
                                        <dd className="font-medium tabular-nums text-(--app-foreground)"><EvidenceValue value={row.value as string | number | null | undefined} /></dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </Section>

                    {fingerprints.length > 0 && (
                        <Section title={t('intelligence.incidents.relatedErrors')} flush>
                            <TableTools id="intelligence-incidents-show"><Table>
                                <THead>
                                    <Tr>
                                        <Th>{t('intelligence.incidents.exception')}</Th>
                                        <Th>{t('intelligence.incidents.message')}</Th>
                                        <Th>{t('intelligence.incidents.suggestedArea')}</Th>
                                        <Th>{t('intelligence.incidents.route')}</Th>
                                        <Th align="right">{t('intelligence.incidents.occurrences')}</Th>
                                        <Th>{t('intelligence.incidents.lastSeen')}</Th>
                                        <Th>{t('intelligence.incidents.errorId')}</Th>
                                    </Tr>
                                </THead>
                                <TBody>
                                    {fingerprints.map((f, i) => (
                                        <Tr key={i}>
                                            <Td><span className="font-mono text-xs">{f.exception_class}</span></Td>
                                            <Td muted clamp={2}>{f.message}</Td>
                                            <Td>{f.sample_context?.file ? <span className="font-mono text-xs">{f.sample_context.file}:{f.sample_context.line}</span> : '—'}</Td>
                                            <Td muted>{f.route_name ?? f.route_group ?? '—'}</Td>
                                            <Td numeric>{f.occurrences}</Td>
                                            <Td muted><LocalizedDateDisplay value={f.last_seen_at} withTime /></Td>
                                            <Td>{f.last_error_id ? <span className="font-mono text-xs">{f.last_error_id}</span> : '—'}</Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        </Section>
                    )}

                    {can.diagnostics && (assessment || ai.available) && (
                        <Section
                            title={t('intelligence.incidents.assessment.title')}
                            aside={
                                <>
                                    {assessment && <ConfidenceBadge confidence={assessment.overall_confidence} />}
                                    {ai.available && <Button size="sm" variant="outline" loading={explaining} onClick={explain}>{assessment ? t('intelligence.incidents.explainAgain') : t('intelligence.incidents.explain')}</Button>}
                                </>
                            }
                        >
                            {assessment ? (
                                <div className="space-y-5 text-sm">
                                    {assessment_meta && (
                                        <p className="text-xs text-(--app-muted-foreground)">
                                            {t('intelligence.incidents.assessment.meta').replace('{model}', assessment_meta.model ?? '—').replace('{version}', assessment_meta.prompt_version ?? '—')}
                                            {assessment_meta.generated_at && <> · <LocalizedDateDisplay value={assessment_meta.generated_at} withTime /></>}
                                        </p>
                                    )}
                                    <div>
                                        <SubHeading className="mb-1.5">{t('intelligence.incidents.assessment.symptom')}</SubHeading>
                                        <p className="text-(--app-foreground)">{assessment.observed_symptom}</p>
                                    </div>
                                    <div>
                                        <SubHeading className="mb-1.5">{t('intelligence.incidents.assessment.causes')}</SubHeading>
                                        <ol className="space-y-2">
                                            {assessment.likely_causes.map((c, i) => (
                                                <li key={i} className="flex gap-3 rounded-control border border-(--app-border) p-3">
                                                    <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">{i + 1}</span>
                                                    <div className="min-w-0">
                                                        <div className="flex flex-wrap items-center gap-2"><span className="font-medium text-(--app-foreground)">{c.cause}</span><ConfidenceBadge confidence={c.confidence} /></div>
                                                        <p className="mt-1 text-(--app-muted-foreground)">{c.why}</p>
                                                    </div>
                                                </li>
                                            ))}
                                        </ol>
                                    </div>
                                    {([['alternative_explanations', 'alternatives'], ['recommended_next_checks', 'checks'], ['suggested_areas_to_inspect', 'areas']] as const).filter(([field]) => assessment[field].length > 0).map(([field, key]) => (
                                        <div key={field}>
                                            <SubHeading className="mb-1.5">{t(`intelligence.incidents.assessment.${key}`)}</SubHeading>
                                            <ul className="list-disc space-y-1 ps-5 text-(--app-foreground)">{assessment[field].map((item, i) => <li key={i} className={field === 'suggested_areas_to_inspect' ? 'font-mono text-xs' : undefined}>{item}</li>)}</ul>
                                        </div>
                                    ))}
                                    {assessment.caveats && (
                                        <div>
                                            <SubHeading className="mb-1.5">{t('intelligence.incidents.assessment.caveats')}</SubHeading>
                                            <p className="text-(--app-muted-foreground)">{assessment.caveats}</p>
                                        </div>
                                    )}
                                    <Alert tone="info">{t('intelligence.incidents.assessment.disclaimer')}</Alert>
                                </div>
                            ) : (
                                <p className="text-sm text-(--app-muted-foreground)">{t('intelligence.incidents.explainHint')}</p>
                            )}
                        </Section>
                    )}

                    <section aria-labelledby="incident-recommendations-title" className="space-y-3">
                        <h2 id="incident-recommendations-title" className="flex items-center gap-2 text-section-title text-(--app-foreground)">
                            {t('intelligence.areas.recommendations.title')}
                            {recommendations.length > 0 && <span className={badgeClassName('neutral')}>{recommendations.length}</span>}
                        </h2>
                        {categories.length === 0 ? (
                            <p className="text-sm text-(--app-muted-foreground)">{t('intelligence.recommendations.noneForIncident')}</p>
                        ) : categories.map((category) => (
                            <div key={category} className="space-y-2">
                                <SubHeading>{sr(`intelligence.category.${category}`)}</SubHeading>
                                <ul className="space-y-2">
                                    {recommendations.filter((r) => r.category === category).map((r) => (
                                        <li key={r.id}><RecommendationCard recommendation={r} canReview={can.review} showIncident={false} /></li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </section>
                </div>

                <div className="space-y-5">
                    {can.manage && (
                        <Section title={t('intelligence.incidents.manage')}>
                            <form onSubmit={submit} className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                                    <FormField id="incident-status" label={t('intelligence.incidents.status')} error={form.errors.status}>
                                        {({ id }) => (
                                            <Select id={id} value={form.data.status} onChange={(e) => form.setData('status', e.target.value as typeof incident.status)}>
                                                {options.statuses.map((s) => <option key={s} value={s}>{sr(`intelligence.status.${s}`)}</option>)}
                                            </Select>
                                        )}
                                    </FormField>
                                    <FormField id="incident-verification" label={t('intelligence.incidents.verification')} error={form.errors.verification_status}>
                                        {({ id }) => (
                                            <Select id={id} value={form.data.verification_status} onChange={(e) => form.setData('verification_status', e.target.value)}>
                                                <option value="">—</option>
                                                {options.verifications.map((v) => <option key={v} value={v}>{sr(`intelligence.verification.${v}`)}</option>)}
                                            </Select>
                                        )}
                                    </FormField>
                                </div>
                                <FormField id="incident-resolution" label={t('intelligence.incidents.resolution')} error={form.errors.resolution_summary}>
                                    {({ id }) => <Textarea id={id} value={form.data.resolution_summary} onChange={(e) => form.setData('resolution_summary', e.target.value)} />}
                                </FormField>
                                <FormField id="incident-note" label={t('intelligence.incidents.note')} error={form.errors.note}>
                                    {({ id }) => <Textarea id={id} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />}
                                </FormField>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" loading={form.processing}>{t('common.save')}</Button>
                                    <Button variant="outline" onClick={takeOwnership}>{t('intelligence.incidents.takeOwnership')}</Button>
                                </div>
                            </form>
                        </Section>
                    )}

                    {runbook && can.runbooks && (
                        <Section title={t('intelligence.areas.runbooks.title')}>
                            <Link href={route('intelligence.runbooks.show', runbook)} className="font-medium text-primary hover:underline">{sr(`intelligence.runbooks.${runbook}.title`)}</Link>
                            <p className="mt-1 text-sm text-(--app-muted-foreground)">{sr(`intelligence.runbooks.${runbook}.summary`)}</p>
                        </Section>
                    )}

                    <Section title={t('intelligence.incidents.timeline')}>
                        <ol className="relative space-y-4 text-sm before:absolute before:inset-y-1.5 before:start-[3px] before:w-px before:bg-(--app-border)">
                            {events.map((event) => (
                                <li key={event.id} className="relative flex gap-3">
                                    <span className="relative mt-1.5 h-2 w-2 shrink-0 rounded-full bg-primary ring-4 ring-(--app-surface)" aria-hidden="true" />
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-(--app-foreground)">{sr(`intelligence.events.${event.event}`)}</span>
                                            {event.to && <span className={badgeClassName('neutral')}>{event.event === 'escalated' || event.payload?.severity ? sr(`intelligence.severity.${event.to}`) : sr(`intelligence.status.${event.to}`)}</span>}
                                        </div>
                                        <div className="text-xs text-(--app-muted-foreground)"><LocalizedDateDisplay value={event.occurred_at} withTime /> · {event.actor ?? t('intelligence.incidents.system')}</div>
                                        {event.note && <p className="mt-1 whitespace-pre-line text-(--app-foreground)">{event.note}</p>}
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </Section>
                </div>
            </div>
        </IntelligenceLayout>
    );
}
