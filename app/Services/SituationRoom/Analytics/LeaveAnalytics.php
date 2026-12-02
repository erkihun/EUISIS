<?php

declare(strict_types=1);

namespace App\Services\SituationRoom\Analytics;

use App\Services\SituationRoom\SituationContext;
use App\Services\SituationRoom\SituationLabel;
use App\Services\SituationRoom\SituationPanel;
use App\Services\SituationRoom\SituationSql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Leave\Contracts\Data\LeaveStatus;

/**
 * Leave: what was asked for in the period, what is still waiting for a
 * decision, how long a decision takes and who is away today. A request sits
 * with the institution it was made in. Counts and days only; no employee is
 * named.
 */
final class LeaveAnalytics extends SituationAnalytics
{
    public const SOURCE = 'situationRoom.sources.leave';

    /** A request still undecided after this many days is counted as waiting long. */
    public const WAITING_LONG_DAYS = 7;

    public function panels(SituationContext $context): array
    {
        return [
            'leave_kpis' => fn (): SituationPanel => $this->kpis($context),
            'leave_status' => fn (): SituationPanel => $this->status($context),
            'leave_by_type' => fn (): SituationPanel => $this->byType($context),
            'leave_trend' => fn (): SituationPanel => $this->requestsTrend($context),
            'leave_by_organization' => fn (): SituationPanel => $this->byOrganization($context),
        ];
    }

    private function requests(SituationContext $context): Builder
    {
        $query = DB::table('leave_requests as lr');
        $context->scope->apply($query, 'lr.organization_id');

        return $query;
    }

    private function inThePeriod(SituationContext $context): Builder
    {
        return $this->inPeriod($this->requests($context), 'lr.created_at', $context->period());
    }

    private function kpis(SituationContext $context): SituationPanel
    {
        $pending = LeaveStatus::values(LeaveStatus::PENDING);
        $today = now()->toDateString();
        $approved = $this->inThePeriod($context)->where('lr.status', LeaveStatus::Approved->value);
        $days = (clone $approved)->whereNotNull('lr.hr_decided_at')
            ->selectRaw('AVG('.SituationSql::daysBetween('lr.created_at', 'lr.hr_decided_at').') AS d')->value('d');

        return SituationPanel::kpis('leave_kpis', $this->title('leave_kpis'), self::SOURCE, [
            $this->kpi('leave_requests', $this->inThePeriod($context)->count()),
            $this->kpi('leave_pending', $this->requests($context)->whereIn('lr.status', $pending)->count()),
            $this->kpi('leave_waiting_long', $this->requests($context)->whereIn('lr.status', $pending)
                ->where('lr.created_at', '<', now()->subDays(self::WAITING_LONG_DAYS)->toDateTimeString())->count()),
            $this->kpi('leave_on_leave_today', $this->requests($context)->where('lr.status', LeaveStatus::Approved->value)
                ->where('lr.starts_on', '<=', $today)
                ->whereRaw('COALESCE(lr.ended_early_on, lr.ends_on) >= ?', [$today])
                ->distinct()->count('lr.employee_id')),
            $this->kpi('leave_days_approved', round((float) (clone $approved)->sum('lr.days_counted'), 1)),
            $this->kpi('leave_decision_days', $days === null ? null : round((float) $days, 1)),
        ]);
    }

    private function status(SituationContext $context): SituationPanel
    {
        $counts = $this->countBy($this->inThePeriod($context), 'lr.status');
        $buckets = array_column(LeaveStatus::cases(), 'value');

        return $this->chart('leave_status', 'donut', self::SOURCE, $this->valueLabels('leave_status', $buckets), [
            ['key' => 'leave_requests', 'label' => SituationLabel::key('situationRoom.kpi.leave_requests'), 'values' => array_map(fn (string $b): int => $counts[$b] ?? 0, $buckets)],
        ]);
    }

    /** Requests of the period by leave type, with the type's own bilingual name, and how many were approved. */
    private function byType(SituationContext $context): SituationPanel
    {
        $counts = $this->countBy($this->inThePeriod($context), 'lr.leave_type_id');
        $approved = $this->countBy($this->inThePeriod($context)->where('lr.status', LeaveStatus::Approved->value), 'lr.leave_type_id');
        arsort($counts);
        $ids = array_keys($counts);
        $names = DB::table('leave_types')->whereIn('id', $ids)->get(['id', 'name_en', 'name_am'])->keyBy(fn ($t): string => (string) $t->id);

        return $this->chart('leave_by_type', 'stacked', self::SOURCE, array_map(fn ($id): array => ['en' => $names[(string) $id]->name_en ?? null, 'am' => $names[(string) $id]->name_am ?? null], $ids), [
            ['key' => 'approved', 'label' => SituationLabel::key('situationRoom.values.leave_status.approved'), 'values' => array_map(fn ($id): int => $approved[(string) $id] ?? 0, $ids)],
            ['key' => 'other', 'label' => SituationLabel::key('situationRoom.series.leave_not_approved'), 'values' => array_map(fn ($id): int => $counts[(string) $id] - ($approved[(string) $id] ?? 0), $ids)],
        ]);
    }

    private function requestsTrend(SituationContext $context): SituationPanel
    {
        $trend = $this->trend($this->requests($context), 'lr.created_at', $context->period());

        return $this->chart('leave_trend', 'line', self::SOURCE, $trend['categories'], [
            ['key' => 'leave_requests', 'label' => SituationLabel::key('situationRoom.kpi.leave_requests'), 'values' => $trend['values']],
        ], span: 2);
    }

    private function byOrganization(SituationContext $context): SituationPanel
    {
        $rolled = $this->rolledUp($context, $this->countBy($this->inThePeriod($context), 'lr.organization_id'));

        return $this->chart('leave_by_organization', 'hbar', self::SOURCE, $rolled['categories'], [
            ['key' => 'leave_requests', 'label' => SituationLabel::key('situationRoom.kpi.leave_requests'), 'values' => $this->suppressSeries($rolled['values'])],
        ], span: 2);
    }
}
