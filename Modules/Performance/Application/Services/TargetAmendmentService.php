<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\AuditEventType;
use App\Models\User;
use App\Support\Math\Dec;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Contracts\Data\AgreementStatus;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Domain\Enums\AmendmentStatus;
use Modules\Performance\Domain\Enums\KpiDirection;
use Modules\Performance\Domain\Models\EmployeePerformanceItem;
use Modules\Performance\Domain\Models\KpiTarget;
use Modules\Performance\Domain\Models\PerformanceTargetAmendment;

/**
 * Formal target change after publication/activation (docs/epms-cascade-rules.md §5).
 *
 * Original target → amendment request (reason, effective date) → approval by
 * someone else → NEW version row; the old one stays (is_current = false).
 * Existing child targets, agreement items and actuals retain their original
 * target version. New planning versions explicitly adopt amended targets.
 * Employee-item amendments retain their own measurement history chain.
 */
final class TargetAmendmentService
{
    private const FIELDS = ['target_value', 'target_numerator', 'target_denominator', 'weight', 'achievement_cap', 'tolerance', 'zero_score_deviation'];

    public function __construct(
        private readonly EpmsAccess $access,
        private readonly EpmsAudit $audit,
        private readonly EpmsSettings $settings,
    ) {}

    /** @param array<string, mixed> $values */
    public function request(KpiTarget|EmployeePerformanceItem $subject, array $values, string $reason, string $effectiveDate, User $actor): PerformanceTargetAmendment
    {
        $this->assertAuthority($subject, $actor, 'kpi_targets.manage');
        $proposed = array_intersect_key($values, array_flip(self::FIELDS));
        if ($proposed === [] || trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('performance.errors.reason_required')]);
        }
        $this->assertTargetNotLowered($subject, $proposed);

        $amendment = PerformanceTargetAmendment::query()->create([
            'subject_type' => $subject instanceof KpiTarget ? 'TARGET' : 'ITEM',
            'subject_id' => $subject->getKey(),
            'original_values' => $subject->only(self::FIELDS),
            'proposed_values' => $proposed,
            'reason' => $reason,
            'effective_date' => $effectiveDate,
            'requested_by' => $actor->getKey(),
        ]);

        if (! $this->settings->amendmentRequiresApproval()) {
            return $this->decide($amendment, true, $actor, bypassSeparation: true);
        }

        return $amendment;
    }

    /**
     * Directive 177/2017, Article 10(2): a revision of the plan does not lower
     * the targets set for the budget year. "Lower" follows the KPI's direction:
     * a smaller figure where more is better, a larger one where less is better.
     * Agreement items are the employee's own and are not covered by that rule.
     *
     * @param  array<string, mixed>  $proposed
     */
    private function assertTargetNotLowered(KpiTarget|EmployeePerformanceItem $subject, array $proposed): void
    {
        if (! $subject instanceof KpiTarget || ! $this->settings->forbidTargetReduction()) {
            return;
        }
        $old = Dec::of($subject->target_value);
        $new = Dec::of($proposed['target_value'] ?? null);
        if ($old === null || $new === null) {
            return;
        }
        $direction = $subject->kpi?->direction;
        $lowered = match ($direction) {
            KpiDirection::HigherIsBetter => $new->isLessThan($old),
            KpiDirection::LowerIsBetter => $new->isGreaterThan($old),
            default => false,
        };
        if ($lowered) {
            throw ValidationException::withMessages(['target_value' => __('performance.directive.target_lowered', ['current' => Dec::str($old, 2)])]);
        }
    }

    public function decide(PerformanceTargetAmendment $amendment, bool $approve, User $actor, bool $bypassSeparation = false): PerformanceTargetAmendment
    {
        $subject = $amendment->subject_type === 'TARGET'
            ? KpiTarget::query()->findOrFail($amendment->subject_id)
            : EmployeePerformanceItem::query()->findOrFail($amendment->subject_id);
        $this->assertAuthority($subject, $actor, 'performance_plans.approve');
        if (! $bypassSeparation) {
            $this->access->assertSeparated($actor, $amendment->requested_by, 'approve amendment');
        }
        if ($amendment->status !== AmendmentStatus::Pending) {
            throw ValidationException::withMessages(['amendment' => __('performance.errors.stale')]);
        }

        return DB::transaction(function () use ($amendment, $subject, $approve, $actor): PerformanceTargetAmendment {
            $newId = null;
            if ($approve) {
                $locked = $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();
                if (! $locked->is_current) {
                    throw ValidationException::withMessages(['amendment' => __('performance.errors.stale')]);
                }
                $next = $locked->replicate();
                $next->forceFill([
                    ...$amendment->proposed_values,
                    'is_current' => true,
                    'effective_from' => $amendment->effective_date,
                    'amendment_reason' => $amendment->reason,
                ]);
                if ($locked instanceof KpiTarget) {
                    $next->forceFill(['amended_from_id' => $locked->getKey(), 'version_no' => $locked->version_no + 1]);
                } else {
                    $next->forceFill(['supersedes_item_id' => $locked->getKey()]);
                }
                $locked->forceFill(['is_current' => false])->save();
                $next->save();

                // The scores assume weights total 100; an amended weight must keep it so.
                if (array_key_exists('weight', $amendment->proposed_values ?? [])) {
                    $siblings = $next instanceof KpiTarget
                        ? KpiTarget::query()->where('objective_id', $next->objective_id)->where('is_current', true)->pluck('weight')
                        : EmployeePerformanceItem::query()->where('agreement_id', $next->agreement_id)->where('is_current', true)->pluck('weight');
                    $total = Dec::sum($siblings->map(fn ($w) => Dec::of($w)));
                    if (! $total->isEqualTo(100)) {
                        throw ValidationException::withMessages(['weight' => __('performance.errors.amended_weights', ['total' => Dec::str($total, 2)])]);
                    }
                }

                // Preserve published downstream lineage; period targets are copied
                // exactly, without redistributing their explicitly entered values.
                if ($locked instanceof KpiTarget) {
                    foreach ($locked->periodTargets()->get() as $periodTarget) {
                        $copy = $periodTarget->replicate();
                        $copy->kpi_target_id = $next->getKey();
                        $copy->save();
                    }
                }
                $newId = $next->getKey();
            }

            $amendment->forceFill([
                'status' => $approve ? AmendmentStatus::Approved : AmendmentStatus::Rejected,
                'new_subject_id' => $newId,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
            ])->save();

            $this->audit->record(AuditEventType::KpiTargetAmended, $actor, $amendment, [
                'status' => $amendment->status->value, 'proposed' => $amendment->proposed_values,
            ], $amendment->original_values, $amendment->reason);

            return $amendment;
        });
    }

    private function assertAuthority(KpiTarget|EmployeePerformanceItem $subject, User $actor, string $permission): void
    {
        if ($subject instanceof KpiTarget) {
            $this->access->authorize($this->access->canPlan($actor, $permission, $subject->plan->organization_id, $subject->plan->organization_unit_id));
            if ($subject->plan->status !== PlanStatus::Published) {
                throw ValidationException::withMessages(['target' => __('performance.errors.amend_only_published')]);
            }

            return;
        }

        $agreement = $subject->agreement;
        $this->access->authorize($actor->can($permission) && $this->access->canManageAgreement($actor, $agreement));
        if (! in_array($agreement->status, [AgreementStatus::Active, AgreementStatus::Agreed], true)) {
            throw ValidationException::withMessages(['item' => __('performance.errors.amend_only_active')]);
        }
    }
}
