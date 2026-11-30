<?php

declare(strict_types=1);

use App\Actions\CodeRules\GenerateCodeAction;
use App\Enums\AuditEventType;
use App\Enums\CodeRuleEntityType;
use App\Enums\OrganizationScopeType;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationUnitStatus;
use App\Models\AuditLog;
use App\Models\CodeRule;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\OrganizationUnitRelationship;
use App\Models\Position;
use App\Models\User;
use App\Models\UserOrganizationScope;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// ── Helpers ───────────────────────────────────────────────────────────────────

/**
 * Create an OrganizationType for tests (always fresh, unique code).
 */
function copyTestOrgType(): OrganizationType
{
    return OrganizationType::query()->create([
        'code' => 'copy-type-'.uniqid(),
        'name_en' => 'Copy Test Type',
    ]);
}

/**
 * Create an Organization for tests.
 */
function copyTestOrg(string $suffix = ''): Organization
{
    return Organization::query()->create([
        'organization_type_id' => copyTestOrgType()->id,
        'code' => 'ORG-COPY-'.uniqid($suffix),
        'name_en' => 'Copy Test Org '.$suffix,
        'status' => OrganizationStatus::Active,
    ]);
}

/**
 * Create an OrganizationUnit (no code rule needed — code is supplied explicitly).
 */
function copyTestUnit(
    Organization $org,
    string $nameEn,
    ?OrganizationUnit $parent = null,
): OrganizationUnit {
    return OrganizationUnit::query()->create([
        'organization_id' => $org->id,
        'parent_unit_id' => $parent?->id,
        'code' => 'UNIT-'.uniqid(),
        'name_en' => $nameEn,
        'unit_type' => 'unit',
        'status' => OrganizationUnitStatus::Active,
    ]);
}

/**
 * Create a user with all organization-unit permissions.
 */
function copyTestAdminUser(): User
{
    $perms = [
        'organization-units.viewAny',
        'organization-units.view',
        'organization-units.create',
        'organization-units.update',
        'organization-units.delete',
        'organization-units.restore',
        // Copying positions creates positions (Golden Path Stage 1).
        'positions.create',
    ];

    foreach ($perms as $perm) {
        Permission::findOrCreate($perm, 'web');
    }

    $role = Role::findOrCreate('CopyTestAdmin', 'web');
    $role->syncPermissions($perms);

    $user = User::factory()->create();
    $user->assignRole('CopyTestAdmin');

    // Organization-level roles need an explicit scope (ADR 0003).
    UserOrganizationScope::query()->create([
        'user_id' => $user->id,
        'scope_type' => OrganizationScopeType::Citywide,
        'organization_id' => null,
        'is_active' => true,
    ]);

    return $user;
}

/**
 * Bind a counter-based fake GenerateCodeAction so no real CodeRule is needed.
 */
function bindFakeCodeGenerator(): void
{
    $counter = 0;

    app()->bind(GenerateCodeAction::class, function () use (&$counter) {
        return new class($counter) extends GenerateCodeAction
        {
            public function __construct(private int &$count) {}

            public function execute(
                CodeRuleEntityType|string $entityType,
                array $context = [],
                ?User $actor = null,
                ?string $manualCode = null,
                string $field = 'code',
                ?string $entityId = null,
                ?CodeRule $resolvedRule = null,
            ): string {
                $this->count++;

                return 'GEN-'.strtoupper(is_string($entityType) ? $entityType : $entityType->value).'-'.$this->count;
            }
        };
    });
}

// ── Tests ─────────────────────────────────────────────────────────────────────

test('copies full organization unit tree', function (): void {
    bindFakeCodeGenerator();

    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src');
    $targetOrg = copyTestOrg('tgt');

    $root = copyTestUnit($sourceOrg, 'Root Unit');
    $child = copyTestUnit($sourceOrg, 'Child Unit', $root);
    copyTestUnit($sourceOrg, 'Grandchild Unit', $child);

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    $copiedUnits = OrganizationUnit::query()
        ->where('organization_id', $targetOrg->id)
        ->get();

    expect($copiedUnits)->toHaveCount(3);
});

test('copies partial tree from source unit', function (): void {
    bindFakeCodeGenerator();

    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-partial');
    $targetOrg = copyTestOrg('tgt-partial');

    $root = copyTestUnit($sourceOrg, 'Root Unit');
    $child = copyTestUnit($sourceOrg, 'Child Unit', $root);
    copyTestUnit($sourceOrg, 'Grandchild Unit', $child);

    // Only copy from child (child + grandchild = 2 units)
    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => $child->id,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    $copiedUnits = OrganizationUnit::query()
        ->where('organization_id', $targetOrg->id)
        ->get();

    expect($copiedUnits)->toHaveCount(2);
});

test('generates new codes (does not reuse source codes)', function (): void {
    bindFakeCodeGenerator();

    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-code');
    $targetOrg = copyTestOrg('tgt-code');

    $unit = copyTestUnit($sourceOrg, 'Unit To Copy');

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    $copiedUnit = OrganizationUnit::query()
        ->where('organization_id', $targetOrg->id)
        ->where('name_en', 'Unit To Copy')
        ->firstOrFail();

    // The copied unit's code must differ from the source code
    expect($copiedUnit->code)->not->toBe($unit->code);
    // Generated code follows our fake pattern
    expect($copiedUnit->code)->toStartWith('GEN-');
});

test('does not copy employees', function (): void {
    bindFakeCodeGenerator();

    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-emp');
    $targetOrg = copyTestOrg('tgt-emp');

    $unit = copyTestUnit($sourceOrg, 'Unit With Employees');

    // Verify no employee assignments are created for target org
    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    // No employee assignments should exist for the target org
    $copiedUnit = OrganizationUnit::query()
        ->where('organization_id', $targetOrg->id)
        ->firstOrFail();

    expect($copiedUnit->assignments()->count())->toBe(0);
});

test('copies positions when copy_positions is true', function (): void {
    bindFakeCodeGenerator();

    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-pos');
    $targetOrg = copyTestOrg('tgt-pos');

    $unit = copyTestUnit($sourceOrg, 'Unit With Positions');

    // Create positions for the source unit
    Position::query()->create([
        'organization_id' => $sourceOrg->id,
        'organization_unit_id' => $unit->id,
        'job_position_code' => 'JPC-'.uniqid(),
        'code' => 'POS-001',
        'title_en' => 'Manager',
        'is_active' => true,
    ]);
    Position::query()->create([
        'organization_id' => $sourceOrg->id,
        'organization_unit_id' => $unit->id,
        'job_position_code' => 'JPC-'.uniqid(),
        'code' => 'POS-002',
        'title_en' => 'Analyst',
        'is_active' => true,
    ]);

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => true,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    $copiedUnit = OrganizationUnit::query()
        ->where('organization_id', $targetOrg->id)
        ->firstOrFail();

    $positionCount = Position::query()
        ->where('organization_unit_id', $copiedUnit->id)
        ->count();

    expect($positionCount)->toBe(2);
});

test('does not copy positions when copy_positions is false', function (): void {
    bindFakeCodeGenerator();

    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-nopos');
    $targetOrg = copyTestOrg('tgt-nopos');

    $unit = copyTestUnit($sourceOrg, 'Unit With Positions');

    Position::query()->create([
        'organization_id' => $sourceOrg->id,
        'organization_unit_id' => $unit->id,
        'job_position_code' => 'JPC-'.uniqid(),
        'code' => 'POS-003',
        'title_en' => 'Director',
        'is_active' => true,
    ]);

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    $copiedUnit = OrganizationUnit::query()
        ->where('organization_id', $targetOrg->id)
        ->firstOrFail();

    $positionCount = Position::query()
        ->where('organization_unit_id', $copiedUnit->id)
        ->count();

    expect($positionCount)->toBe(0);
});

test('rejects unauthorized user (cannot manage target org)', function (): void {
    $unauthorizedUser = User::factory()->create();
    // Give no permissions at all

    $sourceOrg = copyTestOrg('src-unauth');
    $targetOrg = copyTestOrg('tgt-unauth');

    copyTestUnit($sourceOrg, 'Unit');

    $this->actingAs($unauthorizedUser)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertForbidden();
});

test('audit log is created with correct counts', function (): void {
    bindFakeCodeGenerator();

    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-audit');
    $targetOrg = copyTestOrg('tgt-audit');

    $root = copyTestUnit($sourceOrg, 'Root');
    copyTestUnit($sourceOrg, 'Child', $root);

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    $log = AuditLog::query()
        ->where('event_type', AuditEventType::OrganizationUnitStructureCopied->value)
        ->latest()
        ->first();

    expect($log)->not->toBeNull();
    // Verify the audit log was created for the correct actor and target org
    expect($log->actor_user_id)->toBe($actor->getKey());
    expect($log->organization_id)->toBe($targetOrg->id);
    // new_values is stored as a JSON array; confirm it has values (counts, ids)
    expect($log->new_values)->not->toBeNull();
    expect($log->new_values)->toBeArray();
    // The values array contains: source_org_id, source_unit_id, target_org_id, target_parent_unit_id,
    // units_copied (2), positions_copied (0), copy_positions (false), status ('active')
    // Since WriteAuditLogAction::redact re-indexes array keys, we check by position or presence
    $values = array_values($log->new_values);
    expect(in_array(2, $values, true))->toBeTrue(); // units_copied = 2
    expect(in_array(0, $values, true))->toBeTrue(); // positions_copied = 0
});

test('source_unit_id must belong to source org', function (): void {
    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-validation');
    $targetOrg = copyTestOrg('tgt-validation');
    $otherOrg = copyTestOrg('other-validation');

    $unitFromOtherOrg = copyTestUnit($otherOrg, 'Unit In Other Org');

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => $unitFromOtherOrg->id, // belongs to $otherOrg, not $sourceOrg
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => null,
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertSessionHasErrors(['source_unit_id']);
});

test('target_parent_unit_id must belong to target org', function (): void {
    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('src-targetvalid');
    $targetOrg = copyTestOrg('tgt-targetvalid');
    $otherOrg = copyTestOrg('other-targetvalid');

    copyTestUnit($sourceOrg, 'Source Unit');
    $unitFromOtherOrg = copyTestUnit($otherOrg, 'Unit In Other Org');

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'source_unit_id' => null,
            'target_organization_id' => $targetOrg->id,
            'target_parent_unit_id' => $unitFromOtherOrg->id, // belongs to $otherOrg, not $targetOrg
            'copy_positions' => false,
            'copy_functional_relationships' => false,
            'status' => 'active',
        ])
        ->assertSessionHasErrors(['target_parent_unit_id']);
});

test('copying positions needs the position create permission', function (): void {
    bindFakeCodeGenerator();
    $sourceOrg = copyTestOrg('NOPOS-SRC');
    $targetOrg = copyTestOrg('NOPOS-TGT');
    copyTestUnit($sourceOrg, 'NOPOS-U1');

    $actor = copyTestAdminUser();
    $actor->roles()->first()->revokePermissionTo('positions.create');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $payload = [
        'source_organization_id' => $sourceOrg->id,
        'source_unit_id' => null,
        'target_organization_id' => $targetOrg->id,
        'target_parent_unit_id' => null,
        'copy_child_units' => true,
        'copy_functional_relationships' => false,
        'status' => 'active',
    ];

    $this->actingAs($actor->fresh())
        ->post(route('organization-units.copy-structure'), [...$payload, 'copy_positions' => true])
        ->assertForbidden();
});

test('the copy structure address opens its own page', function (): void {
    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('page-src');

    $this->actingAs($actor)
        ->get(route('organization-units.copy-structure.create', ['organization_id' => $sourceOrg->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('OrganizationUnits/CopyStructure')
            ->where('sourceOrganizationId', $sourceOrg->id)
            ->where('canCopyPositions', true));

    // The same URL the form posts to now answers a visit instead of 404.
    $this->actingAs($actor)->get('/organization-units/copy-structure')->assertOk();
});

test('the copy structure page needs the create permission', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('organization-units.copy-structure.create'))
        ->assertForbidden();
});

test('functional relationships are copied and re-pointed at the copies', function (): void {
    bindFakeCodeGenerator();
    $actor = copyTestAdminUser();
    Permission::findOrCreate('relationships.create', 'web');
    $actor->roles()->first()->givePermissionTo('relationships.create');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $sourceOrg = copyTestOrg('rel-src');
    $targetOrg = copyTestOrg('rel-tgt');
    $ownerOrg = copyTestOrg('rel-owner');
    $root = copyTestUnit($sourceOrg, 'Root');
    $child = copyTestUnit($sourceOrg, 'Child', $root);

    $base = ['relationship_type' => 'coordination', 'is_primary' => false, 'status' => 'active'];
    OrganizationUnitRelationship::query()->create([...$base, 'source_unit_id' => $child->id, 'target_type' => 'organization_unit', 'target_id' => $root->id]);
    OrganizationUnitRelationship::query()->create([...$base, 'source_unit_id' => $child->id, 'target_type' => 'organization', 'target_id' => $ownerOrg->id]);
    // Would point the copy at its own host organization: left out.
    OrganizationUnitRelationship::query()->create([...$base, 'source_unit_id' => $root->id, 'target_type' => 'organization', 'target_id' => $targetOrg->id]);

    $this->actingAs($actor->fresh())
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'target_organization_id' => $targetOrg->id,
            'copy_functional_relationships' => true,
            'status' => 'active',
        ])
        ->assertRedirect(route('organization-units.index', ['organization_id' => $targetOrg->id]));

    $newRoot = OrganizationUnit::query()->where('organization_id', $targetOrg->id)->where('name_en', 'Root')->firstOrFail();
    $newChild = OrganizationUnit::query()->where('organization_id', $targetOrg->id)->where('name_en', 'Child')->firstOrFail();

    $copied = OrganizationUnitRelationship::query()->whereIn('source_unit_id', [$newRoot->id, $newChild->id])->get();
    expect($copied)->toHaveCount(2)
        ->and($copied->firstWhere('target_type.value', 'organization_unit')->target_id)->toBe($newRoot->id)
        ->and($copied->firstWhere('target_type.value', 'organization')->target_id)->toBe($ownerOrg->id);
});

test('copying a unit under itself copies it once and stops', function (): void {
    bindFakeCodeGenerator();
    $actor = copyTestAdminUser();
    $org = copyTestOrg('self');
    $root = copyTestUnit($org, 'Root');
    $child = copyTestUnit($org, 'Child', $root);
    copyTestUnit($org, 'Grandchild', $child);

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $org->id,
            'source_unit_id' => $root->id,
            'target_organization_id' => $org->id,
            'target_parent_unit_id' => $child->id,
            'status' => 'active',
        ])
        ->assertSessionHasNoErrors();

    expect(OrganizationUnit::query()->where('organization_id', $org->id)->count())->toBe(6);
});

test('a copied head position stays the head of its new unit', function (): void {
    bindFakeCodeGenerator();
    $actor = copyTestAdminUser();
    $sourceOrg = copyTestOrg('head-src');
    $targetOrg = copyTestOrg('head-tgt');
    $unit = copyTestUnit($sourceOrg, 'Unit');
    Position::query()->create([
        'organization_id' => $sourceOrg->id,
        'organization_unit_id' => $unit->id,
        'title_en' => 'Director',
        'code' => 'POS-'.uniqid(),
        'job_position_code' => 'JPC-'.uniqid(),
        'is_active' => true,
        'is_unit_head' => true,
    ]);

    $this->actingAs($actor)
        ->post(route('organization-units.copy-structure'), [
            'source_organization_id' => $sourceOrg->id,
            'target_organization_id' => $targetOrg->id,
            'copy_positions' => true,
            'status' => 'active',
        ])
        ->assertSessionHasNoErrors();

    expect(Position::query()->where('organization_id', $targetOrg->id)->sole()->is_unit_head)->toBeTrue();
});
