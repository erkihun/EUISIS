import { useState, type FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Button, FormField, Select, Textarea } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { RecommendationRisk, RecommendationRow } from '@/types/intelligenceSystem';
import { ConfidenceBadge, SeverityBadge } from './Badges';
import { RecordCard, type TileTone } from './Section';
import { ReviewBadge, RiskBadge } from './StatusBadges';

const RISK_TONE: Record<RecommendationRisk, TileTone> = { safe_check: 'success', potential_fix: 'warning', high_risk: 'danger' };
const VERDICTS = ['useful', 'not_useful', 'accepted', 'rejected', 'incorrect_diagnosis'] as const;

/**
 * One recorded recommendation with its review. The text is never rewritten:
 * a verdict and a note are recorded beside it. The same card is used on the
 * recommendations list and inside an incident.
 */
export default function RecommendationCard({ recommendation: r, canReview, showIncident = true }: {
    recommendation: RecommendationRow;
    canReview: boolean;
    /** Off inside an incident, where the incident is the page itself. */
    showIncident?: boolean;
}) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();
    const [open, setOpen] = useState(false);
    const form = useForm({ review_status: 'useful', note: '' });
    const text = (field: 'title' | 'body') => (r.generated_by === 'rule' ? sr(r[field], r.params as Record<string, string | number>) : r[field]);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.patch(route('intelligence.recommendations.review', r.id), { preserveScroll: true, onSuccess: () => { setOpen(false); form.reset(); } });
    };

    return (
        <RecordCard
            tone={RISK_TONE[r.risk]}
            meta={
                <>
                    <span>{sr(`intelligence.category.${r.category}`)}</span>
                    <span aria-hidden="true">·</span>
                    <span>{r.generated_by === 'ai' ? t('intelligence.recommendations.byAi') : t('intelligence.recommendations.byRule')}</span>
                    {r.generated_at && <><span aria-hidden="true">·</span><LocalizedDateDisplay value={r.generated_at} withTime /></>}
                    {showIncident && r.incident && (
                        <>
                            <span aria-hidden="true">·</span>
                            <Link href={r.incident.href} className="font-medium text-primary hover:underline">{r.incident.reference}</Link>
                            <SeverityBadge severity={r.incident.severity} />
                        </>
                    )}
                </>
            }
            title={text('title')}
            badges={<><RiskBadge risk={r.risk} />{r.confidence && <ConfidenceBadge confidence={r.confidence} />}<ReviewBadge status={r.review_status} /></>}
            footer={(r.reviewer || canReview) ? (
                <>
                    <span className="min-w-0">
                        {r.reviewer && (
                            <>
                                {t('intelligence.recommendations.reviewedBy').replace('{name}', r.reviewer)}
                                {r.reviewed_at && <> · <LocalizedDateDisplay value={r.reviewed_at} withTime /></>}
                                {r.review_note && <> · {r.review_note}</>}
                            </>
                        )}
                    </span>
                    {canReview && !open && <Button variant="outline" size="sm" onClick={() => setOpen(true)}>{t('intelligence.recommendations.review')}</Button>}
                </>
            ) : undefined}
        >
            <p className="whitespace-pre-line text-sm text-(--app-foreground)">{text('body')}</p>

            {canReview && open && (
                <form onSubmit={submit} className="grid gap-3 rounded-control border border-(--app-border) p-3 sm:grid-cols-[14rem_minmax(0,1fr)]">
                    <FormField id={`review-verdict-${r.id}`} label={t('intelligence.recommendations.verdict')} error={form.errors.review_status}>
                        {({ id }) => (
                            <Select id={id} value={form.data.review_status} onChange={(e) => form.setData('review_status', e.target.value)}>
                                {VERDICTS.map((s) => <option key={s} value={s}>{sr(`intelligence.review.${s}`)}</option>)}
                            </Select>
                        )}
                    </FormField>
                    <FormField id={`review-note-${r.id}`} label={t('intelligence.incidents.note')} error={form.errors.note}>
                        {({ id }) => <Textarea id={id} className="min-h-10" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />}
                    </FormField>
                    <div className="flex flex-wrap justify-end gap-2 sm:col-span-2">
                        <Button variant="ghost" size="sm" onClick={() => setOpen(false)}>{t('common.cancel')}</Button>
                        <Button type="submit" size="sm" loading={form.processing}>{t('intelligence.recommendations.record')}</Button>
                    </div>
                </form>
            )}
        </RecordCard>
    );
}
