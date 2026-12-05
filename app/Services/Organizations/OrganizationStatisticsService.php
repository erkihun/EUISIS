<?php

declare(strict_types=1);

namespace App\Services\Organizations;

use App\Enums\AssignmentStatus;
use App\Enums\OrganizationUnitStatus;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\UserOrganizationScope;
use Illuminate\Support\Facades\DB;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Contracts\ReadModels\IdCardRecord;

/**
 * Aggregate counters for the organization detail page.
 *
 * Every figure is produced by a grouped COUNT rather than by loading records,
 * so the cost does not grow with the size of the organization. Nothing here
 * returns employee-identifying data — only totals.
 */
readonly class OrganizationStatisticsService
{
    /**
     * @return array<string, mixed>
     */
    public function forOrganization(Organization $organization): array
    {
        $organizationId = $organization->getKey();
        $own = [$organizationId];

        return [
            'consolidated' => false,
            'units' => $this->unitCounts($own),
            'positions' => $this->positionCounts($own),
            'employees' => $this->employeeCounts($own),
            'id_cards' => $this->idCardCounts($own),
            'child_organizations' => $this->childOrganizationCount($organizationId),
            'scoped_users' => $this->scopedUserCount($own),
            'employees_by_unit' => $this->employeesByUnit($organizationId),
            'employees_by_institution' => [],
        ];
    }

    /**
     * Totals for the first institution of a structure version (ADR 0045): the
     * sum of every institution under it. Each record is counted once, at the
     * institution it belongs to, so nothing is counted twice.
     *
     * @param  list<string>  $organizationIds  every institution in the tree, the first one included
     * @param  array<string, list<string>>  $branches  each institution directly under it => its whole branch
     * @return array<string, mixed>
     */
    public function forTree(array $organizationIds, array $branches): array
    {
        return [
            'consolidated' => true,
            'units' => $this->unitCounts($organizationIds),
            'positions' => $this->positionCounts($organizationIds),
            'employees' => $this->employeeCounts($organizationIds),
            'id_cards' => $this->idCardCounts($organizationIds),
            'child_organizations' => max(count($organizationIds) - 1, 0),
            'scoped_users' => $this->scopedUserCount($organizationIds),
            'employees_by_unit' => [],
            'employees_by_institution' => $this->employeesByBranch($organizationIds, $branches),
        ];
    }

    /**
     * Head-count per branch: one row per institution directly under the first
     * one, carrying its whole branch (a sub-city row includes its woredas).
     *
     * @param  list<string>  $organizationIds
     * @param  array<string, list<string>>  $branches
     * @return list<array{id: string, code: ?string, name_en: ?string, name_am: ?string, institutions_count: int, employees_count: int}>
     */
    private function employeesByBranch(array $organizationIds, array $branches): array
    {
        if ($branches === []) {
            return [];
        }

        $perOrganization = EmployeeAssignment::query()
            ->whereIn('organization_id', $organizationIds)
            ->where('is_current', true)
            ->groupBy('organization_id')
            ->selectRaw('organization_id, count(*) as aggregate')
            ->pluck('aggregate', 'organization_id')
            ->all();

        $names = Organization::query()
            ->whereIn('id', array_keys($branches))
            ->get(['id', 'code', 'name_en', 'name_am'])
            ->keyBy('id');

        $rows = [];

        foreach ($branches as $branchId => $memberIds) {
            $organization = $names->get($branchId);
            $employees = 0;

            foreach ($memberIds as $memberId) {
                $employees += (int) ($perOrganization[$memberId] ?? 0);
            }

            $rows[] = [
                'id' => (string) $branchId,
                'code' => $organization?->code,
                'name_en' => $organization?->name_en,
                'name_am' => $organization?->name_am,
                'institutions_count' => count($memberIds),
                'employees_count' => $employees,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$b['employees_count'], $a['name_en']] <=> [$a['employees_count'], $b['name_en']]);

        return $rows;
    }

    /** @return array<string, int> */
    private function unitCounts(array $organizationIds): array
    {
        $byStatus = OrganizationUnit::query()
            ->whereIn('organization_id', $organizationIds)
            ->whereNull('deleted_at')
            ->groupBy('status')
            ->selectRaw('status, count(*) as aggregate')
            ->pluck('aggregate', 'status')
            ->all();

        $normalized = $this->normalizeKeys($byStatus);

        return [
            'total' => array_sum($normalized),
            'active' => $normalized[OrganizationUnitStatus::Active->value] ?? 0,
            'inactive' => $normalized[OrganizationUnitStatus::Inactive->value] ?? 0,
            'draft' => $normalized[OrganizationUnitStatus::Draft->value] ?? 0,
            'archived' => $normalized[OrganizationUnitStatus::Archived->value] ?? 0,
        ];
    }

    /** @return array<string, int> */
    private function positionCounts(array $organizationIds): array
    {
        $total = Position::query()
            ->whereIn('organization_id', $organizationIds)
            ->whereNull('deleted_at')
            ->count();

        $active = Position::query()
            ->whereIn('organization_id', $organizationIds)
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->count();

        // A position is occupied when a current, active assignment holds it.
        $occupied = Position::query()
            ->whereIn('organization_id', $organizationIds)
            ->whereNull('deleted_at')
            ->whereHas('assignments', fn ($query) => $query
                ->where('is_current', true)
                ->where('assignment_status', AssignmentStatus::Active))
            ->count();

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $total - $active,
            'occupied' => $occupied,
            'vacant' => max($total - $occupied, 0),
            // Occupancy split, shaped for the status-distribution chart.
            'by_status' => [
                'occupied' => $occupied,
                'vacant' => max($total - $occupied, 0),
            ],
        ];
    }

    /** @return array<string, int> */
    private function employeeCounts(array $organizationIds): array
    {
        $byStatus = EmployeeAssignment::query()
            ->join('employees', 'employees.id', '=', 'employee_assignments.employee_id')
            ->whereIn('employee_assignments.organization_id', $organizationIds)
            ->where('employee_assignments.is_current', true)
            ->groupBy('employees.status')
            ->selectRaw('employees.status as status, count(*) as aggregate')
            ->pluck('aggregate', 'status')
            ->all();

        $normalized = $this->normalizeKeys($byStatus);

        return [
            'total' => array_sum($normalized),
            'active' => $normalized['active'] ?? 0,
            'suspended' => $normalized['suspended'] ?? 0,
            'retired' => $normalized['retired'] ?? 0,
            'terminated' => $normalized['terminated'] ?? 0,
            'by_status' => $normalized,
        ];
    }

    /** @return array<string, int> */
    private function idCardCounts(array $organizationIds): array
    {
        $byStatus = IdCardRecord::query()
            ->join('employee_assignments', function ($join) use ($organizationIds): void {
                $join->on('employee_assignments.employee_id', '=', 'id_cards.employee_id')
                    ->where('employee_assignments.is_current', true)
                    ->whereIn('employee_assignments.organization_id', $organizationIds);
            })
            ->groupBy('id_cards.status')
            ->selectRaw('id_cards.status as status, count(*) as aggregate')
            ->pluck('aggregate', 'status')
            ->all();

        $normalized = $this->normalizeKeys($byStatus);

        $pending = ($normalized[CardStatus::PendingPrint->value] ?? 0)
            + ($normalized[CardStatus::Printed->value] ?? 0);

        $inactive = ($normalized[CardStatus::Expired->value] ?? 0)
            + ($normalized[CardStatus::Revoked->value] ?? 0)
            + ($normalized[CardStatus::Lost->value] ?? 0)
            + ($normalized[CardStatus::Damaged->value] ?? 0)
            + ($normalized[CardStatus::Replaced->value] ?? 0);

        return [
            'total' => array_sum($normalized),
            'active' => ($normalized[CardStatus::Active->value] ?? 0) + ($normalized[CardStatus::Issued->value] ?? 0),
            'pending' => $pending,
            'inactive' => $inactive,
            'by_status' => $normalized,
        ];
    }

    private function childOrganizationCount(string $organizationId): int
    {
        return DB::table('organization_edges')
            ->where('parent_organization_id', $organizationId)
            ->distinct()
            ->count('child_organization_id');
    }

    private function scopedUserCount(array $organizationIds): int
    {
        return UserOrganizationScope::query()
            ->whereIn('organization_id', $organizationIds)
            ->where('is_active', true)
            ->distinct()
            ->count('user_id');
    }

    /**
     * Head-count per unit for the breakdown table. Names come from the unit
     * itself; no employee records are exposed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function employeesByUnit(string $organizationId): array
    {
        return EmployeeAssignment::query()
            ->join('organization_units', 'organization_units.id', '=', 'employee_assignments.organization_unit_id')
            ->where('employee_assignments.organization_id', $organizationId)
            ->where('employee_assignments.is_current', true)
            ->whereNull('organization_units.deleted_at')
            ->groupBy('organization_units.id', 'organization_units.code', 'organization_units.name_en', 'organization_units.name_am')
            ->orderBy('organization_units.name_en')
            ->get([
                'organization_units.id',
                'organization_units.code',
                'organization_units.name_en',
                'organization_units.name_am',
                DB::raw('count(*) as employees_count'),
            ])
            ->map(fn ($row): array => [
                'id' => $row->id,
                'code' => $row->code,
                'name_en' => $row->name_en,
                'name_am' => $row->name_am,
                'employees_count' => (int) $row->employees_count,
            ])
            ->all();
    }

    /**
     * Enum-backed columns come back as enum instances on some drivers and raw
     * strings on others; normalize to plain string keys.
     *
     * @param  array<mixed, mixed>  $counts
     * @return array<string, int>
     */
    private function normalizeKeys(array $counts): array
    {
        $normalized = [];

        foreach ($counts as $key => $count) {
            $stringKey = $key instanceof \BackedEnum ? (string) $key->value : (string) $key;
            $normalized[$stringKey] = ($normalized[$stringKey] ?? 0) + (int) $count;
        }

        return $normalized;
    }
}
