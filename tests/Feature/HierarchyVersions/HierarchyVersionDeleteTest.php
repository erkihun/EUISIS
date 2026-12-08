<?php

declare(strict_types=1);

use App\Enums\AuditEventType;
use App\Enums\HierarchyVersionStatus;
use App\Models\AuditLog;
use App\Models\HierarchyVersion;
use App\Models\Organization;
use App\Models\OrganizationEdge;
use App\Models\OrganizationType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * An archived structure version that holds no relationship can be deleted;
 * every other version stays.
 */
beforeEach(function (): void {
    foreach (['hierarchy-versions.viewAny', 'hierarchy-versions.view', 'hierarchy-versions.archive'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    Role::findOrCreate('Super Admin', 'web')->givePermissionTo(Permission::all());

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');

    $this->version = fn (HierarchyVersionStatus $status, string $name = 'Structure'): HierarchyVersion => HierarchyVersion::query()->create([
        'version_name' => $name, 'status' => $status, 'effective_from' => '2025-07-08',
    ]);
});

test('an archived version without relationships is deleted and the deletion is audited', function (): void {
    $version = ($this->version)(HierarchyVersionStatus::Archived);

    $this->actingAs($this->admin)
        ->delete(route('hierarchy-versions.destroy', $version))
        ->assertRedirect(route('hierarchy-versions.index'));

    expect(HierarchyVersion::query()->whereKey($version->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event_type', AuditEventType::HierarchyVersionDeleted->value)->where('auditable_id', $version->id)->exists())->toBeTrue();
});

test('a draft or published version is not deleted', function (HierarchyVersionStatus $status): void {
    $version = ($this->version)($status);

    $this->actingAs($this->admin)
        ->delete(route('hierarchy-versions.destroy', $version))
        ->assertSessionHasErrors('status');

    expect(HierarchyVersion::query()->whereKey($version->id)->exists())->toBeTrue();
})->with([HierarchyVersionStatus::Draft, HierarchyVersionStatus::Published]);

test('an archived version that holds a relationship is not deleted', function (): void {
    $version = ($this->version)(HierarchyVersionStatus::Archived);
    $type = OrganizationType::query()->create(['code' => 'DEL', 'name_en' => 'Type', 'name_am' => 'ዓይነት']);
    $organization = fn (string $code): Organization => Organization::query()->create(['organization_type_id' => $type->id, 'code' => $code, 'name_en' => $code, 'status' => 'active']);
    OrganizationEdge::query()->create([
        'hierarchy_version_id' => $version->id,
        'parent_organization_id' => $organization('DEL-P')->id,
        'child_organization_id' => $organization('DEL-C')->id,
        'relationship_type' => 'reports_to',
    ]);

    $this->actingAs($this->admin)
        ->delete(route('hierarchy-versions.destroy', $version))
        ->assertSessionHasErrors('status');

    expect(HierarchyVersion::query()->whereKey($version->id)->exists())->toBeTrue();
});

test('a user without the archive permission cannot delete', function (): void {
    $version = ($this->version)(HierarchyVersionStatus::Archived);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(['hierarchy-versions.viewAny', 'hierarchy-versions.view']);

    $this->actingAs($viewer)
        ->delete(route('hierarchy-versions.destroy', $version))
        ->assertForbidden();
});

test('the list offers the delete action only for an empty archived version', function (): void {
    ($this->version)(HierarchyVersionStatus::Archived, 'Old');

    $this->actingAs($this->admin)
        ->get(route('hierarchy-versions.index'))
        ->assertInertia(fn (Assert $page) => $page->where('versions.data.0.can.delete', true));

    ($this->version)(HierarchyVersionStatus::Draft, 'New');

    $this->actingAs($this->admin)
        ->get(route('hierarchy-versions.index', ['status' => 'draft']))
        ->assertInertia(fn (Assert $page) => $page->where('versions.data.0.can.delete', false));
});
