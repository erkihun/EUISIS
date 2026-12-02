<?php

declare(strict_types=1);

namespace App\Services\SituationRoom\Analytics;

use App\Services\SituationRoom\SituationContext;
use App\Services\SituationRoom\SituationLabel;
use App\Services\SituationRoom\SituationPanel;
use Illuminate\Database\Query\Builder;
use Modules\Feedback\Contracts\Data\ServiceFeedbackType;

/**
 * Public complaints. On top of what every kind of public voice shows, a
 * complaint is heard in up to three stages: the complaints committee, the
 * appeal committee and the head of the institution. The stage figures say
 * where the complaints stand as of now.
 */
final class ComplaintsAnalytics extends PublicVoiceAnalytics
{
    /** Stage numbers as the Feedback module stores them, with their label keys. */
    private const STAGES = [1 => 'committee', 2 => 'appeal_committee', 3 => 'head'];

    protected function type(): ServiceFeedbackType
    {
        return ServiceFeedbackType::Complaint;
    }

    protected function prefix(): string
    {
        return 'complaints';
    }

    public function panels(SituationContext $context): array
    {
        $panels = parent::panels($context);

        return array_slice($panels, 0, 1, true) + [
            'complaints_stage_kpis' => fn (): SituationPanel => $this->stageKpis($context),
        ] + array_slice($panels, 1, null, true) + [
            'complaints_stages' => fn (): SituationPanel => $this->stages($context),
        ];
    }

    /** Each complaint's latest stage record. */
    private function currentStages(SituationContext $context): Builder
    {
        return $this->base($context)
            ->join('public_complaint_stages as st', 'st.submission_id', '=', 'f.id')
            ->whereNotExists(fn (Builder $q) => $q->from('public_complaint_stages as hi')
                ->whereColumn('hi.submission_id', 'st.submission_id')
                ->whereColumn('hi.stage', '>', 'st.stage'));
    }

    /** Open complaints nobody has opened a stage record for yet: they wait at the committee. */
    private function notYetHeard(SituationContext $context): int
    {
        return $this->base($context)->whereIn('f.status', self::OPEN)
            ->whereNotExists(fn (Builder $q) => $q->from('public_complaint_stages as st')->whereColumn('st.submission_id', 'f.id'))
            ->count();
    }

    private function stageKpis(SituationContext $context): SituationPanel
    {
        $now = now()->toDateTimeString();
        $appeals = $this->base($context)->join('public_complaint_stages as st', 'st.submission_id', '=', 'f.id')->where('st.stage', '>', 1);

        return SituationPanel::kpis('complaints_stage_kpis', $this->title('complaints_stage_kpis'), self::SOURCE, [
            $this->kpi('complaints_awaiting_first_decision', $this->notYetHeard($context) + $this->currentStages($context)->where('st.stage', 1)->whereNull('st.decided_at')->count()),
            $this->kpi('complaints_on_appeal', $this->currentStages($context)->where('st.stage', '>', 1)->whereNull('st.decided_at')->count()),
            $this->kpi('complaint_appeals_lodged', $this->inPeriod($appeals, 'st.opened_at', $context->period())->count()),
            $this->kpi('complaints_awaiting_citizen', $this->currentStages($context)->whereNotNull('st.decided_at')->whereNull('st.citizen_outcome')
                ->where(fn (Builder $q) => $q->whereNull('st.appeal_deadline_at')->orWhere('st.appeal_deadline_at', '>=', $now))->count()),
        ]);
    }

    private function stages(SituationContext $context): SituationPanel
    {
        $waiting = $this->countBy($this->currentStages($context)->whereNull('st.decided_at'), 'st.stage');
        $decided = $this->countBy($this->currentStages($context)->whereNotNull('st.decided_at'), 'st.stage');
        $waiting['1'] = ($waiting['1'] ?? 0) + $this->notYetHeard($context);
        $numbers = array_keys(self::STAGES);

        return $this->chart('complaints_stages', 'stacked', self::SOURCE, $this->valueLabels('complaint_stage', array_values(self::STAGES)), [
            ['key' => 'waiting', 'label' => SituationLabel::key('situationRoom.series.complaint_stage_waiting'), 'values' => array_map(fn (int $n): int => $waiting[(string) $n] ?? 0, $numbers)],
            ['key' => 'decided', 'label' => SituationLabel::key('situationRoom.series.complaint_stage_decided'), 'values' => array_map(fn (int $n): int => $decided[(string) $n] ?? 0, $numbers)],
        ]);
    }
}
