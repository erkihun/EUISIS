<?php

declare(strict_types=1);

use App\Enums\AuditEventType;
use App\Enums\HierarchyVersionStatus;
use App\Models\AuditLog;
use App\Models\HierarchyVersion;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * ADR 0041 — a Super Admin may send the published structure version back to
 * draft; the version it replaced goes back in force.
 */
beforeEach(function (): void {
    foreach (['hierarchy-versions.viewAny', 'hierarchy-versions.view', 'hierarchy-versions.update', 'hierarchy-versions.publish', 'hierarchy-versions.archive'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    Role::findOrCreate('Super Admin', 'web')->givePermissionTo(Permission::all());
    Role::findOrCreate('City Admin', 'web')->givePermissionTo(Permission::all());

    $this->previous = HierarchyVersion::query()->create([
        'version_name' => 'Structure 2025',
        'status' => HierarchyVersionStatus::Archived,
        'effective_from' => '2025-07-08',
        'effective_to' => '2026-07-07',
        'approval_date' => '2025-07-01 09:00:00',
    ]);

    $this->current = HierarchyVersion::query()->create([
        'version_name' => 'Structure 2026',
        'status' => HierarchyVersionStatus::Published,
        'effective_from' => '2026-07-08',
        'approval_date' => '2026-07-01 09:00:00',
    ]);
});

function returnToDraftUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('a super admin sends the published version back to draft and the previous one returns', function (): void {
    $this->actingAs(returnToDraftUser('Super Admin'))
        ->post(route('hierarchy-versions.return-to-draft', $this->current))
        ->assertRedirect(route('hierarchy-versions.show', $this->current));

    expect($this->current->fresh()->status)->toBe(HierarchyVersionStatus::Draft)
        ->and($this->current->fresh()->approval_date)->toBeNull()
        ->and($this->previous->fresh()->status)->toBe(HierarchyVersionStatus::Published)
        ->and($this->previous->fresh()->effective_to)->toBeNull();

    expect(AuditLog::query()->where('event_type', AuditEventType::HierarchyVersionReturnedToDraft->value)->where('auditable_id', $this->current->id)->exists())->toBeTrue();
});

test('without an earlier version nothing else is published', function (): void {
    $this->previous->delete();

    $this->actingAs(returnToDraftUser('Super Admin'))
        ->post(route('hierarchy-versions.return-to-draft', $this->current))
        ->assertRedirect();

    expect($this->current->fresh()->status)->toBe(HierarchyVersionStatus::Draft)
        ->and(HierarchyVersion::query()->where('status', HierarchyVersionStatus::Published)->exists())->toBeFalse();
});

test('a version archived by hand is never brought back', function (): void {
    $this->previous->update(['approval_date' => null]);

    $this->actingAs(returnToDraftUser('Super Admin'))
        ->post(route('hierarchy-versions.return-to-draft', $this->current));

    expect($this->previous->fresh()->status)->toBe(HierarchyVersionStatus::Archived);
});

test('only a super admin may do it, and only on the published version', function (): void {
    $this->actingAs(returnToDraftUser('City Admin'))
        ->post(route('hierarchy-versions.return-to-draft', $this->current))
        ->assertForbidden();

    $this->actingAs(returnToDraftUser('Super Admin'))
        ->post(route('hierarchy-versions.return-to-draft', $this->previous))
        ->assertForbidden();

    expect($this->current->fresh()->status)->toBe(HierarchyVersionStatus::Published);
});

test('the button is offered to a super admin on the published version only', function (): void {
    $this->actingAs(returnToDraftUser('Super Admin'))
        ->get(route('hierarchy-versions.show', $this->current))
        ->assertInertia(fn (Assert $page) => $page->where('can.returnToDraft', true));

    $this->actingAs(returnToDraftUser('City Admin'))
        ->get(route('hierarchy-versions.show', $this->current))
        ->assertInertia(fn (Assert $page) => $page->where('can.returnToDraft', false));

    $this->actingAs(returnToDraftUser('Super Admin'))
        ->get(route('hierarchy-versions.show', $this->previous))
        ->assertInertia(fn (Assert $page) => $page->where('can.returnToDraft', false));
});
