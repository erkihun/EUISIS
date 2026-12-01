<?php

declare(strict_types=1);

namespace Modules\Court\Application\Services\WorkUnit;

use App\Enums\AssignmentStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationUnit;
use BackedEnum;

/**
 * Where an employee is placed, as far as the court's work unit goes (ADR 0049):
 * the staff of a work unit are the active employees whose current assignment is
 * in that unit or in a unit beneath it.
 */
final class CourtWorkUnitPlacement
{
    /** @var array<string, list<string>> */
    private array $descendants = [];

    /**
     * The unit and every unit beneath it.
     *
     * @return list<string>
     */
    public function unitWithDescendants(string $unitId): array
    {
        if (isset($this->descendants[$unitId])) {
            return $this->descendants[$unitId];
        }

        $ids = [$unitId];
        for ($frontier = [$unitId], $depth = 0; $frontier !== [] && $depth < 20; $depth++) {
            $frontier = OrganizationUnit::query()->whereIn('parent_unit_id', $frontier)->pluck('id')
                ->map(fn ($id): string => (string) $id)->diff($ids)->values()->all();
            $ids = [...$ids, ...$frontier];
        }

        return $this->descendants[$unitId] = $ids;
    }

    public function currentAssignment(Employee $employee): ?EmployeeAssignment
    {
        $pointer = $employee->current_assignment_id
            ? EmployeeAssignment::query()->whereKey($employee->current_assignment_id)->first()
            : null;
        if ($pointer !== null && $pointer->is_current && $this->value($pointer->assignment_status) === AssignmentStatus::Active->value) {
            return $pointer;
        }

        return EmployeeAssignment::query()
            ->where('employee_id', $employee->getKey())
            ->where('is_current', true)
            ->where('assignment_status', AssignmentStatus::Active->value)
            ->latest('effective_from')
            ->first();
    }

    public function isActive(?Employee $employee): bool
    {
        return $employee !== null && $this->value($employee->status) === 'active';
    }

    /** Active, and currently placed in the unit or a unit beneath it. */
    public function isPlacedIn(?Employee $employee, string $unitId): bool
    {
        return $this->leftReason($employee, $unitId) === null;
    }

    /** Why the employee no longer belongs to the unit's staff, or null while they do. */
    public function leftReason(?Employee $employee, string $unitId): ?string
    {
        if ($employee === null || ! $this->isActive($employee)) {
            return 'left_service';
        }
        $assignment = $this->currentAssignment($employee);
        if ($assignment === null) {
            return 'left_service';
        }

        return in_array((string) $assignment->organization_unit_id, $this->unitWithDescendants($unitId), true) ? null : 'left_unit';
    }

    private function value(mixed $status): string
    {
        return $status instanceof BackedEnum ? (string) $status->value : (string) $status;
    }
}
