<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\AuditEventType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Support\Math\Dec;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Domain\Enums\KpiAggregation;
use Modules\Performance\Domain\Enums\KpiDirection;
use Modules\Performance\Domain\Enums\ObjectiveType;
use Modules\Performance\Domain\Enums\PlanType;
use Modules\Performance\Domain\Models\Kpi;
use Modules\Performance\Domain\Models\KpiTarget;
use Modules\Performance\Domain\Models\PerformanceCascade;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformanceObjective;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\StrategicGoal;

/**
 * Organization, unit and position plans (docs/epms-cascade-rules.md).
 *
 * Structure follows the real organization-unit tree, to any depth: a unit
 * plan's parent is the plan of its nearest planned ancestor (or the
 * organization plan); a position plan's parent is its unit's plan.
 *
 * Only a DRAFT plan is editable. A published plan is changed by creating a
 * new version; agreements and results stay linked to the version they used.
 */
final class PerformancePlanService
{
    public function __construct(private readonly EpmsAccess $access, private readonly EpmsAudit $audit, private readonly StrategicPlanningService $strategicPlanning, private readonly PerformanceCascadeService $traceability, private readonly PerformanceNotifier $notifier) {}

    public static function isEditable(PerformancePlan $plan): bool
    {
        return $plan->status === PlanStatus::Draft && ! PerformanceCycleService::isReadOnly($plan->cycle);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor): PerformancePlan
    {
        $type = PlanType::from($data['plan_type']);

        /** @var PerformanceCycle $cycle */
        $cycle = PerformanceCycle::query()->findOrFail($data['cycle_id']);
        if (PerformanceCycleService::isReadOnly($cycle)) {
            throw ValidationException::withMessages(['cycle_id' => __('performance.errors.cycle_read_only')]);
        }
        if ($cycle->organization_id !== null && $cycle->organization_id !== $data['organization_id']) {
            throw ValidationException::withMessages(['cycle_id' => __('performance.errors.cycle_other_organization')]);
        }

        $unitId = $data['organization_unit_id'] ?? null;
        $positionId = $data['position_id'] ?? null;

        if ($type === PlanType::Organization) {
            $unitId = $positionId = null;
        }
        if ($type === PlanType::Position) {
            $position = Position::query()->find($positionId);
            if ($position === null || $position->organization_id !== $data['organization_id']) {
                throw ValidationException::withMessages(['position_id' => __('performance.errors.position_outside_organization')]);
            }
            $unitId = $position->organization_unit_id;
        }
        if ($type === PlanType::Unit) {
            $positionId = null;
            if ($unitId === null || ! OrganizationUnit::query()->whereKey($unitId)->where('organization_id', $data['organization_id'])->exists()) {
                throw ValidationException::withMessages(['organization_unit_id' => __('performance.errors.unit_outside_organization')]);
            }
        }

        $this->access->authorize($this->access->canPlan($actor, 'performance_plans.create', $data['organization_id'], $unitId));
        if ($type === PlanType::Position && $unitId === null) {
            throw ValidationException::withMessages(['position_id' => __('performance.validation.position_unit_required')]);
        }
        $parent = $this->resolveParent($type, $cycle->getKey(), $data['organization_id'], $unitId, $data['parent_plan_id'] ?? null);

        $duplicate = PerformancePlan::query()
            ->where('cycle_id', $cycle->getKey())->where('plan_type', $type->value)
            ->where('organization_id', $data['organization_id'])
            ->where('organization_unit_id', $unitId)->where('position_id', $positionId)
            ->whereNotIn('status', [PlanStatus::Superseded->value, PlanStatus::Closed->value])
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['plan_type' => __('performance.errors.plan_exists')]);
        }

        $plan = new PerformancePlan([
            'cycle_id' => $cycle->getKey(),
            'plan_type' => $type,
            'organization_id' => $data['organization_id'],
            'organization_unit_id' => $unitId,
            'position_id' => $positionId,
            'parent_plan_id' => $parent?->getKey(),
            'title' => $data['title'],
            'effective_from' => $data['effective_from'] ?? $cycle->start_date,
            'effective_to' => $data['effective_to'] ?? $cycle->end_date,
        ]);
        $plan->forceFill(['lineage_key' => (string) Str::uuid7(), 'version_no' => 1, 'status' => PlanStatus::Draft, 'created_by' => $actor->getKey()])->save();

        $this->audit->record(AuditEventType::PerformancePlanCreated, $actor, $plan, $plan->only(['plan_type', 'cycle_id', 'organization_unit_id', 'position_id', 'parent_plan_id']));

        return $plan;
    }

    /**
     * The parent plan must be the published plan one level up in the real
     * structure: organization → nearest planned ancestor unit → position.
     */
    private function resolveParent(PlanType $type, string $cycleId, string $organizationId, ?string $unitId, ?string $requestedParentId): ?PerformancePlan
    {
        if ($type === PlanType::Organization) {
            return null;
        }

        $parent = $requestedParentId !== null ? PerformancePlan::query()->find($requestedParentId) : null;
        if ($parent === null) {
            throw ValidationException::withMessages(['parent_plan_id' => __('performance.errors.parent_required')]);
        }
        if ($parent->status !== PlanStatus::Published || $parent->cycle_id !== $cycleId || $parent->organization_id !== $organizationId) {
            throw ValidationException::withMessages(['parent_plan_id' => __('performance.errors.parent_not_published')]);
        }

        if ($type === PlanType::Position) {
            $valid = $parent->plan_type === PlanType::Unit && $parent->organization_unit_id === $unitId;
        } else {
            $ancestors = $this->unitAncestors($unitId);
            $valid = $parent->plan_type === PlanType::Organization
                || $parent->plan_type === PlanType::Unit && in_array($parent->organization_unit_id, $ancestors, true);
        }

        if (! $valid) {
            throw ValidationException::withMessages(['parent_plan_id' => __('performance.errors.parent_structure')]);
        }

        return $parent;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function periodWithinCycle(PerformancePlan $plan, ?string $from, ?string $to): array
    {
        $cycle = $plan->cycle;
        $start = Carbon::parse($from ?? $cycle->start_date);
        $end = Carbon::parse($to ?? $cycle->end_date);
        if ($start->lt($cycle->start_date) || $end->gt($cycle->end_date) || $end->lt($start)) {
            throw ValidationException::withMessages(['period_start' => __('performance.errors.period_outside_cycle')]);
        }

        return [$start, $end];
    }

    private function assertParentTarget(PerformancePlan $plan, string $kpiId, ?string $parentTargetId, ?PerformanceObjective $objective = null): void
    {
        if ($parentTargetId === null || $parentTargetId === '') {
            return;
        }
        $parentTarget = KpiTarget::query()->find($parentTargetId);
        if ($parentTarget === null || $parentTarget->performance_plan_id !== $plan->parent_plan_id || $parentTarget->kpi_id !== $kpiId
            || ($objective?->parent_objective_id !== null && $parentTarget->objective_id !== $objective->parent_objective_id)) {
            throw ValidationException::withMessages(['parent_target_id' => __('performance.errors.parent_target_invalid')]);
        }
    }

    /** @return list<string> ancestor unit ids, nearest first (cycle-safe) */
    private function unitAncestors(?string $unitId): array
    {
        $ancestors = [];
        $current = $unitId !== null ? OrganizationUnit::query()->find($unitId) : null;
        while ($current !== null && $current->parent_unit_id !== null && ! in_array($current->parent_unit_id, $ancestors, true)) {
            $ancestors[] = $current->parent_unit_id;
            $current = OrganizationUnit::query()->find($current->parent_unit_id);
        }

        return $ancestors;
    }

    // ── Objectives ───────────────────────────────────────────────────────

    /** @param array<string, mixed> $data */
    public function addObjective(PerformancePlan $plan, array $data, User $actor): PerformanceObjective
    {
        $this->assertEditable($plan, $actor);
        $this->assertStrategicGoal($plan, $data['strategic_goal_id'] ?? null);
        $parent = ! empty($data['parent_objective_id']) ? PerformanceObjective::query()->findOrFail($data['parent_objective_id']) : null;
        $links = $this->traceability->links($plan, $data, $parent);

        if ($plan->objectives()->where('code', $data['code'])->exists()) {
            throw ValidationException::withMessages(['code' => __('performance.errors.code_taken')]);
        }

        $objective = $plan->objectives()->create([
            ...$data,
            ...$links,
            // An empty priority means "no priority": the column's default, not NULL.
            'priority' => $data['priority'] ?? 0,
            'objective_type' => $data['objective_type'] ?? ObjectiveType::Local->value,
            'cascade_mode' => $parent !== null ? 'CONTRIBUTE' : 'LOCAL_ONLY',
            'parent_objective_id' => $parent?->getKey(),
        ]);

        $this->audit->record(AuditEventType::PerformanceObjectiveChanged, $actor, $plan, ['added_objective' => $objective->code, 'weight' => $objective->weight]);

        return $objective;
    }

    /** @param array<string, mixed> $data */
    public function updateObjective(PerformanceObjective $objective, array $data, User $actor): PerformanceObjective
    {
        $this->assertEditable($objective->plan, $actor);
        if (array_key_exists('strategic_goal_id', $data)) {
            $this->assertStrategicGoal($objective->plan, $data['strategic_goal_id']);
        }
        $old = $objective->only(array_keys($data));
        // Lineage and inherited obligations are not editable here.
        unset($data['parent_objective_id'], $data['source_objective_id'], $data['is_mandatory'], $data['cascade_mode']);
        $context = [...$objective->only(['strategic_goal_id', 'strategic_goal_allocation_id', 'position_service_id', 'weight', 'absolute_weight_percent']), ...$data];
        $data = [...$data, ...$this->traceability->links($objective->plan, $context, $objective->parentObjective, $objective)];
        if (array_key_exists('priority', $data)) {
            $data['priority'] ??= 0;
        }
        $objective->fill($data)->save();
        $this->audit->record(AuditEventType::PerformanceObjectiveChanged, $actor, $objective->plan, ['objective' => $objective->code, ...$data], $old);

        return $objective;
    }

    public function removeObjective(PerformanceObjective $objective, User $actor): void
    {
        $this->assertEditable($objective->plan, $actor);
        if ($objective->parent_objective_id !== null && $objective->parentObjective?->is_mandatory) {
            throw ValidationException::withMessages(['objective' => __('performance.errors.mandatory_cannot_be_removed')]);
        }
        $this->audit->record(AuditEventType::PerformanceObjectiveChanged, $actor, $objective->plan, ['removed_objective' => $objective->code]);
        $objective->delete();
    }

    // ── Targets ──────────────────────────────────────────────────────────

    /** @param array<string, mixed> $data */
    public function addTarget(PerformanceObjective $objective, array $data, User $actor): KpiTarget
    {
        $plan = $objective->plan;
        $this->assertEditable($plan, $actor);

        /** @var Kpi $kpi */
        $kpi = Kpi::query()->where('is_active', true)->findOrFail($data['kpi_id']);
        if ($kpi->organization_id !== null && $kpi->organization_id !== $plan->organization_id) {
            throw ValidationException::withMessages(['kpi_id' => __('performance.errors.kpi_other_organization')]);
        }
        // One current target per KPI and objective: a second one would count the KPI twice.
        if ($objective->targets()->where('kpi_id', $kpi->getKey())->exists()) {
            throw ValidationException::withMessages(['kpi_id' => __('performance.errors.kpi_already_targeted')]);
        }

        [$start, $end] = $this->periodWithinCycle($plan, $data['period_start'] ?? null, $data['period_end'] ?? null);
        $this->assertParentTarget($plan, $kpi->getKey(), $data['parent_target_id'] ?? null, $objective);

        $target = $objective->targets()->create([
            ...$data,
            'kpi_id' => $kpi->getKey(),
            'performance_plan_id' => $plan->getKey(),
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'period_type' => $data['period_type'] ?? $kpi->frequency->value,
        ]);

        $this->audit->record(AuditEventType::KpiTargetChanged, $actor, $plan, ['added_target' => $kpi->code, 'target_value' => $target->target_value, 'weight' => $target->weight]);

        return $target;
    }

    /** @param array<string, mixed> $data */
    public function updateTarget(KpiTarget $target, array $data, User $actor): KpiTarget
    {
        $this->assertEditable($target->plan, $actor);
        unset($data['kpi_id'], $data['performance_plan_id'], $data['objective_id'], $data['amended_from_id'], $data['version_no'], $data['is_current']);
        // A cleared period type keeps the current one (the column has no "none").
        if (array_key_exists('period_type', $data) && $data['period_type'] === null) {
            unset($data['period_type']);
        }

        // Same rules as addTarget(): the period stays inside the cycle and a
        // contribution link may only point at the parent plan's target for the same KPI.
        [$start, $end] = $this->periodWithinCycle($target->plan, $data['period_start'] ?? $target->period_start->toDateString(), $data['period_end'] ?? $target->period_end->toDateString());
        $data['period_start'] = $start->toDateString();
        $data['period_end'] = $end->toDateString();
        if (array_key_exists('parent_target_id', $data)) {
            $this->assertParentTarget($target->plan, $target->kpi_id, $data['parent_target_id'], $target->objective);
        }
        $old = $target->only(array_keys($data));
        $target->fill($data)->save();
        $this->audit->record(AuditEventType::KpiTargetChanged, $actor, $target->plan, ['target' => $target->getKey(), ...$data], $old);

        return $target;
    }

    public function removeTarget(KpiTarget $target, User $actor): void
    {
        $this->assertEditable($target->plan, $actor);
        $this->audit->record(AuditEventType::KpiTargetChanged, $actor, $target->plan, ['removed_target' => $target->getKey()]);
        $target->delete();
    }

    // ── Validation & workflow ────────────────────────────────────────────

    /** @return list<string> human-readable problems; empty = publishable */
    public function validate(PerformancePlan $plan): array
    {
        $errors = [];
        if ($plan->plan_type === PlanType::Organization && StrategicGoal::query()->where('cycle_id', $plan->cycle_id)->where('organization_id', $plan->organization_id)->exists()) {
            $errors = [...$errors, ...$this->strategicPlanning->organizationReadiness($plan->cycle_id, $plan->organization_id, $plan)['problems']];
        }
        $objectives = $plan->objectives()->with(['targets.kpi'])->get();
        $active = $objectives->where('status', 'ACTIVE');

        if ($active->isEmpty()) {
            $errors[] = __('performance.validation.no_objectives');
        }

        $objectiveWeight = Dec::sum($active->map(fn ($o) => Dec::of($o->weight)));
        if ($active->isNotEmpty() && ! $objectiveWeight->isEqualTo(100)) {
            $errors[] = __('performance.validation.objective_weights', ['total' => Dec::str($objectiveWeight, 2)]);
        }

        foreach ($active as $objective) {
            $targets = $objective->targets;
            if ($targets->isEmpty()) {
                $errors[] = __('performance.validation.objective_without_target', ['code' => $objective->code]);

                continue;
            }
            $weight = Dec::sum($targets->map(fn ($t) => Dec::of($t->weight)));
            if (! $weight->isEqualTo(100)) {
                $errors[] = __('performance.validation.target_weights', ['code' => $objective->code, 'total' => Dec::str($weight, 2)]);
            }
            foreach ($targets as $target) {
                $problem = $this->targetProblem($target);
                if ($problem !== null) {
                    $errors[] = __('performance.validation.target_invalid', ['code' => $objective->code, 'kpi' => $target->kpi?->code, 'problem' => $problem]);
                }
            }
        }

        if ($plan->plan_type !== PlanType::Organization) {
            $parent = $plan->parentPlan;
            if ($parent === null || $parent->status !== PlanStatus::Published) {
                $errors[] = __('performance.validation.parent_not_published');
            } else {
                foreach ($parent->objectives()->where('is_mandatory', true)->where('status', 'ACTIVE')->get() as $mandatory) {
                    $goal = $this->traceability->goalFor($mandatory);
                    if ($goal !== null && ! $this->traceability->hasResponsibility($plan, $goal)) {
                        continue;
                    }
                    $covered = $active->contains(fn ($o) => $o->parent_objective_id === $mandatory->getKey());
                    if (! $covered) {
                        $errors[] = __('performance.validation.mandatory_not_cascaded', ['code' => $mandatory->code]);
                    }
                }
            }
            if ($this->hasCircularParent($plan)) {
                $errors[] = __('performance.validation.circular');
            }
        }

        if ($plan->effective_from !== null && $plan->effective_to !== null && $plan->effective_to->lt($plan->effective_from)) {
            $errors[] = __('performance.validation.effective_dates');
        }

        return $errors;
    }

    private function assertStrategicGoal(PerformancePlan $plan, ?string $goalId): void
    {
        if ($goalId === null || $goalId === '') {
            return;
        }
        $valid = StrategicGoal::query()->whereKey($goalId)->where('cycle_id', $plan->cycle_id)
            ->where('organization_id', $plan->organization_id)->exists();
        if (! $valid) {
            throw ValidationException::withMessages(['strategic_goal_id' => __('performance.validation.goal_outside_plan')]);
        }
    }

    private function targetProblem(KpiTarget $target): ?string
    {
        $kpi = $target->kpi;
        if ($kpi === null || ! $kpi->is_active) {
            return __('performance.validation.kpi_inactive');
        }

        $hasValue = $target->target_value !== null
            || ($target->target_numerator !== null && $target->target_denominator !== null && ! Dec::of($target->target_denominator)->isZero());

        return match ($kpi->direction) {
            KpiDirection::HigherIsBetter => $hasValue && (Dec::of($target->target_value)?->isPositive() ?? true) ? null : __('performance.validation.target_positive'),
            KpiDirection::LowerIsBetter => $hasValue ? null : __('performance.validation.target_missing'),
            KpiDirection::TargetIsBest => ! $hasValue ? __('performance.validation.target_missing')
                : ((Dec::of($target->target_value)?->isZero() ?? false) && $target->zero_score_deviation === null && $kpi->zero_score_deviation === null
                    ? __('performance.validation.zero_score_deviation') : null),
            KpiDirection::Milestone => empty($kpi->milestones) ? __('performance.validation.milestones_missing') : null,
            KpiDirection::Binary => null,
        } ?? ($kpi->aggregation_method === KpiAggregation::RatioFromTotals && $target->target_value === null && $target->target_numerator === null
            ? __('performance.validation.target_missing') : null);
    }

    private function hasCircularParent(PerformancePlan $plan): bool
    {
        $seen = [$plan->getKey()];
        $current = $plan->parentPlan;
        while ($current !== null) {
            if (in_array($current->getKey(), $seen, true)) {
                return true;
            }
            $seen[] = $current->getKey();
            $current = $current->parentPlan;
        }

        return false;
    }

    public function submit(PerformancePlan $plan, User $actor): PerformancePlan
    {
        $this->access->authorize($this->access->canPlan($actor, 'performance_plans.update', $plan->organization_id, $plan->organization_unit_id));
        $this->assertStatus($plan, [PlanStatus::Draft]);
        $errors = $this->validate($plan);
        if ($errors !== []) {
            throw ValidationException::withMessages(['plan' => $errors]);
        }

        $plan = $this->move($plan, PlanStatus::UnderReview, $actor, ['submitted_by' => $actor->getKey(), 'submitted_at' => now(), 'return_reason' => null]);
        $this->notifyApprovers($plan, 'plan_submitted');

        return $plan;
    }

    /** Everyone who may approve this plan, never the one who submitted it. */
    public function notifyApprovers(PerformancePlan $plan, string $kind): int
    {
        return $this->notifier->toPermitted(
            'performance_plans.approve',
            fn (User $user): bool => (int) $user->getKey() !== (int) $plan->submitted_by
                && $this->access->canPlan($user, 'performance_plans.approve', $plan->organization_id, $plan->organization_unit_id),
            $kind,
            '/performance/plans/'.$plan->getKey(),
        );
    }

    public function returnToDraft(PerformancePlan $plan, string $reason, User $actor): PerformancePlan
    {
        $this->access->authorize($this->access->canPlan($actor, 'performance_plans.review', $plan->organization_id, $plan->organization_unit_id));
        $this->assertStatus($plan, [PlanStatus::UnderReview, PlanStatus::Approved]);

        $plan = $this->move($plan, PlanStatus::Draft, $actor, ['return_reason' => $reason, 'reviewed_by' => $actor->getKey(), 'reviewed_at' => now()], $reason);
        $this->notifier->toUser(User::query()->find($plan->submitted_by), 'plan_returned', '/performance/plans/'.$plan->getKey());

        return $plan;
    }

    public function approve(PerformancePlan $plan, User $actor): PerformancePlan
    {
        $this->access->authorize($this->access->canPlan($actor, 'performance_plans.approve', $plan->organization_id, $plan->organization_unit_id));
        $this->assertStatus($plan, [PlanStatus::UnderReview]);
        $this->access->assertSeparated($actor, $plan->submitted_by, 'approve');

        $plan = $this->move($plan, PlanStatus::Approved, $actor, ['approved_by' => $actor->getKey(), 'approved_at' => now(), 'reviewed_by' => $plan->reviewed_by ?? $actor->getKey(), 'reviewed_at' => $plan->reviewed_at ?? now()]);
        $this->notifier->toUser(User::query()->find($plan->submitted_by), 'plan_approved', '/performance/plans/'.$plan->getKey());

        return $plan;
    }

    public function publish(PerformancePlan $plan, User $actor): PerformancePlan
    {
        $this->access->authorize($this->access->canPlan($actor, 'performance_plans.publish', $plan->organization_id, $plan->organization_unit_id));
        $this->assertStatus($plan, [PlanStatus::Approved]);
        $errors = $this->validate($plan);
        if ($errors !== []) {
            throw ValidationException::withMessages(['plan' => $errors]);
        }

        return DB::transaction(function () use ($plan, $actor): PerformancePlan {
            if ($plan->supersedes_plan_id !== null) {
                $previous = PerformancePlan::query()->whereKey($plan->supersedes_plan_id)->lockForUpdate()->first();
                if ($previous !== null && $previous->status === PlanStatus::Published) {
                    $previous->forceFill(['status' => PlanStatus::Superseded, 'live_key' => null, 'effective_to' => now()->subDay()->max($previous->effective_from ?? now()->subDay())])->save();
                    $this->audit->record(AuditEventType::PerformancePlanStatusChanged, $actor, $previous, ['status' => PlanStatus::Superseded->value], ['status' => PlanStatus::Published->value]);
                }
            }

            return $this->move($plan, PlanStatus::Published, $actor, [
                'published_by' => $actor->getKey(),
                'published_at' => now(),
                'live_key' => $plan->lineage_key,
            ]);
        });
    }

    /**
     * Change a published plan: a new DRAFT version copies objectives, targets
     * and cascade lineage (source_objective_id points back). The old version
     * stays PUBLISHED — and in use — until the new one is published.
     */
    public function newVersion(PerformancePlan $plan, string $reason, User $actor, ?string $parentPlanId = null): PerformancePlan
    {
        return DB::transaction(function () use ($plan, $reason, $actor, $parentPlanId): PerformancePlan {
            $plan = PerformancePlan::query()->whereKey($plan->getKey())->lockForUpdate()->firstOrFail();
            $this->access->authorize($this->access->canPlan($actor, 'performance_plans.update', $plan->organization_id, $plan->organization_unit_id));
            $this->assertStatus($plan, [PlanStatus::Published]);
            if (PerformancePlan::query()->where('lineage_key', $plan->lineage_key)
                ->whereIn('status', [PlanStatus::Draft->value, PlanStatus::UnderReview->value, PlanStatus::Approved->value])->exists()) {
                throw ValidationException::withMessages(['plan' => __('performance.errors.version_pending')]);
            }
            $parent = $plan->plan_type === PlanType::Organization ? null : $this->resolveParent(
                $plan->plan_type, $plan->cycle_id, $plan->organization_id, $plan->organization_unit_id, $parentPlanId ?? $plan->parent_plan_id,
            );
            $remap = $parent !== null && $parent->getKey() !== $plan->parent_plan_id;
            $parentMap = [];
            if ($remap) {
                $ancestry = PerformanceObjective::query()->whereHas('plan', fn ($q) => $q->where('cycle_id', $plan->cycle_id)->where('organization_id', $plan->organization_id))
                    ->get(['id', 'source_objective_id'])->keyBy('id');
                foreach ($parent->objectives()->where('status', 'ACTIVE')->get() as $candidate) {
                    $ancestor = $candidate;
                    $seen = [];
                    while ($ancestor !== null && ! isset($seen[$ancestor->getKey()])) {
                        $seen[$ancestor->getKey()] = true;
                        $parentMap[$ancestor->getKey()][] = $candidate;
                        $ancestor = $ancestry->get($ancestor->source_objective_id);
                    }
                }
            }
            $next = $plan->replicate(['status', 'live_key', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at', 'published_by', 'published_at', 'return_reason']);
            $next->forceFill([
                'parent_plan_id' => $parent?->getKey(),
                'version_no' => (int) PerformancePlan::query()->where('lineage_key', $plan->lineage_key)->max('version_no') + 1,
                'supersedes_plan_id' => $plan->getKey(),
                'status' => PlanStatus::Draft,
                'change_reason' => $reason,
                'created_by' => $actor->getKey(),
            ])->save();

            $objectiveMap = [];
            foreach ($plan->objectives()->with('targets.periodTargets')->get() as $objective) {
                $mappedParent = null;
                if ($remap && $objective->parent_objective_id !== null) {
                    $matches = $parentMap[$objective->parent_objective_id] ?? [];
                    if (count($matches) !== 1) {
                        throw ValidationException::withMessages(['parent_plan_id' => 'NEEDS_DECISION: upstream objective lineage has no unique successor for '.$objective->code.'.']);
                    }
                    $mappedParent = $matches[0];
                }
                $copy = $objective->replicate();
                $attributes = ['performance_plan_id' => $next->getKey(), 'source_objective_id' => $objective->getKey()];
                if ($mappedParent !== null) {
                    $attributes = [...$attributes, 'parent_objective_id' => $mappedParent->getKey(), ...$this->traceability->links(
                        $next, $objective->only(['position_service_id', 'weight', 'local_weight_percent']), $mappedParent, $objective,
                    )];
                }
                $copy->forceFill($attributes)->save();
                $objectiveMap[$objective->getKey()] = $copy->getKey();

                foreach ($objective->targets as $target) {
                    $parentTargetId = $target->parent_target_id;
                    if ($remap && $parentTargetId !== null) {
                        $matches = $mappedParent?->targets()->where('kpi_id', $target->kpi_id)->where('is_current', true)->get() ?? collect();
                        if ($matches->count() !== 1) {
                            throw ValidationException::withMessages(['parent_plan_id' => 'NEEDS_DECISION: upstream KPI target has no unique successor for '.$objective->code.'.']);
                        }
                        $parentTargetId = $matches->first()->getKey();
                    }
                    $targetCopy = $target->replicate();
                    $targetCopy->forceFill(['performance_plan_id' => $next->getKey(), 'objective_id' => $copy->getKey(), 'parent_target_id' => $parentTargetId])->save();
                    foreach ($target->periodTargets as $period) {
                        $period->replicate()->forceFill(['kpi_target_id' => $targetCopy->getKey()])->save();
                    }
                }
            }

            foreach (PerformanceCascade::query()->where('child_plan_id', $plan->getKey())->get() as $cascade) {
                if (isset($objectiveMap[$cascade->child_objective_id])) {
                    $row = $cascade->replicate();
                    $parentObjectiveId = $cascade->parent_objective_id;
                    if ($remap) {
                        $matches = $parentMap[$parentObjectiveId] ?? [];
                        if (count($matches) !== 1) {
                            throw ValidationException::withMessages(['parent_plan_id' => 'NEEDS_DECISION: cascade lineage has no unique upstream successor.']);
                        }
                        $parentObjectiveId = $matches[0]->getKey();
                    }
                    $row->forceFill(['parent_plan_id' => $parent?->getKey() ?? $cascade->parent_plan_id, 'parent_objective_id' => $parentObjectiveId,
                        'child_plan_id' => $next->getKey(), 'child_objective_id' => $objectiveMap[$cascade->child_objective_id], 'created_by' => $actor->getKey(), 'created_at' => now()])->save();
                }
            }

            $this->audit->record(AuditEventType::PerformancePlanVersioned, $actor, $next, ['version_no' => $next->version_no, 'supersedes' => $plan->getKey()], null, $reason);

            return $next;
        });
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    public function assertEditable(PerformancePlan $plan, User $actor): void
    {
        $this->access->authorize($this->access->canPlan($actor, 'performance_objectives.manage', $plan->organization_id, $plan->organization_unit_id)
            || $this->access->canPlan($actor, 'performance_plans.update', $plan->organization_id, $plan->organization_unit_id));
        if (! self::isEditable($plan)) {
            throw ValidationException::withMessages(['plan' => __('performance.errors.plan_locked')]);
        }
    }

    /** @param list<PlanStatus> $allowed */
    private function assertStatus(PerformancePlan $plan, array $allowed): void
    {
        if (! in_array($plan->status, $allowed, true) || PerformanceCycleService::isReadOnly($plan->cycle)) {
            throw ValidationException::withMessages(['status' => __('performance.errors.invalid_plan_status', ['status' => $plan->status->value])]);
        }
    }

    /** @param array<string, mixed> $attributes */
    private function move(PerformancePlan $plan, PlanStatus $to, User $actor, array $attributes = [], ?string $reason = null): PerformancePlan
    {
        $from = $plan->status;
        $plan->forceFill(['status' => $to, ...$attributes])->save();
        $this->audit->record(AuditEventType::PerformancePlanStatusChanged, $actor, $plan, ['status' => $to->value], ['status' => $from->value], $reason);

        return $plan;
    }
}
