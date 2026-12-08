<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\AuditEventType;
use App\Enums\OrganizationUnitStatus;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Domain\Enums\CycleStatus;
use Modules\Performance\Domain\Enums\PlanType;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\UnitReport;

/**
 * Work units report to their own institution every month, and the head of the
 * institution reviews all of them side by side (ADR 0064). The days come from
 * System Settings → Performance and sit before the institution's own report
 * days, so the institution's report can be built from what its units sent.
 *
 * Nothing is deducted here: a late unit report is received and marked late.
 */
final class UnitReportService
{
    public function __construct(
        private readonly EpmsAccess $access,
        private readonly EpmsAudit $audit,
        private readonly EpmsSettings $settings,
        private readonly InstitutionReportService $calendar,
        private readonly PerformanceAggregationService $plans,
    ) {}

    /** @return list<array{period_no: int, window_start: Carbon, due_date: Carbon}> */
    public function months(PerformanceCycle $cycle): array
    {
        $window = $this->settings->unitReportWindow();

        return $this->calendar->monthlySlots($cycle, $window['from'], $window['to']);
    }

    /** The month the page opens on: the latest one whose days have started, else the first. */
    public function currentMonth(PerformanceCycle $cycle, ?Carbon $today = null): ?int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $months = collect($this->months($cycle));
        $started = $months->filter(fn (array $slot): bool => $slot['window_start']->lte($today))->last();

        return ($started ?? $months->first())['period_no'] ?? null;
    }

    /**
     * The units expected to report: every unit that has its own plan in the
     * cycle. Before any unit plan exists the page would be empty, so it then
     * lists every active unit below the top one (or all of them where the
     * institution keeps a flat list). A unit that already reported always stays.
     *
     * @return Collection<int, OrganizationUnit>
     */
    public function units(PerformanceCycle $cycle, string $organizationId): Collection
    {
        $planned = PerformancePlan::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
            ->where('plan_type', PlanType::Unit->value)->whereNotNull('organization_unit_id')->pluck('organization_unit_id')->unique()->all();
        $reported = UnitReport::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)->pluck('organization_unit_id')->unique()->all();
        $units = OrganizationUnit::query()->where('organization_id', $organizationId)->orderBy('name_en')
            ->get(['id', 'organization_id', 'parent_unit_id', 'name_en', 'name_am', 'status']);
        $active = $units->filter(fn (OrganizationUnit $unit): bool => $unit->status === OrganizationUnitStatus::Active);
        $below = $active->filter(fn (OrganizationUnit $unit): bool => $unit->parent_unit_id !== null);
        $expected = match (true) {
            $planned !== [] => $active->filter(fn (OrganizationUnit $unit): bool => in_array($unit->getKey(), $planned, true)),
            $below->isNotEmpty() => $below,
            default => $active,
        };
        $keep = [...$expected->modelKeys(), ...$reported];

        return $units->filter(fn (OrganizationUnit $unit): bool => in_array($unit->getKey(), $keep, true))->values();
    }

    /** @return list<string> the units the user works in today */
    public function unitIdsOf(User $user): array
    {
        $employee = $this->access->employeeOf($user);
        if ($employee === null) {
            return [];
        }

        return EmployeeAssignment::query()->where('employee_id', $employee->getKey())->where('is_current', true)
            ->whereNotNull('organization_unit_id')->pluck('organization_unit_id')->map(fn ($id): string => (string) $id)->unique()->values()->all();
    }

    /** The institution's planning officer may enter any unit's report; everyone else only their own unit's. */
    public function canSubmitFor(User $user, string $organizationId, string $unitId): bool
    {
        if (! $this->access->inScope($user, 'institution_performance.submit_unit_report', $organizationId)) {
            return false;
        }

        return $this->access->inScope($user, 'institution_performance.submit_report', $organizationId)
            || in_array($unitId, $this->unitIdsOf($user), true);
    }

    /** May see every unit of the institution, not only their own. */
    public function seesAll(User $user, string $organizationId): bool
    {
        return $this->access->inScope($user, 'institution_performance.view_reports', $organizationId)
            || $this->access->inScope($user, 'institution_performance.review_unit_reports', $organizationId);
    }

    /**
     * One row per unit for a month, as the review page shows it.
     *
     * state: ACCEPTED, SUBMITTED (waiting for review), RETURNED (to be corrected),
     * NOT_OPEN (too early), OPEN (inside its days), LATE (past the last day, nothing sent).
     *
     * @return list<array<string, mixed>>
     */
    public function rows(PerformanceCycle $cycle, string $organizationId, int $periodNo, User $viewer, ?Carbon $today = null): array
    {
        $slot = collect($this->months($cycle))->firstWhere('period_no', $periodNo);
        if ($slot === null) {
            return [];
        }
        $today = ($today ?? now())->copy()->startOfDay();
        $units = $this->units($cycle, $organizationId);
        if (! $this->seesAll($viewer, $organizationId)) {
            $own = $this->unitIdsOf($viewer);
            $units = $units->filter(fn (OrganizationUnit $unit): bool => in_array((string) $unit->getKey(), $own, true))->values();
        }
        $reports = UnitReport::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
            ->where('period_no', $periodNo)->get()->keyBy('organization_unit_id');
        $plans = PerformancePlan::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
            ->where('plan_type', PlanType::Unit->value)->where('status', PlanStatus::Published->value)
            ->whereIn('organization_unit_id', $units->modelKeys())->orderBy('version_no')->get()->keyBy('organization_unit_id');
        $started = $cycle->status !== CycleStatus::Draft;
        $open = $started && ! PerformanceCycleService::isReadOnly($cycle);
        $lateNow = $started ? max(0, (int) $slot['due_date']->diffInDays($today, false)) : 0;

        return $units->map(function (OrganizationUnit $unit) use ($reports, $plans, $slot, $today, $started, $open, $lateNow, $viewer, $organizationId, $cycle): array {
            /** @var UnitReport|null $report */
            $report = $reports->get($unit->getKey());
            /** @var PerformancePlan|null $plan */
            $plan = $plans->get($unit->getKey());
            $state = match (true) {
                $report !== null => $report->status,
                ! $started, $today->lt($slot['window_start']) => 'NOT_OPEN',
                $lateNow === 0 => 'OPEN',
                default => 'LATE',
            };

            return [
                'unit' => $unit->only(['id', 'name_en', 'name_am']),
                'state' => $state,
                'id' => $report?->getKey(),
                'submitted_at' => $report?->submitted_at?->toDateString(),
                'days_late' => $report?->days_late ?? ($state === 'LATE' ? $lateNow : 0),
                'plan_score' => $plan === null ? null : $this->plans->planScore($plan, now()->min(Carbon::parse($cycle->end_date)), persist: false)['score'],
                'has_plan' => $plan !== null,
                'can_submit' => $open && in_array($state, ['OPEN', 'LATE', UnitReport::RETURNED], true)
                    && $this->canSubmitFor($viewer, $organizationId, (string) $unit->getKey()),
            ];
        })->values()->all();
    }

    /**
     * Hand in a unit's report for a month, or hand it in again after it was returned.
     *
     * @param  array{achievements: string, problems?: ?string, solutions?: ?string}  $data
     */
    public function submit(PerformanceCycle $cycle, string $organizationId, string $unitId, int $periodNo, array $data, User $actor): UnitReport
    {
        $this->access->authorize($this->canSubmitFor($actor, $organizationId, $unitId));
        if (PerformanceCycleService::isReadOnly($cycle) || $cycle->status === CycleStatus::Draft || ($cycle->organization_id !== null && $cycle->organization_id !== $organizationId)) {
            throw ValidationException::withMessages(['report' => __('performance.directive.report_cycle_closed')]);
        }
        if (! OrganizationUnit::query()->whereKey($unitId)->where('organization_id', $organizationId)->exists()) {
            throw ValidationException::withMessages(['report' => __('performance.directive.unit_report_wrong_unit')]);
        }
        $slot = collect($this->months($cycle))->firstWhere('period_no', $periodNo);
        if ($slot === null) {
            throw ValidationException::withMessages(['report' => __('performance.directive.report_unknown')]);
        }
        $today = now()->startOfDay();
        if ($today->lt($slot['window_start'])) {
            throw ValidationException::withMessages(['report' => __('performance.directive.report_not_open')]);
        }
        $daysLate = max(0, (int) $slot['due_date']->diffInDays($today, false));

        return DB::transaction(function () use ($cycle, $organizationId, $unitId, $periodNo, $data, $actor, $slot, $daysLate): UnitReport {
            $report = UnitReport::query()->where('cycle_id', $cycle->getKey())->where('organization_unit_id', $unitId)
                ->where('period_no', $periodNo)->lockForUpdate()->first();
            if ($report !== null && $report->status !== UnitReport::RETURNED) {
                throw ValidationException::withMessages(['report' => __('performance.directive.report_exists')]);
            }
            $again = $report !== null;
            $report ??= new UnitReport([
                'cycle_id' => $cycle->getKey(), 'organization_id' => $organizationId, 'organization_unit_id' => $unitId, 'period_no' => $periodNo,
                'window_start' => $slot['window_start']->toDateString(), 'due_date' => $slot['due_date']->toDateString(),
                // A report sent back keeps the lateness of its first hand-in: correcting it is not a new delay.
                'days_late' => $daysLate,
            ]);
            $report->fill([
                'status' => UnitReport::SUBMITTED,
                'achievements' => $data['achievements'],
                'problems' => $data['problems'] ?? null,
                'solutions' => $data['solutions'] ?? null,
                'submitted_at' => now(),
                'submitted_by' => $actor->getKey(),
            ])->save();
            $this->audit->record(AuditEventType::PerformanceUnitReportSubmitted, $actor, $report, [...$report->only(['organization_unit_id', 'period_no', 'days_late']), 'resubmitted' => $again]);

            return $report;
        });
    }

    /** The head of the institution accepts the report or sends it back with the reason. */
    public function review(UnitReport $report, bool $accept, ?string $note, User $actor): UnitReport
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.review_unit_reports', $report->organization_id));
        $this->access->assertSeparated($actor, $report->submitted_by, 'review');
        $note = trim((string) $note);
        if (! $accept && $note === '') {
            throw ValidationException::withMessages(['review_note' => __('performance.directive.unit_report_return_reason')]);
        }

        return DB::transaction(function () use ($report, $accept, $note, $actor): UnitReport {
            $report = UnitReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            if ($report->status !== UnitReport::SUBMITTED || PerformanceCycleService::isReadOnly($report->cycle)) {
                throw ValidationException::withMessages(['report' => __('performance.directive.unit_report_not_waiting')]);
            }
            $old = $report->only(['status']);
            $report->fill([
                'status' => $accept ? UnitReport::ACCEPTED : UnitReport::RETURNED,
                'review_note' => $note === '' ? null : $note,
                'reviewed_at' => now(),
                'reviewed_by' => $actor->getKey(),
            ])->save();
            $this->audit->record(AuditEventType::PerformanceUnitReportReviewed, $actor, $report, $report->only(['status', 'organization_unit_id', 'period_no']), $old);

            return $report;
        });
    }
}
