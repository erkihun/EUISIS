<?php

declare(strict_types=1);

namespace App\Services\SituationRoom\Analytics;

use App\Services\SituationRoom\SituationContext;
use App\Services\SituationRoom\SituationLabel;
use App\Services\SituationRoom\SituationPanel;
use App\Services\SituationRoom\SituationSql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\WorkExperience\Contracts\Data\WorkExperienceStatus;

/**
 * Work experience certificates: what was asked for in the period, what is
 * still with the office, what was sent and how long it took. A request sits
 * with the institution that issues the certificate. Counts only; no employee
 * is named.
 */
final class WorkExperienceAnalytics extends SituationAnalytics
{
    public const SOURCE = 'situationRoom.sources.work_experience';

    public function panels(SituationContext $context): array
    {
        return [
            'work_experience_kpis' => fn (): SituationPanel => $this->kpis($context),
            'work_experience_status' => fn (): SituationPanel => $this->status($context),
            'work_experience_trend' => fn (): SituationPanel => $this->requestsTrend($context),
            'work_experience_by_organization' => fn (): SituationPanel => $this->byOrganization($context),
        ];
    }

    private function requests(SituationContext $context): Builder
    {
        $query = DB::table('work_experience_requests as wx');
        $context->scope->apply($query, 'wx.organization_id');

        return $query;
    }

    private function inThePeriod(SituationContext $context): Builder
    {
        return $this->inPeriod($this->requests($context), 'wx.created_at', $context->period());
    }

    private function kpis(SituationContext $context): SituationPanel
    {
        $waiting = [WorkExperienceStatus::Submitted->value, WorkExperienceStatus::Accepted->value];
        $sent = $this->inPeriod($this->requests($context)->where('wx.status', WorkExperienceStatus::Sent->value), 'wx.sent_at', $context->period());
        $days = (clone $sent)->whereNotNull('wx.submitted_at')
            ->selectRaw('AVG('.SituationSql::daysBetween('wx.submitted_at', 'wx.sent_at').') AS d')->value('d');

        return SituationPanel::kpis('work_experience_kpis', $this->title('work_experience_kpis'), self::SOURCE, [
            $this->kpi('work_experience_requests', $this->inThePeriod($context)->count()),
            $this->kpi('work_experience_waiting', $this->requests($context)->whereIn('wx.status', $waiting)->count()),
            $this->kpi('work_experience_sent', (clone $sent)->count()),
            $this->kpi('work_experience_returned', $this->inThePeriod($context)->where('wx.status', WorkExperienceStatus::Returned->value)->count()),
            $this->kpi('work_experience_issue_days', $days === null ? null : round((float) $days, 1)),
        ]);
    }

    private function status(SituationContext $context): SituationPanel
    {
        $counts = $this->countBy($this->inThePeriod($context), 'wx.status');
        $buckets = array_column(WorkExperienceStatus::cases(), 'value');

        return $this->chart('work_experience_status', 'donut', self::SOURCE, $this->valueLabels('work_experience_status', $buckets), [
            ['key' => 'work_experience_requests', 'label' => SituationLabel::key('situationRoom.kpi.work_experience_requests'), 'values' => array_map(fn (string $b): int => $counts[$b] ?? 0, $buckets)],
        ]);
    }

    private function requestsTrend(SituationContext $context): SituationPanel
    {
        $asked = $this->trend($this->requests($context), 'wx.created_at', $context->period());
        $sent = $this->trend($this->requests($context)->where('wx.status', WorkExperienceStatus::Sent->value), 'wx.sent_at', $context->period());

        return $this->chart('work_experience_trend', 'line', self::SOURCE, $asked['categories'], [
            ['key' => 'work_experience_requests', 'label' => SituationLabel::key('situationRoom.kpi.work_experience_requests'), 'values' => $asked['values']],
            ['key' => 'work_experience_sent', 'label' => SituationLabel::key('situationRoom.kpi.work_experience_sent'), 'values' => $sent['values']],
        ], span: 2);
    }

    private function byOrganization(SituationContext $context): SituationPanel
    {
        $rolled = $this->rolledUp($context, $this->countBy($this->inThePeriod($context), 'wx.organization_id'));

        return $this->chart('work_experience_by_organization', 'hbar', self::SOURCE, $rolled['categories'], [
            ['key' => 'work_experience_requests', 'label' => SituationLabel::key('situationRoom.kpi.work_experience_requests'), 'values' => $this->suppressSeries($rolled['values'])],
        ], span: 2);
    }
}
