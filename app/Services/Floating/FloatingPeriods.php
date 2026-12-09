<?php

declare(strict_types=1);

namespace App\Services\Floating;

use App\Backbone\Contracts\FloatingStatus;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeFloatingPeriod;
use App\Models\Position;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Reads and closes floating periods (ADR 0071). The period row is the only
 * source of "floating": an assignment without a position is not floating by
 * itself.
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
