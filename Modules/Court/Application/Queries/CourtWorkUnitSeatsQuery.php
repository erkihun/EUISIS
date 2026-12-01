<?php

declare(strict_types=1);

namespace Modules\Court\Application\Queries;

use App\Models\Employee;
use App\Models\User;
use BackedEnum;
use Modules\Court\Application\Services\WorkUnit\CourtWorkUnitPlacement;
use Modules\Court\Contracts\CourtWorkUnitSeats;
use Modules\Court\Domain\Models\CourtWorkUnitMember;
use WeakMap;

/**
 * Resolves the court assignment of an account's employee (ADR 0049). An
 * assignment counts while it is in force, its work unit is active and the
 * employee is still placed in that unit, so a transfer out of the court ends
 * the permissions at once, before anyone ends the assignment by hand.
 */
final class CourtWorkUnitSeatsQuery implements CourtWorkUnitSeats
{
    /** The EUISIS dashboard is not court work: staff reach the court from its own menu. */
    private const NEVER_DERIVED = ['dashboard.view'];

    /** @var WeakMap<User, list<string>> */
    private WeakMap $resolved;

    public function __construct(private readonly CourtWorkUnitPlacement $placement)
    {
        $this->resolved = new WeakMap;
    }

    public function permissionsFor(User $user): array
    {
        $permissions = [];
        foreach ($this->responsibilitiesOf($user) as $responsibility) {
            $permissions = [...$permissions, ...CourtWorkUnitMember::permissionsOf($responsibility)];
        }

        return array_values(array_diff(array_unique($permissions), self::NEVER_DERIVED));
    }

    public function responsibilitiesOf(User $user): array
    {
        $status = $user->status ?? 'active';
        if ($user->employee_id === null || ($status instanceof BackedEnum ? $status->value : $status) !== 'active') {
            return [];
        }
        if (isset($this->resolved[$user])) {
            return $this->resolved[$user];
        }

        $seats = CourtWorkUnitMember::query()
            ->servingOn(now())
            ->where('employee_id', $user->employee_id)
            ->whereHas('workUnit', fn ($unit) => $unit->where('status', 'active'))
            ->with('workUnit:id,organization_unit_id')
            ->get(['id', 'work_unit_id', 'employee_id', 'responsibility']);
        if ($seats->isEmpty()) {
            return $this->resolved[$user] = [];
        }

        $employee = Employee::query()->find($user->employee_id);
        $held = [];
        foreach ($seats as $seat) {
            if (isset(CourtWorkUnitMember::POSITIONS[$seat->responsibility])
                && $this->placement->isPlacedIn($employee, (string) $seat->workUnit->organization_unit_id)) {
                $held[] = (string) $seat->responsibility;
            }
        }

        return $this->resolved[$user] = array_values(array_unique($held));
    }

    public function flush(): void
    {
        $this->resolved = new WeakMap;
    }
}
