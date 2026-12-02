<?php

declare(strict_types=1);

namespace App\Services\SituationRoom\Analytics;

use App\Services\SituationRoom\SituationContext;
use App\Services\SituationRoom\SituationLabel;
use App\Services\SituationRoom\SituationPanel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Institutional reporting: the reports that fell due in the period, which
 * came in on time, which came in late and which are still missing. A report
 * sits with the institution that owes it. Counts and shares only.
 *
 * A report is on time when its first submission was at or before the due
 * time in force, late when after it, and missing when the due time has
 * passed with nothing submitted. Exempted and cancelled reports are left out.
 *
 * The status lists are the stored values of the Reporting module, kept here
 * as fixed lists so an unknown value never reaches the screen untranslated.
 */
final class InstitutionalReportingAnalytics extends SituationAnalytics
{
    public const SOURCE = 'situationRoom.sources.institutional_reporting';

    private const WORKFLOW = ['not_started', 'draft', 'submitted', 'under_review', 'returned', 'approved', 'rejected'];

    private const TIMELINESS = ['on_time', 'late', 'missing', 'not_due'];

    public function panels(SituationContext $context): array
    {
        return [
            'reporting_kpis' => fn (): SituationPanel => $this->kpis($context),
            'reporting_timeliness' => fn (): SituationPanel => $this->timeliness($context),
            'reporting_workflow' => fn (): SituationPanel => $this->workflow($context),
            'reporting_by_type' => fn (): SituationPanel => $this->byType($context),
            'reporting_by_organization' => fn (): SituationPanel => $this->byOrganization($context),
        ];
    }

    private function obligations(SituationContext $context): Builder
    {
        $query = DB::table('reporting_obligations as ob')->where('ob.applicability', 'required');
        $context->scope->apply($query, 'ob.organization_id');

        return $query;
    }

    /** Reports whose due time falls in the period. */
    private function due(SituationContext $context): Builder
    {
        return $this->inPeriod($this->obligations($context), 'ob.effective_due_at', $context->period());
    }

    /**
     * The reports due in the period, counted by how they stand against their due time.
     *
     * @return array{on_time: int, late: int, missing: int, not_due: int}
     */
    private function tally(Builder $due): array
    {
        $now = now()->toDateTimeString();
        $submitted = (clone $due)->whereNotNull('ob.first_submitted_at');

        return [
            'on_time' => (clone $submitted)->whereColumn('ob.first_submitted_at', '<=', 'ob.effective_due_at')->count(),
            'late' => (clone $submitted)->whereColumn('ob.first_submitted_at', '>', 'ob.effective_due_at')->count(),
            'missing' => (clone $due)->whereNull('ob.first_submitted_at')->where('ob.effective_due_at', '<', $now)->count(),
            'not_due' => (clone $due)->whereNull('ob.first_submitted_at')->where('ob.effective_due_at', '>=', $now)->count(),
        ];
    }

    private function kpis(SituationContext $context): SituationPanel
    {
        $tally = $this->tally($this->due($context));
        $total = array_sum($tally);
        $followUps = DB::table('reporting_follow_ups as fu')->whereNotIn('fu.status', ['closed', 'cancelled']);
        $context->scope->apply($followUps, 'fu.organization_id');

        return SituationPanel::kpis('reporting_kpis', $this->title('reporting_kpis'), self::SOURCE, [
            $this->kpi('reports_due', $total),
            $this->kpi('reports_on_time_rate', $this->percent($tally['on_time'], $total - $tally['not_due']), ['unit' => '%']),
            $this->kpi('reports_late', $tally['late']),
            $this->kpi('reports_missing', $tally['missing']),
            $this->kpi('reports_in_review', $this->obligations($context)->whereIn('ob.workflow_status', ['submitted', 'under_review'])->count()),
            $this->kpi('reports_returned', $this->obligations($context)->where('ob.workflow_status', 'returned')->count()),
            $this->kpi('report_follow_ups_open', $followUps->count()),
        ]);
    }

    private function timeliness(SituationContext $context): SituationPanel
    {
        $tally = $this->tally($this->due($context));

        return $this->chart('reporting_timeliness', 'donut', self::SOURCE, $this->valueLabels('report_timeliness', self::TIMELINESS), [
            ['key' => 'reports', 'label' => SituationLabel::key('situationRoom.series.reports'), 'values' => array_map(fn (string $b): int => $tally[$b], self::TIMELINESS)],
        ]);
    }

    private function workflow(SituationContext $context): SituationPanel
    {
        $counts = $this->countBy($this->due($context), 'ob.workflow_status');

        return $this->chart('reporting_workflow', 'bar', self::SOURCE, $this->valueLabels('report_workflow', self::WORKFLOW), [
            ['key' => 'reports', 'label' => SituationLabel::key('situationRoom.series.reports'), 'values' => array_map(fn (string $b): int => $counts[$b] ?? 0, self::WORKFLOW)],
        ]);
    }

    /** Reports due in the period by report type, with the type's own bilingual name. */
    private function byType(SituationContext $context): SituationPanel
    {
        $ids = array_keys($this->countBy($this->due($context), 'ob.report_type_id'));
        $names = DB::table('reporting_report_types')->whereIn('id', $ids)->get(['id', 'name_en', 'name_am'])->keyBy(fn ($t): string => (string) $t->id);
        $tallies = [];
        foreach ($ids as $id) {
            $tallies[$id] = $this->tally($this->due($context)->where('ob.report_type_id', $id));
        }

        return $this->chart('reporting_by_type', 'stacked', self::SOURCE, array_map(fn ($id): array => ['en' => $names[(string) $id]->name_en ?? null, 'am' => $names[(string) $id]->name_am ?? null], $ids), array_map(
            fn (string $bucket): array => [
                'key' => $bucket,
                'label' => SituationLabel::key("situationRoom.values.report_timeliness.{$bucket}"),
                'values' => array_map(fn ($id): int => $tallies[$id][$bucket], $ids),
            ],
            self::TIMELINESS,
        ), span: 2);
    }

    /** Where the reports that came in late or are still missing are owed. */
    private function byOrganization(SituationContext $context): SituationPanel
    {
        $now = now()->toDateTimeString();
        $late = $this->countBy($this->due($context)->whereNotNull('ob.first_submitted_at')->whereColumn('ob.first_submitted_at', '>', 'ob.effective_due_at'), 'ob.organization_id');
        $missing = $this->countBy($this->due($context)->whereNull('ob.first_submitted_at')->where('ob.effective_due_at', '<', $now), 'ob.organization_id');
        $matrix = [];
        foreach (['late' => $late, 'missing' => $missing] as $bucket => $counts) {
            foreach ($counts as $organization => $count) {
                $matrix[$organization][$bucket] = $count;
            }
        }
        $rolled = $this->rolledUpMatrix($context, $matrix, ['late', 'missing'], 'report_timeliness');

        return $this->chart('reporting_by_organization', 'stacked', self::SOURCE, $rolled['categories'], $rolled['series'], span: 2);
    }
}
