import { Link } from '@inertiajs/react';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { EmptyNote } from '@/Components/intelligence/Section';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Alert, Card, badgeClassName } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { Runbook } from '@/types/intelligenceSystem';

type Props = { labels: SrLabels; runbooks: Runbook[]; execution_enabled: boolean };

/** Read-only runbooks (brief §49). No step runs from here. */
export default function RunbooksIndex({ runbooks, execution_enabled }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();

    return (
        <IntelligenceLayout current="runbooks" title={t('intelligence.areas.runbooks.title')} description={t('intelligence.areas.runbooks.description')}>
            {!execution_enabled && <Alert tone="info">{t('intelligence.runbooks.readOnly')}</Alert>}
            {runbooks.length === 0 ? (
                <Card className="p-0"><EmptyNote>{t('intelligence.runbooks.none')}</EmptyNote></Card>
            ) : (
                <ul className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    {runbooks.map((book) => (
                        <li key={book.key}>
                            <Link href={book.href ?? '#'} className="group block h-full rounded-card focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                                <Card className="flex h-full flex-col gap-2 p-4 transition-colors group-hover:border-primary">
                                    <div className="flex items-start justify-between gap-2">
                                        <h2 className="min-w-0 font-semibold text-(--app-foreground)">{sr(book.title)}</h2>
                                        {(book.active_incidents ?? 0) > 0 && <span className={badgeClassName('danger', 'shrink-0')}>{t('intelligence.runbooks.activeCount').replace('{count}', String(book.active_incidents))}</span>}
                                    </div>
                                    <p className="text-sm text-(--app-muted-foreground)">{sr(book.summary)}</p>
                                    <div className="mt-auto flex flex-wrap items-center gap-1.5 border-t border-(--app-border) pt-3">
                                        {book.components.map((c) => <span key={c} className={badgeClassName('neutral')}>{sr(`intelligence.components.${c}`)}</span>)}
                                        <span className="ms-auto text-xs text-(--app-muted-foreground)">{t('intelligence.runbooks.stepCount').replace('{count}', String(book.steps.length))}</span>
                                    </div>
                                </Card>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </IntelligenceLayout>
    );
}
