<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\AuditEventType;
use App\Models\Position;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Domain\Enums\CascadeMode;
use Modules\Performance\Domain\Enums\CascadeType;
use Modules\Performance\Domain\Enums\KpiAggregation;
use Modules\Performance\Domain\Enums\KpiMeasurementType;
use Modules\Performance\Domain\Enums\ObjectiveType;
use Modules\Performance\Domain\Models\KpiTarget;
use Modules\Performance\Domain\Models\PerformanceCascade;
use Modules\Performance\Domain\Models\PerformanceObjective;
use Modules\Performance\Domain\Models\PerformancePlan;

/**
 * Objective cascading (docs/epms-cascade-rules.md §2).
 *
 * A parent objective flows only into a DIRECT child plan (the plan whose
 * parent_plan_id is the objective's plan), so cascades follow the real
 * structure and can never loop. The child is not forced to copy:
 *
 *   ACCEPT      same wording, optionally its KPI targets (linked as
 *               contribution: child target.parent_target_id = parent target)
 *   CUSTOMIZE   own wording, still linked
 *   SPLIT       several child objectives, each linked
 *   CONTRIBUTE  a child objective that contributes a share
 *
 * A mandatory parent objective cannot be declined; an optional one can, with
 * a reason (recorded as a REJECTED child objective, so the decision is visible).
 */
final class PlanCascadeService
{
    public function __construct(
        private readonly EpmsAccess $access,
        private readonly EpmsAudit $audit,
        private readonly PerformanceCascadeService $traceability,
    ) {}

    /**
     * @param  array<string, mixed>  $options  title_en, title_am, description_en, code, weight,
     *                                         contribution_weight, copy_targets (bool), share_percent (this plan's part of the parent objective), parts (SPLIT: list of {code,title_en,title_am,weight})
     * @return list<PerformanceObjective>
     */
    public function cascade(PerformanceObjective $parentObjective, PerformancePlan $childPlan, CascadeMode $mode, array $options, User $actor): array
    {
        $this->assertCascadable($parentObjective, $childPlan, $actor);

        if ($mode === CascadeMode::LocalOnly) {
            throw ValidationException::withMessages(['mode' => __('performance.errors.local_is_not_cascade')]);
        }

        if ($mode !== CascadeMode::Split && $childPlan->objectives()->where('parent_objective_id', $parentObjective->getKey())->exists()) {
            throw ValidationException::withMessages(['objective' => __('performance.errors.already_cascaded')]);
        }

        return DB::transaction(function () use ($parentObjective, $childPlan, $mode, $options, $actor): array {
            $parts = $mode === CascadeMode::Split
                ? array_values((array) ($options['parts'] ?? []))
                : [$options];

            if ($parts === []) {
                throw ValidationException::withMessages(['parts' => __('performance.errors.split_needs_parts')]);
            }

            $created = [];
            foreach ($parts as $index => $part) {
                $customWording = in_array($mode, [CascadeMode::Customize, CascadeMode::Split, CascadeMode::Contribute], true);
                if ($customWording && empty($part['title_en'])) {
                    throw ValidationException::withMessages(['title_en' => __('performance.errors.title_required')]);
                }

                $code = $part['code'] ?? $this->nextCode($childPlan, $parentObjective->code, $index);
                if ($childPlan->objectives()->where('code', $code)->exists()) {
                    throw ValidationException::withMessages(['code' => __('performance.errors.code_taken')]);
                }

                // The part of the parent objective this plan carries (ADR 0065).
                // A split has its own parts, so it takes no share.
                $share = $mode === CascadeMode::Split ? null : $this->shareFor($parentObjective, $childPlan, $options);

                $child = $childPlan->objectives()->create([
                    ...$this->traceability->links($childPlan, ['weight' => $part['weight'] ?? $parentObjective->weight, 'position_service_id' => $part['position_service_id'] ?? null], $parentObjective),
                    'parent_objective_id' => $parentObjective->getKey(),
                    'code' => $code,
                    'title_en' => $customWording ? $part['title_en'] : $parentObjective->title_en,
                    'title_am' => $customWording ? ($part['title_am'] ?? null) : $parentObjective->title_am,
                    'description_en' => $customWording ? ($part['description_en'] ?? null) : $parentObjective->description_en,
                    'description_am' => $customWording ? ($part['description_am'] ?? null) : $parentObjective->description_am,
                    'objective_type' => ObjectiveType::Inherited->value,
                    'cascade_mode' => $mode->value,
                    'is_mandatory' => $parentObjective->is_mandatory,
                    'weight' => $part['weight'] ?? $parentObjective->weight,
                    'priority' => $parentObjective->priority,
                    'sort_order' => (int) $childPlan->objectives()->max('sort_order') + 1,
                ]);

                PerformanceCascade::query()->create([
                    'cycle_id' => $childPlan->cycle_id,
                    'parent_plan_id' => $parentObjective->performance_plan_id,
                    'child_plan_id' => $childPlan->getKey(),
                    'parent_objective_id' => $parentObjective->getKey(),
                    'child_objective_id' => $child->getKey(),
                    'source_level' => $parentObjective->plan->plan_type->value,
                    'target_level' => $childPlan->plan_type->value,
                    'organization_id' => $childPlan->organization_id,
                    'organization_unit_id' => $childPlan->organization_unit_id,
                    'position_id' => $childPlan->position_id,
                    'cascade_type' => match ($mode) {
                        CascadeMode::Accept => CascadeType::Inherited,
                        CascadeMode::Customize => CascadeType::Customized,
                        CascadeMode::Split => CascadeType::Split,
                        default => CascadeType::Contribution,
                    },
                    'contribution_weight' => $share ?? ($part['contribution_weight'] ?? null),
                    'created_by' => $actor->getKey(),
                ]);

                if (($options['copy_targets'] ?? true) && in_array($mode, [CascadeMode::Accept, CascadeMode::Customize], true)) {
                    $this->copyTargets($parentObjective, $child, $childPlan, $share);
                }

                $created[] = $child;
            }

            $this->audit->record(AuditEventType::PerformanceCascaded, $actor, $childPlan, [
                'parent_objective' => $parentObjective->code,
                'mode' => $mode->value,
                'child_objectives' => array_map(fn (PerformanceObjective $o): string => $o->code, $created),
            ]);

            return $created;
        });
    }

    /** Decline an optional parent objective, with a recorded reason. */
    public function decline(PerformanceObjective $parentObjective, PerformancePlan $childPlan, string $reason, User $actor): PerformanceObjective
    {
        $this->assertCascadable($parentObjective, $childPlan, $actor);

        if ($parentObjective->is_mandatory) {
            throw ValidationException::withMessages(['objective' => __('performance.errors.mandatory_cannot_be_declined')]);
        }
        if ($childPlan->objectives()->where('parent_objective_id', $parentObjective->getKey())->exists()) {
            throw ValidationException::withMessages(['objective' => __('performance.errors.already_cascaded')]);
        }

        $declined = $childPlan->objectives()->create([
            'parent_objective_id' => $parentObjective->getKey(),
            'code' => $this->nextCode($childPlan, $parentObjective->code, 0),
            'title_en' => $parentObjective->title_en,
            'title_am' => $parentObjective->title_am,
            'objective_type' => ObjectiveType::Inherited->value,
            'cascade_mode' => CascadeMode::Accept->value,
            'weight' => 0,
            'rejection_reason' => $reason,
        ]);
        $declined->forceFill(['status' => 'REJECTED'])->save();

        $this->audit->record(AuditEventType::PerformanceCascaded, $actor, $childPlan, ['declined_objective' => $parentObjective->code], null, $reason);

        return $declined;
    }

    private function assertCascadable(PerformanceObjective $parentObjective, PerformancePlan $childPlan, User $actor): void
    {
        $this->access->authorize($this->access->canPlan($actor, 'performance_objectives.manage', $childPlan->organization_id, $childPlan->organization_unit_id));

        $parentPlan = $parentObjective->plan;
        if ($parentPlan->getKey() === $childPlan->getKey() || $this->isAncestor($childPlan, $parentPlan)) {
            throw ValidationException::withMessages(['plan' => __('performance.errors.circular_cascade')]);
        }
        if ($childPlan->parent_plan_id !== $parentPlan->getKey()) {
            throw ValidationException::withMessages(['plan' => __('performance.errors.not_direct_child')]);
        }
        if ($parentPlan->status !== PlanStatus::Published || $parentObjective->status !== 'ACTIVE') {
            throw ValidationException::withMessages(['plan' => __('performance.errors.parent_not_published')]);
        }
        if (! PerformancePlanService::isEditable($childPlan)) {
            throw ValidationException::withMessages(['plan' => __('performance.errors.plan_locked')]);
        }
    }

    /** True when $candidate is $plan or one of $plan's ancestors (walks parent_plan_id). */
    private function isAncestor(PerformancePlan $candidate, PerformancePlan $plan): bool
    {
        $seen = [];
        $current = $plan->parentPlan;
        while ($current !== null && ! in_array($current->getKey(), $seen, true)) {
            if ($current->getKey() === $candidate->getKey()) {
                return true;
            }
            $seen[] = $current->getKey();
            $current = $current->parentPlan;
        }

        return false;
    }

    /**
     * The part of a parent objective a child plan would carry, in percent.
     *
     * The parent hands an objective down to several plans and says how much
     * of it each one carries: 30, 30 and 40 for three positions. Inside its
     * own plan each of them still weighs its work out of 100.
     *
     * @return array{given: float, suggested: float, targets: list<array{kpi_code: string, kpi_name_en: string, kpi_name_am: ?string, value: float, handed_down: float, whole: bool}>}
     */
    public function share(PerformanceObjective $parentObjective, PerformancePlan $childPlan): array
    {
        // How many plans are expected to share the objective. Child plans are
        // written one after another, so for positions the unit's positions are
        // counted, not only the plans that exist so far.
        $siblings = max(1, $this->livePlans()->where('parent_plan_id', $parentObjective->performance_plan_id)->count());
        if ($childPlan->position_id !== null && $childPlan->organization_unit_id !== null) {
            $siblings = max($siblings, Position::query()->where('organization_unit_id', $childPlan->organization_unit_id)->where('is_active', true)->count());
        }
        $left = 100 - $given = (float) $this->cascadesOf($parentObjective)->where('child_plan_id', '!=', $childPlan->getKey())->sum('contribution_weight');
        $equal = round(100 / $siblings, 2);
        $others = $this->cascadesOf($parentObjective)->where('child_plan_id', '!=', $childPlan->getKey())->whereNotNull('contribution_weight');
        $taken = (clone $others)->distinct()->count('child_plan_id');

        $targets = [];
        foreach ($parentObjective->targets()->with('kpi')->get() as $target) {
            if ($this->isDivided($target)) {
                $targets[] = [
                    'kpi_code' => (string) $target->kpi->code, 'kpi_name_en' => (string) $target->kpi->name_en, 'kpi_name_am' => $target->kpi->name_am,
                    'value' => (float) $target->target_value,
                    // What the other plans already took, and whether the KPI counts whole things.
                    'handed_down' => $this->handedDown($target, $childPlan),
                    'whole' => $this->isWhole($target),
                ];
            }
        }

        return [
            'given' => round($given, 4),
            // An equal part; the last plan takes what is left, so three plans get
            // 33.33, 33.33 and 33.34. When nothing is left the equal part is still
            // offered: the plan page then says the parts exceed 100.
            'suggested' => round($left <= 0 ? $equal : ($taken >= $siblings - 1 ? $left : min($equal, $left)), 2),
            // Targets that add up: the plan takes this part of each. A rate or a
            // quality level is the same for everyone and is taken whole.
            'targets' => $targets,
        ];
    }

    /**
     * Objectives of a plan whose parts in the child plans do not add up to
     * 100. Shown on the plan; it does not block anything, because the child
     * plans are usually written one after another.
     *
     * @return list<string>
     */
    public function shareNotes(PerformancePlan $plan): array
    {
        $notes = [];
        foreach ($plan->objectives()->where('status', 'ACTIVE')->orderBy('sort_order')->get() as $objective) {
            $cascades = $this->cascadesOf($objective)->whereNotNull('contribution_weight');
            $plans = (clone $cascades)->distinct()->count('child_plan_id');
            if ($plans === 0) {
                continue;
            }
            $given = (float) $cascades->sum('contribution_weight');
            if (abs($given - 100) > 0.0001) {
                $notes[] = __('performance.errors.shares_do_not_add_up', ['objective' => $objective->code, 'given' => $this->number($given), 'plans' => $plans]);
            }
        }

        return $notes;
    }

    /** @param  array<string, mixed>  $options */
    private function shareFor(PerformanceObjective $parentObjective, PerformancePlan $childPlan, array $options): float
    {
        $share = $options['share_percent'] ?? ($options['contribution_weight'] ?? null);
        $share = is_numeric($share) ? (float) $share : $this->share($parentObjective, $childPlan)['suggested'];
        if ($share <= 0 || $share > 100) {
            throw ValidationException::withMessages(['share_percent' => __('performance.errors.share_out_of_range')]);
        }

        return round($share, 4);
    }

    /** Cascades of an objective into plans that are still in use. */
    private function cascadesOf(PerformanceObjective $objective)
    {
        return PerformanceCascade::query()
            ->where('parent_objective_id', $objective->getKey())
            ->whereIn('child_plan_id', $this->livePlans()->select('id'));
    }

    private function livePlans()
    {
        return PerformancePlan::query()->whereNotIn('status', [PlanStatus::Superseded->value]);
    }

    /** A target that adds up (30 repairs) is divided; a rate or a level is not. */
    private function isDivided(KpiTarget $target): bool
    {
        return $target->kpi?->aggregation_method === KpiAggregation::Sum
            && $target->target_value !== null
            && (float) $target->target_value > 0;
    }

    /** A count of whole things (repairs, people served) is handed down in whole numbers. */
    private function isWhole(KpiTarget $target): bool
    {
        return $target->kpi?->measurement_type === KpiMeasurementType::Count;
    }

    /** What the other plans in use already took of a target. */
    private function handedDown(KpiTarget $target, PerformancePlan $childPlan): float
    {
        return (float) KpiTarget::query()
            ->where('parent_target_id', $target->getKey())->where('is_current', true)
            ->where('performance_plan_id', '!=', $childPlan->getKey())
            ->whereIn('performance_plan_id', $this->livePlans()->select('id'))
            ->sum('target_value');
    }

    /**
     * The part of a target that adds up: 30 repairs at 40% is 12. A count is
     * rounded to whole numbers, and the plan that completes the 100% takes what
     * is left, so the parts add up to the target exactly (10, 10 and 10, not
     * 9.999, 9.999 and 10.002).
     */
    private function part(KpiTarget $target, PerformancePlan $childPlan, float $share, bool $closes): float
    {
        $whole = (float) $target->target_value;
        if ($closes) {
            $left = round($whole - $this->handedDown($target, $childPlan), 4);
            if ($left > 0) {
                return $left;
            }
        }
        $part = round($whole * $share / 100, $this->isWhole($target) ? 0 : 4);

        return $part > 0 ? $part : round($whole * $share / 100, 4);
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    private function copyTargets(PerformanceObjective $parent, PerformanceObjective $child, PerformancePlan $childPlan, ?float $share): void
    {
        $closes = $share !== null
            && abs((float) $this->cascadesOf($parent)->where('child_plan_id', '!=', $childPlan->getKey())->sum('contribution_weight') + $share - 100) < 0.005;

        foreach ($parent->targets()->with('kpi')->get() as $target) {
            $copy = $target->replicate(['amended_from_id', 'version_no', 'is_current', 'amendment_reason']);
            $copy->unsetRelation('kpi');
            $copy->forceFill([
                'performance_plan_id' => $childPlan->getKey(),
                'objective_id' => $child->getKey(),
                // Contribution lineage: this target's actuals roll up into the parent's.
                'parent_target_id' => $target->getKey(),
                'version_no' => 1,
                'is_current' => true,
            ]);

            // A target that adds up is divided by the share; what goes with it
            // (baseline, minimum, stretch, period targets) follows in proportion.
            $ratio = 1.0;
            if ($share !== null && $this->isDivided($target)) {
                $part = $this->part($target, $childPlan, $share, $closes);
                $ratio = $part / (float) $target->target_value;
            }
            if ($ratio !== 1.0) {
                $copy->target_value = $part;
                foreach (['baseline_value', 'minimum_acceptable_value', 'stretch_target'] as $field) {
                    if ($copy->{$field} !== null) {
                        $copy->{$field} = round((float) $copy->{$field} * $ratio, 4);
                    }
                }
            }
            $copy->save();

            foreach ($target->periodTargets()->get() as $period) {
                $part = $period->replicate()->forceFill(['kpi_target_id' => $copy->getKey()]);
                if ($ratio !== 1.0 && $part->target_value !== null) {
                    $part->target_value = round((float) $part->target_value * $ratio, 4);
                }
                $part->save();
            }
        }
    }

    private function nextCode(PerformancePlan $plan, string $base, int $index): string
    {
        $suffix = $index + 1;
        do {
            $code = "{$base}.{$suffix}";
            $suffix++;
        } while ($plan->objectives()->where('code', $code)->exists());

        return $code;
    }
}
