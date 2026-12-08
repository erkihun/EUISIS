<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    Permission::findOrCreate('positions.viewAny', 'web');

    $type = OrganizationType::query()->create([
        'code' => 'POS-STATUS-BREAKDOWN',
        'name_en' => 'Position Status Breakdown Type',
    ]);

    $this->breakdownOrganization = Organization::query()->create([
        'organization_type_id' => $type->id,
        'code' => 'BRK',
        'name_en' => 'Breakdown Organization',
        'name_am' => 'Breakdown Organization AM',
        'status' => 'active',
    ]);

    $unit = OrganizationUnit::query()->create([
        'organization_id' => $this->breakdownOrganization->id,
        'code' => 'BRK-UNIT',
        'name_en' => 'Breakdown Unit',
        'unit_type' => 'department',
        'status' => 'active',
    ]);

    foreach ([['BRK-1', 'X', 'Finance'], ['BRK-2', 'X', 'Finance'], ['BRK-3', 'Y', null]] as [$code, $grade, $family]) {
        Position::query()->create([
            'organization_id' => $this->breakdownOrganization->id,
            'organization_unit_id' => $unit->id,
            'job_position_code' => $code,
            'title_en' => $code,
            'grade_level' => $grade,
            'job_family' => $family,
            'is_active' => true,
        ]);
    }
});

function positionStatusBreakdownUser(): User
{
    $role = Role::query()->firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
    $role->givePermissionTo('positions.viewAny');

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user->fresh();
}

it('returns occupancy breakdowns that reconcile with the summary tiles', function (): void {
    $this->actingAs(positionStatusBreakdownUser())
        ->get(route('positions.status'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];
            $summary = $props['summary'];
            $breakdowns = $props['breakdowns'];

            expect($summary)->toHaveKeys(['total_positions', 'filled_positions', 'vacant_positions', 'occupancy_rate'])
                ->and($breakdowns['grouping'])->toBe('organization')
                ->and($breakdowns)->toHaveKeys(['by_group', 'by_unit', 'by_grade_level'])
                // The list by job family was taken off the page (owner, 2026-12-08).
                ->and($breakdowns)->not->toHaveKey('by_job_family');

            // Every breakdown slices the same population, so each one's totals
            // must add back up to the headline numbers.
            foreach (['by_group', 'by_grade_level'] as $key) {
                expect(collect($breakdowns[$key])->sum('total'))->toBe($summary['total_positions'])
                    ->and(collect($breakdowns[$key])->sum('filled'))->toBe($summary['filled_positions'])
                    ->and(collect($breakdowns[$key])->sum('vacant'))->toBe($summary['vacant_positions']);
            }

            $grades = collect($breakdowns['by_grade_level'])->pluck('total', 'key');
            expect($grades['X'])->toBe(2)->and($grades['Y'])->toBe(1);

            // The same grade levels for the institution on its own, for when it is picked in the list.
            $own = $breakdowns['by_grade_level_of'][(string) $this->breakdownOrganization->id];
            expect(collect($own)->pluck('total', 'key')->all())->toBe(['X' => 2, 'Y' => 1])
                ->and(collect($breakdowns['by_grade_level_of'])->flatten(1)->sum('total'))->toBe($summary['total_positions']);
        });
});

it('groups the status breakdown by unit for an organization-scoped user', function (): void {
    $role = Role::query()->firstOrCreate(['name' => 'Organizational Admin', 'guard_name' => 'web']);
    $role->givePermissionTo('positions.viewAny');

    $user = User::factory()->create();
    $user->assignRole($role);
    $user->organizationScopes()->create([
        'organization_id' => $this->breakdownOrganization->id,
        'scope_type' => 'self',
        'is_active' => true,
    ]);

    $this->actingAs($user->fresh())
        ->get(route('positions.status'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $breakdowns = $page->toArray()['props']['breakdowns'];

            expect($breakdowns['grouping'])->toBe('unit')
                ->and($breakdowns['by_group'])->toBe([])
                ->and(collect($breakdowns['by_unit'])->pluck('label_en')->all())->toBe(['Breakdown Organization', 'Breakdown Unit']);
        });
});

it('lists occupancy by work unit in the order of the structure once an institution is chosen', function (): void {
    $organization = $this->breakdownOrganization;
    $unit = fn (string $code, string $name, int $order, ?string $parentId = null, string $status = 'active'): OrganizationUnit => OrganizationUnit::query()->create([
        'organization_id' => $organization->id,
        'parent_unit_id' => $parentId,
        'code' => $code,
        'name_en' => $name,
        'unit_type' => 'department',
        'status' => $status,
        'sort_order' => $order,
    ]);

    // Sort order, not the alphabet and not the size, decides the place of each unit.
    $zebra = $unit('STR-Z', 'Zebra Directorate', 1);
    $team = $unit('STR-ZT', 'Zebra Team', 1, $zebra->id);
    $unit('STR-A', 'Alpha Directorate', 2);
    $unit('STR-OLD', 'Closed Directorate', 3, null, 'inactive');
    $first = OrganizationUnit::query()->where('code', 'BRK-UNIT')->firstOrFail();
    $first->forceFill(['sort_order' => 9])->save();

    foreach ([['STR-P1', $team->id], ['STR-P2', null]] as [$code, $unitId]) {
        Position::query()->create([
            'organization_id' => $organization->id,
            'organization_unit_id' => $unitId,
            'job_position_code' => $code,
            'title_en' => $code,
            'job_family' => 'Structure',
            'is_active' => true,
        ]);
    }

    $user = positionStatusBreakdownUser();

    $other = Organization::query()->create([
        'organization_type_id' => $organization->organization_type_id,
        'code' => 'BRK-OTHER',
        'name_en' => 'Another Institution',
        'status' => 'active',
    ]);
    OrganizationUnit::query()->create([
        'organization_id' => $other->id,
        'code' => 'OTH-U',
        'name_en' => 'Another Unit',
        'unit_type' => 'department',
        'status' => 'active',
    ]);

    // Every institution at once: each one followed by its own units; the page shows the picked one.
    $this->actingAs($user)
        ->get(route('positions.status'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $rows = collect($page->toArray()['props']['breakdowns']['by_unit']);
            $heads = $rows->where('kind', 'organization')->values();

            expect($rows->map(fn (array $row): string => $row['depth'].' '.$row['label_en'])->all())->toBe([
                '0 Another Institution',
                '1 Another Unit',
                '0 Breakdown Organization',
                '1 Zebra Directorate',
                '2 Zebra Team',
                '1 Alpha Directorate',
                '1 Breakdown Unit',
            ])
                // The institution's row carries the figure of the whole institution, and is keyed
                // so the page can match it to the list by institution.
                ->and($heads[1]['total'])->toBe(5)
                ->and($heads->pluck('key')->all())->each->toStartWith('organization:');
        });

    $this->actingAs($user)
        ->get(route('positions.status', ['organization_id' => $organization->id]))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];
            $rows = collect($props['breakdowns']['by_unit']);

            expect($rows->map(fn (array $row): string => $row['depth'].' '.$row['label_en'].' '.$row['total'])->all())->toBe([
                // Five with the one position placed in no unit, which has no row: only real units are listed.
                '0 Breakdown Organization 5',
                '1 Zebra Directorate 0',
                '2 Zebra Team 1',
                '1 Alpha Directorate 0',
                '1 Breakdown Unit 3',
            ])
                ->and($rows->first()['kind'])->toBe('organization')
                ->and($rows->pluck('kind')->unique()->values()->all())->toBe(['organization', 'unit'])
                ->and($rows->first()['total'])->toBe($props['summary']['total_positions']);
        });

    // A filter narrows the positions: only the units that hold a match, with the units above them.
    $this->actingAs($user)
        ->get(route('positions.status', ['organization_id' => $organization->id, 'job_family' => 'Structure']))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $rows = collect($page->toArray()['props']['breakdowns']['by_unit']);

            expect($rows->pluck('label_en')->all())->toBe(['Breakdown Organization', 'Zebra Directorate', 'Zebra Team'])
                ->and($rows->first()['total'])->toBe(2);
        });
});

it('lists every group and every institution instead of rolling the tail into "other"', function (): void {
    $type = OrganizationType::query()->where('code', 'POS-STATUS-BREAKDOWN')->firstOrFail();
    $empty = Organization::query()->create([
        'organization_type_id' => $type->id,
        'code' => 'BRK-EMPTY',
        'name_en' => 'Institution Without Positions',
        'status' => 'active',
    ]);

    // Twelve more grades and job families: more than the eight the chart used to keep.
    foreach (range(1, 12) as $number) {
        Position::query()->create([
            'organization_id' => $this->breakdownOrganization->id,
            'job_position_code' => 'BRK-G'.$number,
            'title_en' => 'Grade '.$number,
            'grade_level' => 'G'.$number,
            'job_family' => 'Family '.$number,
            'is_active' => true,
        ]);
    }

    $user = positionStatusBreakdownUser();

    $this->actingAs($user)
        ->get(route('positions.status'))
        ->assertInertia(function (Assert $page) use ($empty): void {
            $props = $page->toArray()['props'];
            $breakdowns = $props['breakdowns'];
            $institutions = collect($breakdowns['by_group'])->keyBy('key');

            expect(collect($breakdowns['by_grade_level'])->pluck('key')->all())->toHaveCount(14)->not->toContain('__other__')
                // The institution with no position is listed too, as an empty row.
                ->and($institutions)->toHaveCount(2)
                ->and($institutions[(string) $empty->id])->toMatchArray(['label_en' => 'Institution Without Positions', 'total' => 0, 'filled' => 0, 'vacant' => 0])
                ->and($institutions[(string) $this->breakdownOrganization->id]['total'])->toBe(15)
                ->and(collect($breakdowns['by_group'])->sum('total'))->toBe($props['summary']['total_positions']);
        });

    // A filter that narrows the positions lists only the institutions that match.
    $this->actingAs($user)
        ->get(route('positions.status', ['grade_level' => 'G3']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('breakdowns.by_group', 1)
            ->where('breakdowns.by_group.0.total', 1)
        );
});
