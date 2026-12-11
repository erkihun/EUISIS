<?php

declare(strict_types=1);

namespace App\Services\Floating;

use App\Backbone\Contracts\FloatingStatus;
use App\Enums\AssignmentStatus;
use App\Enums\FloatingReason;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeFloatingPeriod;
use App\Models\Position;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Opens, reads and closes floating periods (ADR 0071).
 *
 * Owner's rule of 2026-12-10: every employee in the system who is not placed on
 * a position is floating. So the period row is opened by the system itself the
 * moment a current active assignment names no position (registration, import,
 * transfer, return to work), and everything that reads "floating" keeps
 * reading the period.
 */
class FloatingPeriods implements FloatingStatus
{
    public function isFloatingOn(string $employeeId, string $date): bool
    {
        return $this->floatingAmong([$employeeId], $date) !== [];
    }

    public function floatingAmong(array $employeeIds, string $date): array
    {
        if ($employeeIds === []) {
            return [];
        }

        return EmployeeFloatingPeriod::query()
            ->whereIn('employee_id', array_values(array_unique($employeeIds)))
            ->covering($date)
            ->distinct()
            ->pluck('employee_id')
            ->map(fn ($id): string => (string) $id)
            ->all();
    }

    public function openFor(string $employeeId): ?EmployeeFloatingPeriod
    {
        return EmployeeFloatingPeriod::query()->where('employee_id', $employeeId)->open()->latest('started_on')->first();
    }

    /**
     * The open period of an employee whose current active assignment names no
     * position; opened here when there is none yet. Returns null for an
     * assignment that is not that (it has a position, is closed, is not the
     * current one, or names no institution).
     */
    public function ensureOpenFor(EmployeeAssignment $assignment): ?EmployeeFloatingPeriod
    {
        if (! $this->tableExists()
            || $assignment->position_id !== null
            || ! $assignment->is_current
            || $assignment->assignment_status !== AssignmentStatus::Active
            || $assignment->organization_id === null) {
            return null;
        }

        $open = $this->openFor((string) $assignment->employee_id);
        if ($open instanceof EmployeeFloatingPeriod) {
            // Still floating, on a newer assignment (moved to another institution or work unit without a position).
            if ((string) $open->floating_assignment_id !== (string) $assignment->getKey()) {
                $open->update([
                    'organization_id' => $assignment->organization_id,
                    'host_organization_unit_id' => $assignment->organization_unit_id,
                    'floating_assignment_id' => $assignment->getKey(),
                ]);
            }

            return $open;
        }

        // The position the employee held last, when there was one.
        $before = EmployeeAssignment::query()
            ->where('employee_id', $assignment->employee_id)
            ->whereKeyNot($assignment->getKey())
            ->whereNotNull('position_id')
            ->orderByDesc('effective_from')
            ->first();

        return EmployeeFloatingPeriod::query()->create([
            'employee_id' => $assignment->employee_id,
            'organization_id' => $assignment->organization_id,
            'host_organization_unit_id' => $assignment->organization_unit_id,
            'from_assignment_id' => $before?->getKey(),
            'from_position_id' => $before?->position_id,
            'from_organization_unit_id' => $before?->organization_unit_id,
            'floating_assignment_id' => $assignment->getKey(),
            'reason' => FloatingReason::Unassigned->value,
            'started_on' => $assignment->effective_from?->toDateString() ?? today()->toDateString(),
            'recorded_by' => auth()->id() === null ? null : (int) auth()->id(),
        ]);
    }

    /**
     * Opens the missing period of every employee who is on a current active
     * assignment without a position. Returns how many were opened.
     */
    public function openMissing(): int
    {
        if (! $this->tableExists()) {
            return 0;
        }
        $opened = 0;
        EmployeeAssignment::query()
            ->where('is_current', true)
            ->where('assignment_status', AssignmentStatus::Active->value)
            ->whereNull('position_id')
            ->whereNotNull('organization_id')
            ->whereNotIn('employee_id', EmployeeFloatingPeriod::query()->open()->select('employee_id'))
            ->orderBy('id')
            ->chunkById(500, function ($assignments) use (&$opened): void {
                foreach ($assignments as $assignment) {
                    $opened += $this->ensureOpenFor($assignment)?->wasRecentlyCreated ? 1 : 0;
                }
            });

        return $opened;
    }

    /**
     * Ends the employee's open period, if there is one: called by the backbone
     * commands when a floating employee gets a position or leaves. A placement
     * made here returns the closed period so the caller can add its own facts.
     */
    public function closeFor(string $employeeId, string $kind, CarbonInterface $on, ?EmployeeAssignment $next = null, ?int $actorId = null): ?EmployeeFloatingPeriod
    {
        // Backbone commands also run in installations and tests that predate the table.
        if (! $this->tableExists()) {
            return null;
        }
        $period = EmployeeFloatingPeriod::query()->where('employee_id', $employeeId)->open()->lockForUpdate()->first();
        if (! $period instanceof EmployeeFloatingPeriod) {
            return null;
        }

        $period->update([
            'ended_on' => $on->toDateString(),
            'end_kind' => $kind,
            'ended_assignment_id' => $next?->getKey(),
            'to_position_id' => $next?->position_id,
            'ended_by' => $actorId ?? (auth()->id() === null ? null : (int) auth()->id()),
        ]);

        return $period;
    }

    /**
     * Floating employees of the position's institution, those recorded on the
     * position's grade first, then the longest floating (decision 8).
     *
     * @return Collection<int, EmployeeFloatingPeriod>
     */
    public function candidatesFor(Position $position, int $limit = 10): Collection
    {
        return EmployeeFloatingPeriod::query()
            ->where('organization_id', $position->organization_id)
            ->open()
            ->with(['employee:id,employee_number,full_name,name_en,metadata', 'fromPosition:id,title_en,title_am,grade_level'])
            ->orderBy('started_on')
            ->limit(200)
            ->get()
            ->sortBy(fn (EmployeeFloatingPeriod $period): array => [
                (string) $period->fromPosition?->grade_level === (string) $position->grade_level && $position->grade_level !== null ? 0 : 1,
                $period->started_on->toDateString(),
            ])
            ->take($limit)
            ->values();
    }

    private function tableExists(): bool
    {
        static $exists = null;

        return $exists ??= Schema::hasTable('employee_floating_periods');
    }
}
