import { Link } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { SeverityBadge } from '@/Components/intelligence/Badges';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { EmptyNote, Section, SubHeading } from '@/Components/intelligence/Section';
import { IncidentStatusBadge } from '@/Components/intelligence/StatusBadges';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Alert, TBody, THead, Table, Td, Th, Tr, badgeClassName, TableTools } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { IncidentStatus, Runbook } from '@/types/intelligenceSystem';
import type { InsightSeverity } from '@/types/intelligence';

type Props = {
    labels: SrLabels;
    runbook: Runbook;
    incidents: Array<{ id: string; reference: string; severity: InsightSeverity; status: IncidentStatus; component: string; last_seen_at: string; href: string }>;
    execution_enabled: boolean;
};

/** One runbook: the steps a person follows, what it covers, and the active incidents it applies to. */
export default function RunbookShow({ runbook, incidents, execution_enabled }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();

    return (
        <IntelligenceLayout current="runbooks" title={sr(runbook.title)} description={sr(runbook.summary)} backHref={route('intelligence.runbooks.index')}>
            {!execution_enabled && <Alert tone="info">{t('intelligence.runbooks.readOnly')}</Alert>}

            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Section title={t('intelligence.runbooks.steps')} aside={<span className={badgeClassName('neutral')}>{runbook.steps.length}</span>} flush>
                    <ol className="divide-y divide-(--app-border)">
                        {runbook.steps.map((step, index) => (
                            <li key={step} className="flex gap-4 px-(--card-padding) py-3 text-sm">
                                <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary/10 font-semibold tabular-nums text-primary">{index + 1}</span>
                                <p className="pt-0.5 text-(--app-foreground)">{sr(step)}</p>
                            </li>
                        ))}
                    </ol>
                </Section>

                <div className="space-y-5">
                    <Section title={t('intelligence.runbooks.covers')}>
                        <div className="space-y-4">
                            <div>
                                <SubHeading className="mb-2">{t('intelligence.runbooks.components')}</SubHeading>
                                <div className="flex flex-wrap gap-1.5">
                                    {runbook.components.map((c) => <span key={c} className={badgeClassName('info')}>{sr(`intelligence.components.${c}`)}</span>)}
                                </div>
                            </div>
                            <div>
                                <SubHeading className="mb-2">{t('intelligence.runbooks.rules')}</SubHeading>
                                <div className="flex flex-wrap gap-1.5">
                                    {runbook.rules.map((rule) => <span key={rule} className={badgeClassName('neutral', 'font-mono')}>{rule}</span>)}
                                </div>
                            </div>
                        </div>
                    </Section>

                    <Section title={t('intelligence.runbooks.activeIncidentsTitle')} flush>
                        {incidents.length === 0 ? (
                            <EmptyNote className="py-6">{t('intelligence.runbooks.noActive')}</EmptyNote>
                        ) : (
                            <TableTools id="intelligence-runbooks-show" toolbar={false}><Table>
                                <THead><Tr><Th>{t('intelligence.incidents.reference')}</Th><Th>{t('intelligence.incidents.severity')}</Th><Th>{t('intelligence.incidents.status')}</Th><Th>{t('intelligence.incidents.lastSeen')}</Th></Tr></THead>
                                <TBody>
                                    {incidents.map((i) => (
                                        <Tr key={i.id}>
                                            <Td><Link href={i.href} className="whitespace-nowrap font-medium text-primary hover:underline">{i.reference}</Link></Td>
                                            <Td><SeverityBadge severity={i.severity} /></Td>
                                            <Td><IncidentStatusBadge status={i.status} /></Td>
                                            <Td muted><LocalizedDateDisplay value={i.last_seen_at} withTime /></Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        )}
                    </Section>
                </div>
            </div>
        </IntelligenceLayout>
    );
}
