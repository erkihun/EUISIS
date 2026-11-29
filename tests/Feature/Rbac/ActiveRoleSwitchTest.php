<?php

declare(strict_types=1);

use App\Enums\AuditEventType;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\ActiveRole;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

function activeRoleScenario(): array
{
    foreach (['employees.view', 'employees.create', 'leave.view'] as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $hr = Role::query()->create(['name' => 'Switch HR', 'name_am' => 'የሰው ኃይል ሙከራ', 'guard_name' => 'web']);
    $hr->givePermissionTo(['employees.view', 'employees.create']);
    $leave = Role::query()->create(['name' => 'Switch Leave', 'guard_name' => 'web']);
    $leave->givePermissionTo(['leave.view']);

    $user = User::factory()->create();
    $user->assignRole([$hr, $leave]);

    return [$user, $hr, $leave];
}

test('a person with two roles sees one role at a time, the larger one first', function () {
    [$user, $hr, $leave] = activeRoleScenario();

    $this->actingAs($user)->get('/profile')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.roles', ['Switch HR'])
        ->where('auth.permissions', fn ($permissions) => collect($permissions)->sort()->values()->all() === ['employees.create', 'employees.view'])
        ->where('auth.roleSwitcher.active', $hr->id)
        ->has('auth.roleSwitcher.roles', 2)
    );

    expect($user->can('employees.view'))->toBeTrue()
        ->and($user->can('leave.view'))->toBeFalse();
});

test('switching the role changes the work shown and is audited', function () {
    [$user, $hr, $leave] = activeRoleScenario();

    $this->actingAs($user)->post(route('active-role.switch'), ['role_id' => $leave->id])
        ->assertRedirect(route('dashboard'));

    expect(session(ActiveRole::SESSION_KEY))->toBe($leave->id);

    $this->get('/profile')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.roles', ['Switch Leave'])
        ->where('auth.permissions', ['leave.view'])
        ->where('auth.roleSwitcher.active', $leave->id)
    );
    expect($user->can('employees.view'))->toBeFalse()
        ->and($user->can('leave.view'))->toBeTrue();

    $this->assertDatabaseHas('audit_logs', [
        'event_type' => AuditEventType::ActiveRoleSwitched->value,
        'actor_user_id' => $user->id,
    ]);

    // The roles stored on the account are untouched.
    expect($user->roles()->pluck('name')->sort()->values()->all())->toBe(['Switch HR', 'Switch Leave']);
});

test('only a role on the account can be chosen', function () {
    [$user] = activeRoleScenario();
    $other = Role::query()->create(['name' => 'Not Mine', 'guard_name' => 'web']);

    $this->actingAs($user)->post(route('active-role.switch'), ['role_id' => $other->id])->assertForbidden();
});

test('a person with one role has no switcher and keeps every permission', function () {
    [, $hr] = activeRoleScenario();
    $user = User::factory()->create();
    $user->assignRole($hr);

    $this->actingAs($user)->get('/profile')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.roleSwitcher', null)
        ->where('auth.roles', ['Switch HR'])
    );
});

test('Super Admin is the default role and switching away drops its bypass', function () {
    [$user, , $leave] = activeRoleScenario();
    $user->assignRole(Role::findOrCreate('Super Admin', 'web'));

    $this->actingAs($user)->get('/profile')->assertInertia(fn (Assert $page) => $page->where('auth.isSuperAdmin', true));

    $this->post(route('active-role.switch'), ['role_id' => $leave->id]);

    $this->get('/profile')->assertInertia(fn (Assert $page) => $page
        ->where('auth.isSuperAdmin', false)
        ->has('auth.roleSwitcher.roles', 3)
    );
    expect($user->can('employees.view'))->toBeFalse();
});
