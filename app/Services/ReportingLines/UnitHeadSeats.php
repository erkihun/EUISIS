<?php

declare(strict_types=1);

namespace App\Services\ReportingLines;

use App\Models\Position;
use App\Models\User;
use App\Support\Rbac\ReportingLineRoles;
use WeakMap;

/**
 * The owner's rule (2026-12-04): whoever sits on a position marked "head of
 * this work unit" — substantively or acting — is the immediate supervisor of
 * the unit's staff, and so has the supervisor's work in every module without
 * an administrator handing out a role. Which employees that work reaches is
 * still decided by the reporting line (ReportingLineResolver), never by the
 * permission.
 *
 * Bound as a singleton: the gate asks on every check, so the answer is worked
 * out once per User object (a new object each request).
 */
final class UnitHeadSeats
{
    /** @var WeakMap<User, list<string>> */
    private WeakMap $resolved;

    public function __construct(private readonly OccupantResolver $occupants)
    {
        $this->resolved = new WeakMap;
    }

    /** @return list<string> */
    public function permissionsFor(User $user): array
    {
        if ($user->employee_id === null || ($user->status ?? 'active') !== 'active' || ! config('features.structural_reporting')) {
            return [];
        }
        if (isset($this->resolved[$user])) {
            return $this->resolved[$user];
        }

        return $this->resolved[$user] = $this->holdsHeadPosition((string) $user->employee_id)
            ? array_values(array_unique(ReportingLineRoles::UNIT_HEAD_PERMISSIONS))
            : [];
    }

    public function holdsHeadPosition(string $employeeId): bool
    {
        $held = $this->occupants->positionsHeldBy($employeeId);
        $positions = array_values(array_unique([...$held['substantive'], ...$held['acting']]));

        return $positions !== []
            && Position::query()->whereKey($positions)->where('is_unit_head', true)->exists();
    }

    public function flush(): void
    {
        $this->resolved = new WeakMap;
    }
}
