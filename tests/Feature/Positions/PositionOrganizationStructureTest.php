<?php

declare(strict_types=1);

use App\Models\Occupation;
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
        'code' => 'POS-STRUCT',
        'name_en' => 'Position Structure Type',
    ]);

    $this->orgInScope = Organization::query()->create([
        'organization_type_id' => $type->id,
        'code' => 'POS-IN',
        'name_en' => 'In Scope Organization',
        'status' => 'active',
    ]);

    $this->orgOutOfScope = Organization::query()->create([
        'organization_type_id' => $type->id,
        'code' => 'POS-OUT',
        'name_en' => 'Out Of Scope Organization',
        'status' => 'active',
    ]);

    foreach ([$this->orgInScope, $this->orgOutOfScope] as $organization) {
        $unit = OrganizationUnit::query()->create([
            'organization_id' => $organization->id,
            'code' => $organization->code.'-U1',
            'name_en' => $organization->code.' Unit',
            'unit_type' => 'department',
            'status' => 'active',
        ]);

        Position::query()->create([
            'organization_id' => $organization->id,
            'organization_unit_id' => $unit->id,
            'job_position_code' => $organization->code.'-P1',
            'title_en' => $organization->code.' Position',
            'is_active' => true,
        ]);
    }
});

function posStructureUser(string $roleName, ?Organization $scopeTo = null): User
{
    $role = Role::query()->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
    $role->givePermissionTo('positions.viewAny');

    $user = User::factory()->create();
    $user->assignRole($role);

    if ($scopeTo !== null) {
        $user->organizationScopes()->create([
            'organization_id' => $scopeTo->id,
            'scope_type' => 'self',
            'is_active' => true,
        ]);
    }

    return $user->fresh();
}

it('renders the positions registry with its filters and pagination', function (): void {
    $superAdmin = posStructureUser('Super Admin');

    $this->actingAs($superAdmin)
        ->get(route('positions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Positions/Index')
            ->has('organizations')
            ->has('organizationUnits')
            ->has('positions')
            ->has('positions_pagination')
            ->has('isOrganizationScoped')
            ->missing('organizationStructure')
        );
});

it('lists positions across every organization without one being chosen first', function (): void {
    $superAdmin = posStructureUser('Super Admin');

    $this->actingAs($superAdmin)
        ->get(route('positions.index'))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];
            $codes = collect($props['positions'])->pluck('job_position_code');

            expect($codes)->toContain('POS-IN-P1')
                ->and($codes)->toContain('POS-OUT-P1')
                ->and($props['isOrganizationScoped'])->toBeFalse()
                ->and($props['showOrganizationColumn'])->toBeTrue();
        });
});

it('offers the units of the chosen organization and shows each row\'s unit, occupation and holder', function (): void {
    $superAdmin = posStructureUser('Super Admin');
    $occupation = Occupation::query()->create(['code' => '2512', 'isco_code' => '2512', 'name_en' => 'Software developers', 'is_active' => true]);
    Position::query()->where('job_position_code', 'POS-IN-P1')->update(['occupation_id' => $occupation->id]);

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id]))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(collect($props['organizationUnits'])->pluck('code')->all())->toBe(['POS-IN-U1'])
                ->and(collect($props['positions'])->pluck('job_position_code')->all())->toBe(['POS-IN-P1']);

            $row = $props['positions'][0];
            expect($row['organization_unit']['name_en'])->toBe('POS-IN Unit')
                // The occupation column of the registry.
                ->and($row['occupation']['name_en'])->toBe('Software developers')
                ->and($row)->toHaveKey('holder')
                ->and($row['holder'])->toBeNull();
        });
});

it('limits an organizational admin to the organization in scope', function (): void {
    $scopedAdmin = posStructureUser('Organizational Admin', $this->orgInScope);

    $this->actingAs($scopedAdmin)
        ->get(route('positions.index'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(collect($props['organizations'])->pluck('id')->all())->toBe([$this->orgInScope->id])
                ->and($props['isOrganizationScoped'])->toBeTrue()
                ->and($props['showOrganizationColumn'])->toBeFalse()
                ->and($props['filters']['organization_id'])->toBe($this->orgInScope->id);
        });
});

it('never leaks out-of-scope units or positions into the list', function (): void {
    $scopedAdmin = posStructureUser('Organizational Admin', $this->orgInScope);

    $this->actingAs($scopedAdmin)
        ->get(route('positions.index'))
        ->assertInertia(function (Assert $page): void {
            $json = json_encode($page->toArray()['props']);

            expect($json)->not->toContain('POS-OUT-U1')
                ->and($json)->not->toContain('POS-OUT-P1')
                ->and($json)->not->toContain('Out Of Scope Organization');
        });
});

it('shows nothing rather than every organization when the scope resolves empty', function (): void {
    // Scoped admin with no scope rows at all: must fail closed.
    $scopedAdmin = posStructureUser('Organizational Admin');

    $this->actingAs($scopedAdmin)
        ->get(route('positions.index'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect($props['organizations'])->toBe([])
                ->and($props['positions'])->toBe([]);
        });
});

it('shows the organization column to a restricted user with several organizations', function (): void {
    $multiOrganizationUser = posStructureUser('HR Officer', $this->orgInScope);
    $multiOrganizationUser->organizationScopes()->create([
        'organization_id' => $this->orgOutOfScope->id,
        'scope_type' => 'self',
        'is_active' => true,
    ]);

    $this->actingAs($multiOrganizationUser->fresh())
        ->get(route('positions.index'))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];
            $codes = collect($props['positions'])->pluck('job_position_code');

            expect($props['isOrganizationScoped'])->toBeFalse()
                ->and($props['showOrganizationColumn'])->toBeTrue()
                ->and($codes)->toContain('POS-IN-P1')
                ->and($codes)->toContain('POS-OUT-P1');
        });
});

it('rejects a direct request for an organization outside the actor scope', function (): void {
    $scopedAdmin = posStructureUser('Organizational Admin', $this->orgInScope);

    $this->actingAs($scopedAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgOutOfScope->id]))
        ->assertForbidden();
});

it('ignores a unit that belongs to another organization', function (): void {
    $superAdmin = posStructureUser('Super Admin');
    $foreignUnit = OrganizationUnit::query()->where('code', 'POS-OUT-U1')->value('id');

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id, 'organization_unit_id' => $foreignUnit]))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect($props['selectedUnit'])->toBeNull()
                ->and(collect($props['positions'])->pluck('job_position_code')->all())->toBe(['POS-IN-P1']);
        });
});

it('flags an old code that several positions share, across institutions', function (): void {
    $superAdmin = posStructureUser('Super Admin');
    $unitId = OrganizationUnit::query()->where('code', 'POS-IN-U1')->value('id');

    Position::query()->where('job_position_code', 'POS-IN-P1')->update(['old_code' => 'OLD/01']);
    foreach (['POS-IN-P2', 'POS-IN-P3'] as $index => $code) {
        Position::query()->create([
            'organization_id' => $this->orgInScope->id,
            'organization_unit_id' => $unitId,
            'job_position_code' => $code,
            'old_code' => $index === 0 ? 'OLD/01' : 'OLD/02',
            'title_en' => $code.' Position',
            'is_active' => true,
        ]);
    }
    // A repeat is system-wide (owner, 2026-12-01): the same old code in
    // another institution counts too.
    Position::query()->where('job_position_code', 'POS-OUT-P1')->update(['old_code' => 'OLD/02']);

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id]))
        ->assertInertia(function (Assert $page): void {
            $counts = collect($page->toArray()['props']['positions'])->pluck('old_code_count', 'job_position_code');

            expect($counts->all())->toBe(['POS-IN-P1' => 2, 'POS-IN-P2' => 2, 'POS-IN-P3' => 2]);
        });

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id, 'old_code' => 'OLD/01']))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(collect($props['positions'])->pluck('job_position_code')->sort()->values()->all())->toBe(['POS-IN-P1', 'POS-IN-P2'])
                ->and($props['filters']['old_code'])->toBe('OLD/01');
        });
});

it('lists which old codes repeat and filters to the positions that carry one', function (): void {
    $superAdmin = posStructureUser('Super Admin');
    $unitId = OrganizationUnit::query()->where('code', 'POS-IN-U1')->value('id');

    Position::query()->where('job_position_code', 'POS-IN-P1')->update(['old_code' => 'OLD/01']);
    foreach (['POS-IN-P2' => 'OLD/01', 'POS-IN-P3' => 'OLD/02', 'POS-IN-P4' => 'OLD/03', 'POS-IN-P5' => 'OLD/03', 'POS-IN-P6' => 'OLD/03'] as $code => $oldCode) {
        Position::query()->create([
            'organization_id' => $this->orgInScope->id,
            'organization_unit_id' => $unitId,
            'job_position_code' => $code,
            'old_code' => $oldCode,
            'title_en' => $code.' Position',
            'is_active' => true,
        ]);
    }
    // A deleted position no longer makes its code a repeat.
    Position::query()->create([
        'organization_id' => $this->orgInScope->id,
        'organization_unit_id' => $unitId,
        'job_position_code' => 'POS-IN-P7',
        'old_code' => 'OLD/02',
        'title_en' => 'Deleted Position',
        'is_active' => false,
    ])->delete();
    // A repeat is system-wide: OLD/02 is on one position here and one in the other institution.
    Position::query()->where('job_position_code', 'POS-OUT-P1')->update(['old_code' => 'OLD/02']);

    $this->actingAs($superAdmin)
        ->get(route('positions.index'))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];
            $items = collect($props['repeatedOldCodes']['items'])->keyBy('old_code');

            expect($props['summary']['repeated_old_code'])->toBe(7)
                ->and($props['repeatedOldCodes']['total'])->toBe(3)
                ->and(collect($props['repeatedOldCodes']['items'])->map(fn (array $item) => [$item['old_code'], $item['total'], $item['hidden']])->all())
                ->toBe([['OLD/03', 3, 0], ['OLD/01', 2, 0], ['OLD/02', 2, 0]])
                // Each code carries the positions that share it, with their institution; the deleted one is gone.
                ->and(collect($items['OLD/03']['positions'])->pluck('job_position_code')->all())->toBe(['POS-IN-P4', 'POS-IN-P5', 'POS-IN-P6'])
                ->and(collect($items['OLD/02']['positions'])->pluck('job_position_code')->sort()->values()->all())->toBe(['POS-IN-P3', 'POS-OUT-P1'])
                ->and(collect($items['OLD/02']['positions'])->pluck('organization_name_en')->sort()->values()->all())
                ->toBe(['In Scope Organization', 'Out Of Scope Organization']);
        });

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['repeated_old_code' => '1']))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            // Ordered by old code first, so the positions sharing one sit together across institutions.
            expect(collect($props['positions'])->pluck('old_code')->all())->toBe(['OLD/01', 'OLD/01', 'OLD/02', 'OLD/02', 'OLD/03', 'OLD/03', 'OLD/03'])
                ->and($props['summary']['total'])->toBe(7)
                ->and($props['filters']['repeated_old_code'])->toBe('1');
        });

    // A user who sees one institution still learns the code repeats elsewhere,
    // without seeing the other institution's position.
    $this->actingAs(posStructureUser('Organizational Admin', $this->orgInScope))
        ->get(route('positions.index'))
        ->assertInertia(function (Assert $page): void {
            $old02 = collect($page->toArray()['props']['repeatedOldCodes']['items'])->firstWhere('old_code', 'OLD/02');

            expect($old02['total'])->toBe(2)
                ->and($old02['hidden'])->toBe(1)
                ->and(collect($old02['positions'])->pluck('job_position_code')->all())->toBe(['POS-IN-P3']);
        });

    // A filter that leaves out one code's positions leaves it out of the list too.
    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['search' => 'POS-IN-P4']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.repeated_old_code', 1)
            ->where('repeatedOldCodes.total', 1)
            ->where('repeatedOldCodes.items.0.old_code', 'OLD/03')
            ->where('repeatedOldCodes.items.0.total', 3)
        );
});

it('sums the positions the filters select into the summary cards', function (): void {
    $superAdmin = posStructureUser('Super Admin');
    $unitId = OrganizationUnit::query()->where('code', 'POS-IN-U1')->value('id');

    Position::query()->where('job_position_code', 'POS-IN-P1')->update(['old_code' => 'OLD/01']);
    Position::query()->create([
        'organization_id' => $this->orgInScope->id,
        'organization_unit_id' => $unitId,
        'job_position_code' => 'POS-IN-P2',
        'old_code' => 'OLD/01',
        'title_en' => 'Second Position',
        'is_active' => true,
    ]);

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 2)
            ->where('summary.held', 0)
            ->where('summary.vacant', 2)
            ->where('summary.repeated_old_code', 2)
            ->where('summary.not_approved', 2)
        );

    // Every organization: the out-of-scope one adds a position with no repeat.
    $this->actingAs($superAdmin)
        ->get(route('positions.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 3)
            ->where('summary.repeated_old_code', 2)
        );
});
