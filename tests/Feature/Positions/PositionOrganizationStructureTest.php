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

it('offers the units of the chosen organization and shows each row\'s unit and holder', function (): void {
    $superAdmin = posStructureUser('Super Admin');

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id]))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(collect($props['organizationUnits'])->pluck('code')->all())->toBe(['POS-IN-U1'])
                ->and(collect($props['positions'])->pluck('job_position_code')->all())->toBe(['POS-IN-P1']);

            $row = $props['positions'][0];
            expect($row['organization_unit']['name_en'])->toBe('POS-IN Unit')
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

it('flags an old code that several positions in one organization share', function (): void {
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
    // The same old code in another organization is not a repeat.
    Position::query()->where('job_position_code', 'POS-OUT-P1')->update(['old_code' => 'OLD/02']);

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id]))
        ->assertInertia(function (Assert $page): void {
            $counts = collect($page->toArray()['props']['positions'])->pluck('old_code_count', 'job_position_code');

            expect($counts->all())->toBe(['POS-IN-P1' => 2, 'POS-IN-P2' => 2, 'POS-IN-P3' => 1]);
        });

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['organization_id' => $this->orgInScope->id, 'old_code' => 'OLD/01']))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(collect($props['positions'])->pluck('job_position_code')->sort()->values()->all())->toBe(['POS-IN-P1', 'POS-IN-P2'])
                ->and($props['filters']['old_code'])->toBe('OLD/01');
        });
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

it('lists which old codes repeat and filters to the positions carrying them', function (): void {
    $superAdmin = posStructureUser('Super Admin');
    $unitId = OrganizationUnit::query()->where('code', 'POS-IN-U1')->value('id');

    Position::query()->where('job_position_code', 'POS-IN-P1')->update(['old_code' => 'OLD/01']);
    foreach (['POS-IN-P2' => 'OLD/01', 'POS-IN-P3' => 'OLD/01', 'POS-IN-P4' => 'OLD/02', 'POS-IN-P5' => 'OLD/02', 'POS-IN-P6' => 'OLD/03'] as $code => $oldCode) {
        Position::query()->create([
            'organization_id' => $this->orgInScope->id,
            'organization_unit_id' => $unitId,
            'job_position_code' => $code,
            'old_code' => $oldCode,
            'title_en' => $code.' Position',
            'is_active' => true,
        ]);
    }
    // The same old code in another organization is not a repeat.
    Position::query()->where('job_position_code', 'POS-OUT-P1')->update(['old_code' => 'OLD/03']);

    $this->actingAs($superAdmin)
        ->get(route('positions.index'))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];
            $items = collect($props['repeatedOldCodes']['items']);

            expect($items->map(fn (array $item) => [$item['old_code'], $item['total']])->all())
                ->toBe([['OLD/01', 3], ['OLD/02', 2]])
                ->and($items->pluck('organization_id')->unique()->all())->toBe([$this->orgInScope->id])
                ->and($items->first()['organization_name_en'])->toBe('In Scope Organization')
                ->and($props['repeatedOldCodes']['truncated'])->toBeFalse()
                ->and($props['summary']['repeated_old_code'])->toBe(5);
        });

    $this->actingAs($superAdmin)
        ->get(route('positions.index', ['repeated_old_code' => '1']))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(collect($props['positions'])->pluck('job_position_code')->sort()->values()->all())
                ->toBe(['POS-IN-P1', 'POS-IN-P2', 'POS-IN-P3', 'POS-IN-P4', 'POS-IN-P5'])
                ->and($props['filters']['repeated_old_code'])->toBe('1')
                ->and($props['summary']['total'])->toBe(5);
        });
});

it('keeps a soft-deleted twin from making an old code repeat', function (): void {
    $superAdmin = posStructureUser('Super Admin');
    $unitId = OrganizationUnit::query()->where('code', 'POS-IN-U1')->value('id');

    Position::query()->where('job_position_code', 'POS-IN-P1')->update(['old_code' => 'OLD/09']);
    Position::query()->create([
        'organization_id' => $this->orgInScope->id,
        'organization_unit_id' => $unitId,
        'job_position_code' => 'POS-IN-P2',
        'old_code' => 'OLD/09',
        'title_en' => 'Archived twin',
        'is_active' => true,
    ])->delete();

    $this->actingAs($superAdmin)
        ->get(route('positions.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.repeated_old_code', 0)
            ->where('repeatedOldCodes.items', [])
        );
});
