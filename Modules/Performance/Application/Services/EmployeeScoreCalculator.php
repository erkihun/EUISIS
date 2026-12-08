<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\OrganizationUnitStatus;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Support\Math\Dec;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Performance\Application\Services\Calculation\KpiAchievementCalculator;
use Modules\Performance\Application\Services\Calculation\KpiAggregationService;
use Modules\Performance\Application\Services\Calculation\Observation;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Domain\Enums\KpiDataSource;
use Modules\Performance\Domain\Enums\KpiMeasurementType;
use Modules\Performance\Domain\Enums\PlanType;
use Modules\Performance\Domain\Models\EmployeePerformanceAgreement;
use Modules\Performance\Domain\Models\EmployeePerformanceItem;
use Modules\Performance\Domain\Models\KpiActual;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\PerformanceRatingBand;
use Modules\Performance\Domain\Models\PerformanceRatingScale;

/**
 * The employee score, as a full trace (docs/epms-calculation-rules.md §4):
 *
 *   per item      actual = aggregate(item's own-source actuals over the
 *                 agreement period) → achievement % (capped) → × weight ÷ 100
 *   results       Σ weighted item achievements          (item weights = 100)
 *   competency    Σ(rating ÷ scale max × 100 × weight) ÷ Σ weight
 *   final         results × Rw ÷ 100 + competency × Cw ÷ 100   (Rw + Cw = 100)
 *   rating        band of the default RESULT scale containing the final score
 *
 * Daily activity only reaches this through an item whose data source is
 * DAILY_ACTIVITY, as an actual; the number of activities never counts.
 * Everything is Decimal; the returned trace is what gets frozen at finalization.
 */
final class EmployeeScoreCalculator
{
    public function __construct(
        private readonly KpiAchievementCalculator $achievement,
        private readonly KpiAggregationService $aggregation,
        private readonly EpmsSettings $settings,
        private readonly PerformanceAggregationService $plans,
    ) {}

    /** @return array<string, mixed> */
    public function trace(EmployeePerformanceAgreement $agreement): array
    {
        $weights = $this->settings->componentWeights();
        $items = $agreement->items()->with('kpi')->get();

        $itemRows = [];
        $results = Dec::zero();
        foreach ($items as $item) {
            $row = $this->item($item, $agreement);
            $results = $results->plus(BigDecimal::of($row['weighted']));
            $itemRows[] = $row;
        }

        [$competencyScore, $competencyRows, $competencyComplete] = $this->competency($agreement);

        // Directive 177/2017, Article 36(10): the head of the institution is scored on the
        // institution's plan, and a director, coordinator or team leader on the result of
        // the unit they lead, at the weight set for leaders.
        $ownResults = $results;
        $leader = $this->leaderUnitResult($agreement);
        if ($leader !== null) {
            $results = $leader['score'];
            $weights = $this->settings->leaderWeights();
        }

        $final = $results->multipliedBy($weights['results'])->dividedBy(100, 10, RoundingMode::HalfUp);
        if ($weights['competency'] > 0 && $competencyScore !== null) {
            $final = $final->plus($competencyScore->multipliedBy($weights['competency'])->dividedBy(100, 10, RoundingMode::HalfUp));
        }

        $band = $this->band($final);

        return [
            'formula' => [
                'item' => 'achievement % × item weight ÷ 100',
                'results' => 'Σ weighted item achievements',
                'competency' => 'Σ(rating ÷ scale max × 100 × weight) ÷ Σ weight',
                'final' => 'results × results_weight ÷ 100 + competency × competency_weight ÷ 100',
            ],
            'agreement_id' => $agreement->getKey(),
            'period' => [$agreement->effective_from?->toDateString(), $agreement->effective_to?->toDateString()],
            'items' => $itemRows,
            'results_score' => Dec::str($results),
            'results_source' => $leader === null ? 'OWN_ITEMS' : $leader['source'],
            'unit_plan' => $leader === null ? null : ['plan_id' => $leader['plan_id'], 'as_of' => $leader['as_of'], 'own_items_score' => Dec::str($ownResults)],
            'competencies' => $competencyRows,
            'competency_score' => Dec::str($competencyScore),
            'competency_complete' => $competencyComplete,
            'results_weight' => (string) $weights['results'],
            'competency_weight' => (string) $weights['competency'],
            'results_contribution' => Dec::str($results->multipliedBy($weights['results'])->dividedBy(100, 10, RoundingMode::HalfUp)),
            'competency_contribution' => Dec::str($competencyScore?->multipliedBy($weights['competency'])->dividedBy(100, 10, RoundingMode::HalfUp)),
            'final_score' => Dec::str($final),
            'rating' => $band,
            'complete' => $competencyComplete && collect($itemRows)->every(fn ($row) => $row['achievement_status'] !== 'NO_ACTUAL'),
            'calculated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * The published plan score a leader is scored on, when the rules are on.
     *
     * The head of the institution takes the institution's plan, which adds up
     * the sectors they are responsible for (Article 36(10)(a)); any other head
     * takes the plan of the unit they lead (Article 36(10)(d)). Null leaves the
     * employee on their own items: not a head, no published plan, or nothing
     * reported on it yet.
     *
     * @return array{score: BigDecimal, plan_id: string, as_of: string, source: string}|null
     */
    private function leaderUnitResult(EmployeePerformanceAgreement $agreement): ?array
    {
        if ($agreement->position_id === null || ! Position::query()->whereKey($agreement->position_id)->where('is_unit_head', true)->exists()) {
            return null;
        }
        $published = fn () => PerformancePlan::query()->where('cycle_id', $agreement->cycle_id)->where('status', PlanStatus::Published->value)->orderByDesc('version_no');
        $plan = null;
        $source = 'INSTITUTION_PLAN';
        if ($this->settings->headScoreFromInstitution() && $this->leadsInstitution($agreement)) {
            $plan = $published()->where('organization_id', $agreement->organization_id)->where('plan_type', PlanType::Organization->value)->first();
        }
        if ($plan === null && $this->settings->leaderScoreFromUnit() && $agreement->organization_unit_id !== null) {
            $source = 'UNIT_PLAN';
            $plan = $published()->where('organization_unit_id', $agreement->organization_unit_id)->where('plan_type', PlanType::Unit->value)->first();
        }
        if ($plan === null) {
            return null;
        }
        $end = $agreement->effective_to === null ? now() : Carbon::parse($agreement->effective_to);
        $asOf = now()->min($end);
        $score = Dec::of($this->plans->planScore($plan, $asOf, persist: false)['score']);

        return $score === null ? null : ['score' => $score, 'plan_id' => (string) $plan->getKey(), 'as_of' => $asOf->toDateString(), 'source' => $source];
    }

    /**
     * The head of the institution: a head position that sits in no unit, or the
     * head of the one unit at the top of the institution's structure. Where the
     * top level holds several units, none of their heads leads the institution.
     */
    private function leadsInstitution(EmployeePerformanceAgreement $agreement): bool
    {
        if ($agreement->organization_unit_id === null) {
            return true;
        }
        $top = OrganizationUnit::query()->where('organization_id', $agreement->organization_id)->whereNull('parent_unit_id')
            ->where('status', OrganizationUnitStatus::Active->value)->pluck('id');

        return $top->count() === 1 && (string) $top->first() === (string) $agreement->organization_unit_id;
    }

    /** @return array<string, mixed> */
    private function item(EmployeePerformanceItem $item, EmployeePerformanceAgreement $agreement): array
    {
        $kpi = $item->kpi;
        $percentage = $kpi->measurement_type === KpiMeasurementType::Percentage;

        [$chain, $actuals] = self::measurementHistory($item, Carbon::parse($agreement->effective_from), Carbon::parse($agreement->effective_to));

        $observations = $actuals->map(fn (KpiActual $a): Observation => new Observation(
            $a->actual_value, $a->actual_numerator, $a->actual_denominator, null, $a->period_end->toDateString(), $a->milestone_key,
        ))->all();

        $aggregate = $this->aggregation->aggregate($kpi->aggregation_method, $observations, $percentage);
        $target = $item->target_value ?? $this->ratio($item->target_numerator, $item->target_denominator, $percentage);
        $cap = $item->achievement_cap ?? $item->positionTarget?->achievement_cap ?? $kpi->achievement_cap ?? $this->settings->defaultAchievementCap();

        $achievement = $this->achievement->calculate($kpi->direction, $target, $aggregate->value, [
            'cap' => (string) $cap,
            'allow_overachievement' => (bool) $kpi->allow_overachievement,
            'tolerance' => $item->tolerance ?? $kpi->target_tolerance,
            'zero_score_deviation' => $item->zero_score_deviation ?? $kpi->zero_score_deviation,
            'milestones' => $kpi->milestones,
            'milestone_key' => $aggregate->milestoneKey,
        ]);

        $weighted = BigDecimal::of($achievement->scoringValue())->multipliedBy(Dec::of($item->weight))->dividedBy(100, 10, RoundingMode::HalfUp);

        return [
            'item_id' => $item->getKey(),
            'kpi_id' => $kpi->getKey(),
            'kpi_code' => $kpi->code,
            'kpi_name_en' => $kpi->name_en,
            'kpi_name_am' => $kpi->name_am,
            'direction' => $kpi->direction->value,
            'aggregation' => $aggregate->toArray(),
            'data_source' => $item->data_source_type->value,
            'actual_rows' => $actuals->count(),
            'target' => $target,
            'actual' => $aggregate->value,
            'weight' => Dec::str(Dec::of($item->weight)),
            'achievement' => $achievement->achievement,
            'achievement_status' => $achievement->status,
            'achievement_formula' => $achievement->formula,
            'raw_achievement' => $achievement->rawAchievement,
            'cap' => $achievement->cap,
            'capped' => $achievement->capped,
            'weighted' => Dec::str($weighted),
            'amended' => count($chain) > 1,
        ];
    }

    /**
     * The same measurement history is used by employee scoring and KPI roll-up.
     * Daily resynchronization includes predecessor tasks, so its newest item
     * measurement replaces the old measurement for that exact period logically.
     *
     * @return array{0: list<string>, 1: Collection<int, KpiActual>}
     */
    public static function measurementHistory(EmployeePerformanceItem $item, Carbon $from, Carbon $to): array
    {
        $chain = [$item->getKey()];
        $previous = $item->supersedes_item_id;
        while ($previous !== null && ! in_array($previous, $chain, true)) {
            $predecessor = EmployeePerformanceItem::query()->whereKey($previous)
                ->where('agreement_id', $item->agreement_id)->where('kpi_id', $item->kpi_id)->first();
            if ($predecessor === null) {
                break;
            }
            $chain[] = $predecessor->getKey();
            $previous = $predecessor->supersedes_item_id;
        }

        // Manual, document-evidence and survey figures are all entered by hand; an item
        // of any of those sources reads the whole family (rows recorded before the
        // source was stored precisely are MANUAL).
        $manualFamily = [KpiDataSource::Manual, KpiDataSource::DocumentEvidence, KpiDataSource::Survey];
        $sources = in_array($item->data_source_type, $manualFamily, true)
            ? array_map(fn (KpiDataSource $s) => $s->value, $manualFamily)
            : [$item->data_source_type->value];

        $rows = KpiActual::query()->whereIn('employee_performance_item_id', $chain)
            ->whereIn('source_type', $sources)
            ->where('period_start', '>=', $from->toDateString())
            ->where('period_end', '<=', $to->toDateString())->orderBy('period_end')->get();

        // One figure per period and source across the amendment chain: the newest
        // item's row wins, so an entry re-made after an amendment is never added to
        // the predecessor's entry for the same period.
        $priority = array_flip($chain);
        $rows = $rows->sortBy(fn (KpiActual $row) => $priority[$row->employee_performance_item_id])
            ->unique(fn (KpiActual $row) => $row->period_start->toDateString().':'.$row->period_end->toDateString().':'.$row->source_key)
            ->sortBy(fn (KpiActual $row) => $row->period_end->toDateString())->values();

        return [$chain, $rows];
    }

    /** @return array{0: ?BigDecimal, 1: list<array<string, mixed>>, 2: bool} */
    private function competency(EmployeePerformanceAgreement $agreement): array
    {
        $assessments = $agreement->competencyAssessments()->with('competency')->get();
        if ($assessments->isEmpty()) {
            return [null, [], $this->settings->componentWeights()['competency'] === 0];
        }

        $max = $this->competencyScaleMax();
        $weighted = Dec::zero();
        $weights = Dec::zero();
        $rows = [];
        $complete = true;
        foreach ($assessments as $assessment) {
            $rating = $assessment->manager_rating;
            if ($rating === null) {
                $complete = false;
            }
            $score = $rating === null ? null : Dec::pct(Dec::of($rating), Dec::of($max));
            if ($score !== null) {
                $weighted = $weighted->plus($score->multipliedBy(Dec::of($assessment->weight)));
                $weights = $weights->plus(Dec::of($assessment->weight));
            }
            $rows[] = [
                'competency_id' => $assessment->competency_id,
                'code' => $assessment->competency?->code,
                'name_en' => $assessment->competency?->name_en,
                'name_am' => $assessment->competency?->name_am,
                'rating' => $rating,
                'scale_max' => $max,
                'score' => Dec::str($score),
                'weight' => Dec::str(Dec::of($assessment->weight)),
            ];
        }

        return [$weights->isZero() ? null : Dec::div($weighted, $weights), $rows, $complete];
    }

    /** The highest level of the active competency scale: ratings run 1..this, and score as rating ÷ this × 100. */
    public function competencyScaleMax(): int
    {
        $scale = PerformanceRatingScale::query()->where('scale_type', 'COMPETENCY')->where('is_active', true)->orderByDesc('is_default')->first();

        return max(1, (int) ($scale?->bands()->max('level_value') ?? 5));
    }

    /** @return array{scale_id: ?string, band_id: ?string, label_en: ?string, label_am: ?string} */
    private function band(BigDecimal $score): array
    {
        $scale = PerformanceRatingScale::query()->where('scale_type', 'RESULT')->where('is_active', true)->orderByDesc('is_default')->first();
        $rounded = BigDecimal::of(Dec::str($score));

        /** @var PerformanceRatingBand|null $band */
        $band = $scale?->bands()->get()->first(function (PerformanceRatingBand $band) use ($rounded): bool {
            $min = Dec::of($band->min_score);
            $max = Dec::of($band->max_score);

            return ($min === null || $rounded->isGreaterThanOrEqualTo($min)) && ($max === null || $rounded->isLessThanOrEqualTo($max));
        });

        return ['scale_id' => $scale?->getKey(), 'band_id' => $band?->getKey(), 'label_en' => $band?->label_en, 'label_am' => $band?->label_am];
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

    /** Public for re-rating a calibrated/appealed score with the same scale. */
    public function ratingFor(string $score): array
    {
        return $this->band(BigDecimal::of($score));
    }
}
