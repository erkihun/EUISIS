<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\AuditEventType;
use App\Models\User;
use App\Support\EthiopianCalendar;
use App\Support\Math\Dec;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Domain\Enums\PlanType;
use Modules\Performance\Domain\Models\AssessmentComplaint;
use Modules\Performance\Domain\Models\InstitutionAssessment;
use Modules\Performance\Domain\Models\MainStrategy;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformanceObjective;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\PerformanceRatingBand;
use Modules\Performance\Domain\Models\PerformanceRatingScale;
use Modules\Performance\Domain\Models\Strategy;

/**
 * Institutional assessment under Directive 177/2017 (ADR 0064).
 *
 *   sector result        = reported sector score × (100 − field share) ÷ 100 + field score × field share ÷ 100   (Article 36(4))
 *   before deduction     = sector result × sector weight ÷ 100 + institutional score × institutional weight ÷ 100 (Article 36(2)-(3))
 *   final score          = before deduction − points lost on late and missing reports, never below 0              (Article 35(6))
 *   level                = the band of the "Institution levels" scale that holds the final score                  (Article 37)
 *
 * The weights, the field share, the deductions and the bands are settings.
 * A plan with no institutional work gives its whole weight to the sector result.
 */
final class InstitutionAssessmentService
{
    public function __construct(
        private readonly EpmsAccess $access,
        private readonly EpmsAudit $audit,
        private readonly EpmsSettings $settings,
        private readonly PerformanceAggregationService $aggregation,
        private readonly InstitutionReportService $reports,
    ) {}

    /** Starts the assessment or brings its figures up to date. A cancelled or upheld one is assessed again. */
    public function calculate(PerformanceCycle $cycle, string $organizationId, string $period, User $actor): InstitutionAssessment
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.assess', $organizationId));
        if ($cycle->organization_id !== null && $cycle->organization_id !== $organizationId) {
            throw ValidationException::withMessages(['assessment' => __('performance.directive.assessment_wrong_cycle')]);
        }

        return DB::transaction(function () use ($cycle, $organizationId, $period, $actor): InstitutionAssessment {
            $assessment = InstitutionAssessment::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
                ->where('period', $period)->lockForUpdate()->first();
            if ($assessment !== null && in_array($assessment->status, [InstitutionAssessment::FINALIZED, InstitutionAssessment::RELEASED], true)) {
                throw ValidationException::withMessages(['assessment' => __('performance.directive.assessment_locked')]);
            }
            $assessment ??= new InstitutionAssessment(['cycle_id' => $cycle->getKey(), 'organization_id' => $organizationId, 'period' => $period]);
            $assessment->forceFill(['status' => InstitutionAssessment::DRAFT, 'cancel_reason' => null, 'assessed_by' => $actor->getKey()]);
            $this->fill($assessment, $cycle);
            $assessment->save();
            $this->audit->record(AuditEventType::PerformanceInstitutionAssessmentChanged, $actor, $assessment, $assessment->only(['period', 'status', 'final_score', 'level_en']));

            return $assessment;
        });
    }

    /** The field verification result of the Bureau's visit, 0 to 100 (Article 13 and Article 36(4)). */
    public function recordField(InstitutionAssessment $assessment, string $score, ?string $note, User $actor): InstitutionAssessment
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.assess', $assessment->organization_id));
        $this->assertDraft($assessment);
        $old = $assessment->only(['field_score', 'final_score']);
        $assessment->forceFill(['field_score' => $score, 'field_note' => $note, 'assessed_by' => $actor->getKey()]);
        $this->fill($assessment, $assessment->cycle);
        $assessment->save();
        $this->audit->record(AuditEventType::PerformanceInstitutionAssessmentChanged, $actor, $assessment, $assessment->only(['field_score', 'final_score', 'level_en']), $old);

        return $assessment;
    }

    public function finalize(InstitutionAssessment $assessment, User $actor): InstitutionAssessment
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.assess', $assessment->organization_id));
        $this->assertDraft($assessment);
        $this->fill($assessment, $assessment->cycle);
        if ($assessment->final_score === null) {
            throw ValidationException::withMessages(['assessment' => __('performance.directive.assessment_incomplete')]);
        }
        $assessment->forceFill(['status' => InstitutionAssessment::FINALIZED, 'finalized_at' => now(), 'finalized_by' => $actor->getKey()])->save();
        $this->audit->record(AuditEventType::PerformanceInstitutionAssessmentChanged, $actor, $assessment, $assessment->only(['status', 'final_score', 'level_en']));

        return $assessment;
    }

    /** Until release the result is confidential (Article 38); after it the institution sees it and may complain. */
    public function release(InstitutionAssessment $assessment, User $actor): InstitutionAssessment
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.assess', $assessment->organization_id));
        if ($assessment->status !== InstitutionAssessment::FINALIZED) {
            throw ValidationException::withMessages(['assessment' => __('performance.directive.assessment_not_final')]);
        }
        $assessment->forceFill(['status' => InstitutionAssessment::RELEASED, 'released_at' => now()])->save();
        $this->audit->record(AuditEventType::PerformanceInstitutionAssessmentChanged, $actor, $assessment, ['status' => $assessment->status]);

        return $assessment;
    }

    /** Article 41: a result based on false information, or given with bias, is withdrawn with the reason on record. */
    public function cancel(InstitutionAssessment $assessment, string $reason, User $actor): InstitutionAssessment
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.assess', $assessment->organization_id));
        if (! in_array($assessment->status, [InstitutionAssessment::FINALIZED, InstitutionAssessment::RELEASED], true)) {
            throw ValidationException::withMessages(['assessment' => __('performance.directive.assessment_not_final')]);
        }
        $old = $assessment->only(['status', 'final_score', 'level_en']);
        $assessment->forceFill(['status' => InstitutionAssessment::CANCELLED, 'cancel_reason' => $reason])->save();
        $this->audit->record(AuditEventType::PerformanceInstitutionAssessmentChanged, $actor, $assessment, ['status' => $assessment->status], $old, $reason);

        return $assessment;
    }

    /** Article 40(1): the institution complains in writing about its released assessment. */
    public function complain(InstitutionAssessment $assessment, string $reason, User $actor): AssessmentComplaint
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.complain', $assessment->organization_id));
        if ($assessment->status !== InstitutionAssessment::RELEASED) {
            throw ValidationException::withMessages(['complaint' => __('performance.directive.complaint_not_released')]);
        }
        if ($assessment->complaints()->where('status', AssessmentComplaint::OPEN)->exists()) {
            throw ValidationException::withMessages(['complaint' => __('performance.directive.complaint_open')]);
        }
        $complaint = $assessment->complaints()->create([
            'reason' => $reason,
            'filed_by' => $actor->getKey(),
            'filed_at' => now(),
            'decision_due_on' => now()->addDays($this->settings->complaintDecisionDays())->toDateString(),
            'status' => AssessmentComplaint::OPEN,
        ]);
        $this->audit->record(AuditEventType::PerformanceAssessmentComplaintChanged, $actor, $complaint, ['status' => $complaint->status, 'decision_due_on' => $complaint->decision_due_on?->toDateString()]);

        return $complaint;
    }

    /**
     * Article 40(2)-(3): people who took no part in the assessment decide in
     * writing. An upheld complaint reopens the assessment so it is done again.
     */
    public function decideComplaint(AssessmentComplaint $complaint, bool $upheld, string $note, User $actor): AssessmentComplaint
    {
        $assessment = $complaint->assessment;
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.decide_complaint', $assessment->organization_id));
        if ($complaint->status !== AssessmentComplaint::OPEN) {
            throw ValidationException::withMessages(['complaint' => __('performance.errors.stale')]);
        }
        $tookPart = in_array((int) $actor->getKey(), array_map('intval', array_filter([$assessment->assessed_by, $assessment->finalized_by])), true);
        if ($tookPart && ! $actor->hasRole('Super Admin')) {
            throw ValidationException::withMessages(['complaint' => __('performance.directive.complaint_same_assessor')]);
        }

        return DB::transaction(function () use ($complaint, $assessment, $upheld, $note, $actor): AssessmentComplaint {
            $complaint->forceFill([
                'status' => $upheld ? AssessmentComplaint::UPHELD : AssessmentComplaint::REJECTED,
                'decision_note' => $note, 'decided_by' => $actor->getKey(), 'decided_at' => now(),
            ])->save();
            if ($upheld) {
                $assessment->forceFill(['status' => InstitutionAssessment::DRAFT, 'finalized_at' => null, 'finalized_by' => null, 'released_at' => null])->save();
            }
            $this->audit->record(AuditEventType::PerformanceAssessmentComplaintChanged, $actor, $complaint, ['status' => $complaint->status], null, $note);

            return $complaint;
        });
    }

    /**
     * Places among the assessments of one cycle and period that are final,
     * best first (Article 39(1)). Equal scores share a place.
     *
     * @param  Collection<int, InstitutionAssessment>  $assessments
     * @return array<string, int> assessment id => place
     */
    public function ranks(Collection $assessments): array
    {
        $final = $assessments->filter(fn (InstitutionAssessment $a): bool => in_array($a->status, [InstitutionAssessment::FINALIZED, InstitutionAssessment::RELEASED], true) && $a->final_score !== null)
            ->sortByDesc(fn (InstitutionAssessment $a): float => (float) $a->final_score)->values();
        $ranks = [];
        $place = 0;
        $previous = null;
        foreach ($final as $index => $assessment) {
            if ($previous === null || ! Dec::of($assessment->final_score)->isEqualTo(Dec::of($previous))) {
                $place = $index + 1;
            }
            $ranks[$assessment->getKey()] = $place;
            $previous = $assessment->final_score;
        }

        return $ranks;
    }

    /** The last day the period covers: the end of Tahsas for the half year, the end of the cycle for the year. */
    public function cutoff(PerformanceCycle $cycle, string $period): Carbon
    {
        $end = Carbon::parse($cycle->end_date)->startOfDay();
        if ($period !== InstitutionAssessment::MID_YEAR) {
            return $end;
        }
        $start = Carbon::parse($cycle->start_date)->startOfDay();
        $last = null;
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            if (EthiopianCalendar::toEthiopian($day)['month'] === 4) {
                $last = $day->copy();
            } elseif ($last !== null) {
                break;
            }
        }

        return $last ?? $start->copy()->addDays((int) floor($start->diffInDays($end) / 2));
    }

    // ── Calculation ──────────────────────────────────────────────────────

    private function fill(InstitutionAssessment $assessment, PerformanceCycle $cycle): void
    {
        $plan = PerformancePlan::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $assessment->organization_id)
            ->where('plan_type', PlanType::Organization->value)->where('status', PlanStatus::Published->value)
            ->orderByDesc('version_no')->first();
        if ($plan === null) {
            throw ValidationException::withMessages(['assessment' => __('performance.directive.assessment_no_plan')]);
        }

        $cutoff = $this->cutoff($cycle, $assessment->period);
        $asOf = now()->startOfDay()->min($cutoff);
        $planTrace = $this->aggregation->planScore($plan, $asOf, persist: false);
        $kinds = $this->objectiveKinds($plan);

        $parts = [MainStrategy::SECTOR => ['weight' => Dec::zero(), 'points' => Dec::zero()], MainStrategy::INSTITUTIONAL => ['weight' => Dec::zero(), 'points' => Dec::zero()]];
        $objectives = [];
        foreach ($planTrace['objectives'] as $row) {
            $kind = $kinds[$row['objective_id']] ?? MainStrategy::SECTOR;
            $parts[$kind]['weight'] = $parts[$kind]['weight']->plus(Dec::of($row['weight']));
            $parts[$kind]['points'] = $parts[$kind]['points']->plus(Dec::of($row['contribution']));
            $objectives[] = ['code' => $row['code'], 'title_en' => $row['title_en'], 'title_am' => $row['title_am'], 'kind' => $kind, 'weight' => $row['weight'], 'score' => $row['score']];
        }
        $reported = $planTrace['score'] !== null;
        $sector = $reported ? Dec::pct($parts[MainStrategy::SECTOR]['points'], $parts[MainStrategy::SECTOR]['weight']) : null;
        $hasInstitutional = $parts[MainStrategy::INSTITUTIONAL]['weight']->isGreaterThan(0);
        $institutional = $reported && $hasInstitutional ? Dec::pct($parts[MainStrategy::INSTITUTIONAL]['points'], $parts[MainStrategy::INSTITUTIONAL]['weight']) : null;

        $split = $this->settings->goalWeightSplit();
        $sectorWeight = $hasInstitutional ? $split['sector'] : 100;
        $institutionalWeight = 100 - $sectorWeight;
        $fieldShare = $this->settings->fieldVerificationWeight();
        $field = Dec::of($assessment->field_score);
        $deductions = $this->reports->deductions($cycle, $assessment->organization_id, $cutoff);
        $deduction = Dec::of($deductions['total']);

        $sectorResult = null;
        $before = null;
        $final = null;
        // Nothing is made up: without reported results, or without the field result where it counts, there is no score yet.
        if ($sector !== null && ($fieldShare === 0 || $field !== null)) {
            $sectorResult = $this->share($sector, 100 - $fieldShare)->plus($this->share($field ?? Dec::zero(), $fieldShare));
            $before = $this->share($sectorResult, $sectorWeight)->plus($this->share($institutional ?? Dec::zero(), $institutionalWeight));
            $final = Dec::max($before->minus($deduction), Dec::zero());
        }
        $band = $final === null ? null : $this->band($final);

        $assessment->forceFill([
            'sector_score' => Dec::str($sector),
            'institutional_score' => Dec::str($institutional),
            'late_deduction' => Dec::str($deduction, 2),
            'final_score' => Dec::str($final),
            'rating_band_id' => $band?->getKey(),
            'level_en' => $band?->label_en,
            'level_am' => $band?->label_am,
            'calculated_at' => now(),
            'trace_json' => [
                'plan_id' => $plan->getKey(),
                'as_of' => $asOf->toDateString(),
                'cutoff' => $cutoff->toDateString(),
                'weights' => ['sector' => $sectorWeight, 'institutional' => $institutionalWeight, 'field' => $fieldShare],
                'sector_score' => Dec::str($sector, 2),
                'institutional_score' => Dec::str($institutional, 2),
                'field_score' => Dec::str($field, 2),
                'sector_result' => Dec::str($sectorResult, 2),
                'before_deduction' => Dec::str($before, 2),
                'deduction' => $deductions,
                'final_score' => Dec::str($final, 2),
                'objectives' => $objectives,
            ],
        ]);
    }

    private function share(BigDecimal $value, int $percent): BigDecimal
    {
        return $value->multipliedBy($percent)->dividedBy(100, 10, RoundingMode::HalfUp);
    }

    /**
     * Sector or institutional work, for each objective of the plan, read from
     * the main strategy its goal was registered under.
     *
     * @return array<string, string> objective id => kind
     */
    private function objectiveKinds(PerformancePlan $plan): array
    {
        $objectives = PerformanceObjective::query()->where('performance_plan_id', $plan->getKey())->with('strategicGoal:id,strategy_id')->get(['id', 'strategic_goal_id']);
        $strategyIds = $objectives->map(fn (PerformanceObjective $o) => $o->strategicGoal?->strategy_id)->filter()->unique();
        $kinds = Strategy::query()->whereIn('id', $strategyIds)->with('mainStrategy:id,category')->get(['id', 'main_strategy_id'])
            ->mapWithKeys(fn (Strategy $strategy) => [$strategy->getKey() => $strategy->mainStrategy?->category ?? MainStrategy::SECTOR]);

        return $objectives->mapWithKeys(fn (PerformanceObjective $o) => [$o->getKey() => $kinds[$o->strategicGoal?->strategy_id] ?? MainStrategy::SECTOR])->all();
    }

    private function band(BigDecimal $score): ?PerformanceRatingBand
    {
        $scale = PerformanceRatingScale::query()->where('scale_type', 'INSTITUTION')->where('is_active', true)->orderByDesc('is_default')->first();
        $rounded = BigDecimal::of(Dec::str($score));

        return $scale?->bands()->get()->first(function (PerformanceRatingBand $band) use ($rounded): bool {
            $min = Dec::of($band->min_score);
            $max = Dec::of($band->max_score);

            return ($min === null || $rounded->isGreaterThanOrEqualTo($min)) && ($max === null || $rounded->isLessThanOrEqualTo($max));
        });
    }

    private function assertDraft(InstitutionAssessment $assessment): void
    {
        if ($assessment->status !== InstitutionAssessment::DRAFT) {
            throw ValidationException::withMessages(['assessment' => __('performance.directive.assessment_locked')]);
        }
    }
}
