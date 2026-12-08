<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Support\Math\Dec;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Performance\Application\Services\Calculation\AggregateValue;
use Modules\Performance\Application\Services\Calculation\KpiAchievementCalculator;
use Modules\Performance\Application\Services\Calculation\KpiAggregationService;
use Modules\Performance\Application\Services\Calculation\Observation;
use Modules\Performance\Contracts\Data\AgreementStatus;
use Modules\Performance\Domain\Enums\KpiAggregation;
use Modules\Performance\Domain\Enums\KpiDataSource;
use Modules\Performance\Domain\Enums\KpiHealth;
use Modules\Performance\Domain\Enums\KpiMeasurementType;
use Modules\Performance\Domain\Models\EmployeePerformanceItem;
use Modules\Performance\Domain\Models\KpiActual;
use Modules\Performance\Domain\Models\KpiContribution;
use Modules\Performance\Domain\Models\KpiTarget;
use Modules\Performance\Domain\Models\PerformanceCascade;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\PerformancePlanScore;

/**
 * Unit, parent-unit and organization performance (docs/epms-calculation-rules.md §6).
 *
 * A plan's score is the weighted achievement of ITS OWN KPI targets:
 *
 *   objective score  Σ(target achievement × target weight) ÷ 100
 *   plan score       Σ(objective score × objective weight) ÷ 100
 *
 * Employee scores are never summed or averaged into a unit. A target's
 * actual is either
 *   (a) its own measurement (manual / system), which then WINS — children are
 *       not added on top of it; or
 *   (b) the combination, by the KPI's aggregation method, of its DIRECT
 *       contributors only: child targets (parent_target_id) and employee items
 *       adapting it (position_target_id).
 *
 * Each consumed row is recorded once in kpi_contributions (unique per parent
 * and source row) and each row reaches exactly one parent, so an output is
 * counted once at every level — employee → unit → parent → organization —
 * never four times. A transferred employee's old agreement keeps rolling up
 * into the old unit only.
 */
final class PerformanceAggregationService
{
    private const COUNTED_AGREEMENTS = [AgreementStatus::Active, AgreementStatus::UnderReview, AgreementStatus::Finalized, AgreementStatus::Closed];

    public function __construct(
        private readonly KpiAchievementCalculator $achievement,
        private readonly KpiAggregationService $aggregation,
        private readonly EpmsSettings $settings,
    ) {}

    /**
     * @param  list<string>  $visited  cycle guard
     * @return array{0: AggregateValue, 1: Collection<int, KpiActual>, 2: array<string, mixed>}
     */
    public function measureTarget(KpiTarget $target, Carbon $asOf, array $visited = []): array
    {
        $kpi = $target->kpi;
        $percentage = $kpi->measurement_type === KpiMeasurementType::Percentage;
        $end = Carbon::parse($target->period_end)->min($asOf);
        $start = Carbon::parse($target->period_start);

        if (in_array($target->getKey(), $visited, true)) {
            return [new AggregateValue(null, $kpi->aggregation_method->value, 'circular lineage ignored'), collect(), ['source' => 'none']];
        }
        $visited[] = $target->getKey();
        $chain = $this->targetHistory($target);

        $own = KpiActual::query()->whereIn('target_id', $chain)->where('source_key', '!=', 'aggregate')
            ->where('period_start', '>=', $start->toDateString())->where('period_end', '<=', $end->toDateString())
            ->orderBy('period_end')->get();
        $priority = array_flip($chain);
        $own = $own->sortBy(fn (KpiActual $row) => $priority[$row->target_id])
            ->unique(fn (KpiActual $row) => $row->period_start->toDateString().':'.$row->period_end->toDateString().':'.$row->source_key)
            ->sortBy(fn (KpiActual $row) => $row->period_end->toDateString())->values();

        if ($own->isNotEmpty()) {
            $aggregate = $this->aggregation->aggregate($kpi->aggregation_method, $this->observations($own), $percentage);

            return [$aggregate, $own, ['source' => 'own', 'rows' => $own->count()]];
        }

        if (! $this->aggregation->canCombineChildren($kpi->aggregation_method)) {
            return [new AggregateValue(null, $kpi->aggregation_method->value, 'needs its own verified actual'), collect(), ['source' => 'none']];
        }

        $childAggregates = [];
        // The part of the parent each child plan carries, when one was stated (ADR 0065).
        $shares = [];
        $consumed = collect();
        $contributors = [];

        $children = KpiTarget::query()->whereIn('parent_target_id', $chain)->where('is_current', true)->with('kpi')->orderByDesc('version_no')->get();
        $countedTargets = [];
        foreach ($children as $child) {
            $childHistory = $this->targetHistory($child);
            if (array_intersect($childHistory, $countedTargets) !== []) {
                continue;
            }
            $countedTargets = array_merge($countedTargets, $childHistory);
            [$childAggregate, $rows] = $this->measureTarget($child, $asOf, $visited);
            if ($childAggregate->value === null && $childAggregate->numerator === null) {
                continue;
            }
            $childAggregates[] = $childAggregate;
            $shares[] = PerformanceCascade::query()->where('child_objective_id', $child->objective_id)->value('contribution_weight');
            $consumed = $consumed->merge($rows->map(fn ($row) => ['row' => $row, 'type' => 'UNIT', 'id' => $child->performance_plan_id]));
            $contributors[] = ['type' => 'UNIT', 'target_id' => $child->getKey(), 'value' => $childAggregate->value];
        }

        $plan = $target->plan;
        $items = EmployeePerformanceItem::query()->whereIn('position_target_id', $chain)->where('is_current', true)
            ->whereHas('agreement', fn ($q) => $q->whereIn('status', array_map(fn ($s) => $s->value, self::COUNTED_AGREEMENTS))
                ->where('cycle_id', $plan->cycle_id)->where('organization_id', $plan->organization_id)
                ->when($plan->organization_unit_id !== null, fn ($q) => $q->where('organization_unit_id', $plan->organization_unit_id))
                ->when($plan->position_id !== null, fn ($q) => $q->where('position_id', $plan->position_id)))
            ->with('agreement')->get();
        foreach ($items as $item) {
            $from = $start->copy()->max($item->agreement->effective_from);
            $to = $end->copy()->min($item->agreement->effective_to);
            if ($to->lt($from)) {
                continue;
            }
            [, $rows] = EmployeeScoreCalculator::measurementHistory($item, $from, $to);
            if ($rows->isEmpty()) {
                continue;
            }
            $childAggregates[] = $this->aggregation->aggregate($kpi->aggregation_method, $this->observations($rows), $percentage);
            $shares[] = null;
            $consumed = $consumed->merge($rows->map(fn ($row) => ['row' => $row, 'type' => 'EMPLOYEE', 'id' => $item->agreement->employee_id]));
            $contributors[] = ['type' => 'EMPLOYEE', 'employee_id' => $item->agreement->employee_id, 'value' => end($childAggregates)->value];
        }

        if ($childAggregates === []) {
            return [new AggregateValue(null, $kpi->aggregation_method->value, 'nothing reported yet'), collect(), ['source' => 'none']];
        }

        // A rate is weighed by the work actually done, when that is recorded: a
        // RATIO_FROM_TOTALS or WEIGHTED_AVERAGE KPI carries its volume (181
        // satisfied of 200 served is 90.5%, whoever served how many). Only a
        // plain average has no volume, so it is weighed by the planned shares
        // when every contributor has one. A count adds up whatever the shares.
        $byShare = $kpi->aggregation_method === KpiAggregation::Average && ! in_array(null, $shares, true);
        $combined = $byShare
            ? $this->aggregation->combineByShare($kpi->aggregation_method, array_map(null, $childAggregates, array_map('strval', $shares)), $percentage)
            : $this->aggregation->combine($kpi->aggregation_method, $childAggregates, $percentage);
        $row = $this->persistAggregate($target, $start, $end, $combined, $consumed);

        return [$combined, collect([$row]), ['source' => 'contributors', 'contributors' => $contributors]];
    }

    /** @return list<string> */
    private function targetHistory(KpiTarget $target): array
    {
        $chain = [$target->getKey()];
        $previous = $target->amended_from_id;
        while ($previous !== null && ! in_array($previous, $chain, true)) {
            $predecessor = KpiTarget::query()->whereKey($previous)
                ->where('performance_plan_id', $target->performance_plan_id)->where('kpi_id', $target->kpi_id)->first();
            if ($predecessor === null) {
                break;
            }
            $chain[] = $predecessor->getKey();
            $previous = $predecessor->amended_from_id;
        }

        return $chain;
    }

    /**
     * @param  Collection<int, array{row: KpiActual, type: string, id: string}>  $consumed
     */
    private function persistAggregate(KpiTarget $target, Carbon $start, Carbon $end, AggregateValue $combined, Collection $consumed): KpiActual
    {
        $plan = $target->plan;
        $row = KpiActual::query()->updateOrCreate(
            ['subject_key' => 'target:'.$target->getKey(), 'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'source_key' => 'aggregate'],
            [
                'kpi_id' => $target->kpi_id,
                'target_id' => $target->getKey(),
                'performance_plan_id' => $plan->getKey(),
                'organization_id' => $plan->organization_id,
                'organization_unit_id' => $plan->organization_unit_id,
                'actual_value' => $combined->value,
                'actual_numerator' => $combined->numerator,
                'actual_denominator' => $combined->denominator,
                'source_type' => KpiDataSource::Formula,
                'source_reference_type' => 'kpi_contributions',
                'verified' => true,
            ],
        );

        $keep = [];
        foreach ($consumed as $entry) {
            /** @var KpiActual $source */
            $source = $entry['row'];
            $contribution = KpiContribution::query()->updateOrCreate(
                ['parent_target_id' => $target->getKey(), 'source_actual_id' => $source->getKey()],
                [
                    'kpi_id' => $target->kpi_id,
                    'contributor_type' => $entry['type'],
                    'contributor_id' => (string) $entry['id'],
                    'contribution_value' => $source->actual_value,
                    'numerator' => $source->actual_numerator,
                    'denominator' => $source->actual_denominator,
                    'source_type' => $source->source_type->value,
                    'source_reference' => $source->subject_key,
                    'period_start' => $source->period_start,
                    'period_end' => $source->period_end,
                ],
            );
            $keep[] = $contribution->getKey();
        }
        KpiContribution::query()->where('parent_target_id', $target->getKey())->whereNotIn('id', $keep)->delete();

        return $row;
    }

    /** @return array<string, mixed> full trace of a plan score */
    public function planScore(PerformancePlan $plan, ?Carbon $asOf = null, bool $persist = true): array
    {
        $asOf ??= now();
        $objectives = [];
        $planScore = Dec::zero();
        $reported = false;

        foreach ($plan->objectives()->where('status', 'ACTIVE')->with('targets.kpi')->get() as $objective) {
            $targets = [];
            $objectiveScore = Dec::zero();
            foreach ($objective->targets as $target) {
                [$aggregate, , $lineage] = $this->measureTarget($target, $asOf);
                $kpi = $target->kpi;
                $percentage = $kpi->measurement_type === KpiMeasurementType::Percentage;
                $targetValue = $target->target_value ?? $this->ratio($target->target_numerator, $target->target_denominator, $percentage);
                $achievement = $this->achievement->calculate($kpi->direction, $targetValue, $aggregate->value, [
                    'cap' => (string) ($target->achievement_cap ?? $kpi->achievement_cap ?? $this->settings->defaultAchievementCap()),
                    'allow_overachievement' => (bool) $kpi->allow_overachievement,
                    'tolerance' => $target->tolerance ?? $kpi->target_tolerance,
                    'zero_score_deviation' => $target->zero_score_deviation ?? $kpi->zero_score_deviation,
                    'milestones' => $kpi->milestones,
                    'milestone_key' => $aggregate->milestoneKey,
                ]);
                $reported = $reported || $achievement->achievement !== null;
                $weighted = BigDecimal::of($achievement->scoringValue())->multipliedBy(Dec::of($target->weight))->dividedBy(100, 10, RoundingMode::HalfUp);
                $objectiveScore = $objectiveScore->plus($weighted);
                $targets[] = [
                    'target_id' => $target->getKey(),
                    'kpi_code' => $kpi->code,
                    'kpi_name_en' => $kpi->name_en,
                    'kpi_name_am' => $kpi->name_am,
                    'aggregation' => $aggregate->toArray(),
                    'lineage' => $lineage,
                    'target' => $targetValue,
                    'actual' => $aggregate->value,
                    'achievement' => $achievement->achievement,
                    'achievement_formula' => $achievement->formula,
                    'weight' => Dec::str(Dec::of($target->weight)),
                    'weighted' => Dec::str($weighted),
                    'health' => $this->health($achievement->achievement, $kpi->aggregation_method, $target, $asOf)->value,
                ];
            }
            $contribution = $objectiveScore->multipliedBy(Dec::of($objective->weight))->dividedBy(100, 10, RoundingMode::HalfUp);
            $planScore = $planScore->plus($contribution);
            $objectives[] = [
                'objective_id' => $objective->getKey(),
                'code' => $objective->code,
                'title_en' => $objective->title_en,
                'title_am' => $objective->title_am,
                'weight' => Dec::str(Dec::of($objective->weight)),
                'score' => Dec::str($objectiveScore),
                'contribution' => Dec::str($contribution),
                'targets' => $targets,
            ];
        }

        $trace = [
            'plan_id' => $plan->getKey(),
            'as_of' => $asOf->toDateString(),
            'formula' => [
                'objective' => 'Σ(target achievement × target weight) ÷ 100',
                'plan' => 'Σ(objective score × objective weight) ÷ 100',
                'target_actual' => 'own measurement if present, otherwise direct contributors combined by the KPI aggregation method',
            ],
            'score' => $reported ? Dec::str($planScore) : null,
            'objectives' => $objectives,
        ];

        if ($persist) {
            PerformancePlanScore::query()->updateOrCreate(
                ['performance_plan_id' => $plan->getKey(), 'as_of' => $asOf->toDateString()],
                ['cycle_id' => $plan->cycle_id, 'organization_id' => $plan->organization_id, 'organization_unit_id' => $plan->organization_unit_id, 'score' => $trace['score'], 'trace_json' => $trace, 'calculated_at' => now()],
            );
        }

        return $trace;
    }

    /**
     * Progress status. Cumulative (SUM) KPIs are compared with the share of
     * the period elapsed, so a yearly target is not "off track" in March.
     */
    public function health(?string $achievement, KpiAggregation $method, KpiTarget $target, Carbon $asOf): KpiHealth
    {
        return $this->healthFor($achievement, $method, Carbon::parse($target->period_start), Carbon::parse($target->period_end), $asOf);
    }

    /**
     * On track / at risk / off track against the configured thresholds. A SUM
     * KPI is judged against the share of its period that has elapsed, so an
     * annual count is not "off track" in the first quarter.
     */
    public function healthFor(?string $achievement, KpiAggregation $method, Carbon $start, Carbon $end, Carbon $asOf): KpiHealth
    {
        if ($achievement === null) {
            return KpiHealth::NotReported;
        }

        $value = BigDecimal::of($achievement);
        if ($method === KpiAggregation::Sum) {
            // Whole days: Carbon returns a float and brick/math 1.0 refuses floats.
            $total = max(1, (int) round($start->diffInDays($end)) + 1);
            $elapsed = max(1, min($total, (int) round($start->diffInDays($asOf->min($end))) + 1));
            $value = $value->multipliedBy($total)->dividedBy($elapsed, 4, RoundingMode::HalfUp);
        }

        return match (true) {
            $value->isGreaterThanOrEqualTo($this->settings->atRiskThreshold()) => KpiHealth::OnTrack,
            $value->isGreaterThanOrEqualTo($this->settings->offTrackThreshold()) => KpiHealth::AtRisk,
            default => KpiHealth::OffTrack,
        };
    }

    /**
     * @param  Collection<int, KpiActual>  $rows
     * @return list<Observation>
     */
    private function observations(Collection $rows): array
    {
        return $rows->map(fn (KpiActual $a): Observation => new Observation(
            $a->actual_value, $a->actual_numerator, $a->actual_denominator, null, $a->period_end->toDateString(), $a->milestone_key,
        ))->values()->all();
    }

    private function ratio(mixed $numerator, mixed $denominator, bool $percentage): ?string
    {
        $n = Dec::of($numerator);
        $d = Dec::of($denominator);
        if ($n === null || $d === null) {
            return null;
        }

        return Dec::str($percentage ? Dec::pct($n, $d) : Dec::div($n, $d));
    }
}
