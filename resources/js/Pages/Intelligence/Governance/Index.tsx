import { Link } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { EmptyNote, Facts, Section, StatTiles } from '@/Components/intelligence/Section';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { ListPagination, TBody, THead, Table, Td, Th, Tr, badgeClassName, buttonClassName, type Tone, TableTools } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { Paginated } from '@/types/intelligenceSystem';

type Run = {
    id: string; feature: string; prompt_key: string; prompt_version: string; provider: string; model: string | null; status: string; user: string | null;
    subject_type: string | null; subject_id: string | null; input_chars: number; output_tokens: number | null; duration_ms: number; error: string | null; created_at: string;
};

type Props = {
    labels: SrLabels;
    gateway: { enabled: boolean; provider: string; model: string | null; configured: boolean; breaker_open: boolean; calls_today: number; daily_cap: number; outbound_classes: string[]; available: boolean };
    features: Record<string, boolean | number | string | null>;
    prompts: Array<{ key: string; version: string; feature: string; data_classes: string[] }>;
    data_classes: string[];
    runs: Paginated<Run>;
    run_counts: Record<string, number>;
    reviews: Record<'rule' | 'ai', Record<string, number>>;
    forecast_quality: Record<string, { evaluated: number; mae: number | null; mape: number | null; last_generated_at: string | null }>;
    assistant: { requests: number; ai_used: number; fallback_rate: number | null; denied: number; errors: number; avg_ai_ms: number | null; avg_ms: number | null; modes: Record<string, number>; helpful: number; not_helpful: number; tickets: number };
    inventory: Record<string, number | string | null>;
    can: { manage: boolean; manage_settings: boolean };
};

const RUN_TONE: Record<string, Tone> = { ok: 'success', failed: 'danger', invalid: 'warning', refused: 'warning', unavailable: 'neutral' };

/**
 * AI & data governance: a read-only account of what the module is, reads and
 * sends, and how its advice has been judged. The page goes from the state
 * now (tiles), to how it is set up, to how it has performed, to the run log.
 */
export default function GovernanceIndex({ gateway, features, prompts, data_classes, runs, run_counts, reviews, forecast_quality, inventory, assistant, can }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();
    const g = (key: string) => t(`intelligence.governance.${key}`);
    const yesNo = (v: unknown) => <span className={badgeClassName(v ? 'success' : 'neutral')}>{v ? t('common.yes') : t('common.no')}</span>;
    const number = (v: number | string | null | undefined) => (v === null || v === undefined ? '—' : String(v));
    const classes = (list: string[]) => (list.length ? list.map((c) => sr(`intelligence.data_classes.${c}`)).join(', ') : '—');

    return (
        <IntelligenceLayout
            current="governance"
            title={t('intelligence.areas.governance.title')}
            description={t('intelligence.areas.governance.description')}
            actions={can.manage_settings ? <Link href={route('system-settings.index', { tab: 'intelligence' })} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{g('openSettings')}</Link> : undefined}
        >
            <StatTiles
                label={g('summary')}
                items={[
                    { key: 'gateway', label: g('gateway'), value: gateway.available ? g('available') : g('notAvailable'), tone: gateway.available ? 'success' : 'neutral', hint: gateway.model ? `${gateway.provider} · ${gateway.model}` : gateway.provider },
                    { key: 'calls', label: g('callsToday'), value: `${gateway.calls_today} / ${gateway.daily_cap}`, tone: gateway.daily_cap > 0 && gateway.calls_today >= gateway.daily_cap ? 'danger' : 'primary', hint: gateway.breaker_open ? g('breakerOpen') : g('breakerClosed') },
                    { key: 'runs', label: g('runsLast30'), value: run_counts.total, tone: 'primary', hint: `${g('ok')} ${run_counts.ok} · ${g('failed')} ${run_counts.failed + run_counts.invalid} · ${g('refused')} ${run_counts.refused + run_counts.unavailable}` },
                    { key: 'pending', label: g('i.recommendations_pending'), value: number(inventory.recommendations_pending), tone: Number(inventory.recommendations_pending) > 0 ? 'warning' : 'success' },
                ]}
            />

            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Section title={g('gateway')} description={g('secretsNote')} aside={<span className={badgeClassName(gateway.available ? 'success' : 'neutral')}>{gateway.available ? g('available') : g('notAvailable')}</span>}>
                    <Facts rows={[
                        [g('enabled'), yesNo(gateway.enabled)], [g('configured'), yesNo(gateway.configured)], [g('breaker'), gateway.breaker_open ? g('breakerOpen') : g('breakerClosed')],
                        [g('provider'), gateway.provider], [g('model'), gateway.model ?? '—'], [g('callsToday'), `${gateway.calls_today} / ${gateway.daily_cap}`],
                        [g('maxInput'), number(features.ai_max_input_chars as number)], [g('timeout'), `${features.ai_timeout_seconds} s`], [g('outboundClasses'), classes(gateway.outbound_classes)],
                    ]} />
                </Section>

                <Section title={g('features')}>
                    <Facts rows={[
                        [g('f.ai_enabled'), yesNo(features.ai_enabled)], [g('f.knowledge_enabled'), yesNo(features.knowledge_enabled)], [g('f.forecasting_enabled'), yesNo(features.forecasting_enabled)],
                        [g('f.runbook_execution_enabled'), yesNo(features.runbook_execution_enabled)], [g('f.telemetry_enabled'), yesNo(features.telemetry_enabled)],
                        [g('f.notify_min_severity'), features.notify_min_severity === 'none' ? '—' : sr(`intelligence.severity.${features.notify_min_severity}`)],
                        [g('f.retention_days'), `${features.retention_days}`], [g('f.baseline_window_days'), `${features.baseline_window_days}`], [g('f.anomaly_sigma'), `${features.anomaly_sigma}σ`],
                    ]} />
                </Section>

                <Section title={g('inventory')}>
                    <Facts rows={[
                        [g('i.signals'), number(inventory.signals)], [g('i.latest_signal_at'), inventory.latest_signal_at ? <LocalizedDateDisplay value={String(inventory.latest_signal_at)} withTime /> : '—'],
                        [g('i.incidents_active'), number(inventory.incidents_active)], [g('i.alerts_active'), number(inventory.alerts_active)], [g('i.recommendations_pending'), number(inventory.recommendations_pending)],
                        [g('i.ai_runs'), number(inventory.ai_runs)], [g('i.knowledge_documents'), number(inventory.knowledge_documents)], [g('i.knowledge_questions'), number(inventory.knowledge_questions)],
                    ]} />
                </Section>

                <Section title={g('assistant')} description={g('a.note')}>
                    <Facts rows={[
                        [g('a.requests'), `${assistant.requests}`], [g('a.ai_used'), `${assistant.ai_used}`], [g('a.fallback_rate'), assistant.fallback_rate === null ? '—' : `${assistant.fallback_rate}%`],
                        [g('a.denied'), `${assistant.denied}`], [g('a.errors'), `${assistant.errors}`], [g('a.tickets'), `${assistant.tickets}`],
                        [g('a.avg_ms'), assistant.avg_ms === null ? '—' : `${assistant.avg_ms} ms`], [g('a.avg_ai_ms'), assistant.avg_ai_ms === null ? '—' : `${assistant.avg_ai_ms} ms`], [g('a.feedback'), `${assistant.helpful} / ${assistant.not_helpful}`],
                        [g('a.modes'), Object.entries(assistant.modes).length === 0 ? '—' : Object.entries(assistant.modes).map(([mode, n]) => `${mode ?? '—'} ${n}`).join(' · ')],
                    ]} />
                </Section>

                <Section title={g('prompts')} description={`${g('classesNote')}: ${data_classes.map((c) => sr(`intelligence.data_classes.${c}`)).join(' · ')}`} flush>
                    <TableTools id="intelligence-governance-index" toolbar={false}><Table>
                        <THead><Tr><Th>{g('promptKey')}</Th><Th>{g('version')}</Th><Th>{g('feature')}</Th><Th>{g('dataClasses')}</Th></Tr></THead>
                        <TBody>{prompts.map((p) => <Tr key={p.key}><Td><span className="font-mono text-xs">{p.key}</span></Td><Td muted>{p.version}</Td><Td muted>{p.feature}</Td><Td muted>{classes(p.data_classes)}</Td></Tr>)}</TBody>
                    </Table></TableTools>
                </Section>

                <div className="space-y-5">
                    <Section title={g('reviews')} flush>
                        <TableTools id="intelligence-governance-index-2" toolbar={false}><Table>
                            <THead><Tr><Th>{g('generatedBy')}</Th>{Object.keys(reviews.rule).map((k) => <Th key={k} align="right">{sr(`intelligence.review.${k}`)}</Th>)}</Tr></THead>
                            <TBody>
                                {(['rule', 'ai'] as const).map((who) => <Tr key={who}><Td>{sr(`intelligence.sources_short.${who}`)}</Td>{Object.values(reviews[who]).map((v, i) => <Td key={i} numeric>{v}</Td>)}</Tr>)}
                            </TBody>
                        </Table></TableTools>
                    </Section>

                    <Section title={g('forecastQuality')} flush>
                        {Object.keys(forecast_quality).length === 0 ? <EmptyNote className="py-6">{g('noForecasts')}</EmptyNote> : (
                            <TableTools id="intelligence-governance-index-3" toolbar={false}><Table>
                                <THead><Tr><Th>{g('metric')}</Th><Th align="right">{g('evaluated')}</Th><Th align="right">MAE</Th><Th align="right">MAPE</Th><Th>{g('lastSnapshot')}</Th></Tr></THead>
                                <TBody>
                                    {Object.entries(forecast_quality).map(([metric, q]) => (
                                        <Tr key={metric}><Td>{sr(`intelligence.forecast_metrics.${metric}`)}</Td><Td numeric>{q.evaluated}</Td><Td numeric>{q.mae ?? '—'}</Td><Td numeric>{q.mape === null ? '—' : `${q.mape}%`}</Td><Td muted>{q.last_generated_at ? <LocalizedDateDisplay value={q.last_generated_at} withTime /> : '—'}</Td></Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        )}
                    </Section>
                </div>
            </div>

            <Section title={g('runs')} description={`${g('last30')}: ${run_counts.total} · ${g('ok')} ${run_counts.ok} · ${g('failed')} ${run_counts.failed + run_counts.invalid} · ${g('refused')} ${run_counts.refused + run_counts.unavailable}`} flush>
                {runs.data.length === 0 ? <EmptyNote>{g('noRuns')}</EmptyNote> : (
                    <TableTools id="intelligence-governance-index-4"><Table>
                        <THead><Tr><Th>{g('when')}</Th><Th>{g('feature')}</Th><Th>{g('promptKey')}</Th><Th>{g('provider')}</Th><Th>{g('model')}</Th><Th>{g('status')}</Th><Th>{g('error')}</Th><Th>{g('user')}</Th><Th align="right">{g('inputChars')}</Th><Th align="right">{g('outputTokens')}</Th><Th align="right">{g('duration')}</Th></Tr></THead>
                        <TBody>
                            {runs.data.map((r) => (
                                <Tr key={r.id}>
                                    <Td muted><LocalizedDateDisplay value={r.created_at} withTime /></Td>
                                    <Td>{r.feature}</Td>
                                    <Td><span className="font-mono text-xs">{r.prompt_key}@{r.prompt_version}</span></Td>
                                    <Td muted>{r.provider}</Td>
                                    <Td muted>{r.model ?? '—'}</Td>
                                    <Td><span className={badgeClassName(RUN_TONE[r.status] ?? 'neutral')}>{r.status}</span></Td>
                                    <Td muted clamp={2}>{r.error ?? '—'}</Td>
                                    <Td muted>{r.user ?? t('intelligence.incidents.system')}</Td>
                                    <Td numeric>{r.input_chars}</Td>
                                    <Td numeric>{r.output_tokens ?? '—'}</Td>
                                    <Td numeric>{r.duration_ms}</Td>
                                </Tr>
                            ))}
                        </TBody>
                    </Table></TableTools>
                )}
                <div className="border-t border-(--app-border) px-(--card-padding) py-3"><ListPagination meta={runs} bare /></div>
            </Section>
        </IntelligenceLayout>
    );
}
