<?php

declare(strict_types=1);

use App\Actions\Employees\RegisterEmployeeAction;
use App\Backbone\Commands\EndAssignment;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Enums\EstablishmentStatus;
use App\Enums\OrganizationStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * The assignment lock on positions (ADR 0055, the owner's rule of 2026-12-05):
 * an approved position is locked at once, nobody can place an employee on it,
 * a user with the unlock authority opens the one that is needed, and the
 * placement locks it again.
 */

beforeEach(function (): void {
    foreach ([
        'position-establishments.create', 'position-establishments.approve', 'position-establishments.view', 'position-establishments.viewAny',
        'positions.viewAny', 'positions.view', 'positions.unlock',
    ] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
});

function lockTestOrg(string $code): Organization
{
    $type = OrganizationType::query()->firstOrCreate(['code' => 'DEPT'], ['name_en' => 'Department']);

    return Organization::query()->create([
        'organization_type_id' => $type->id, 'code' => $code, 'name_en' => 'Organization '.$code, 'status' => OrganizationStatus::Active,
    ]);
}

function lockTestActor(string ...$permissions): User
{
    $user = User::factory()->create();
    foreach ($permissions as $permission) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

function lockTestRegister(Organization $org, Position $position, string $number, User $actor): Employee
{
    return app(RegisterEmployeeAction::class)->execute(
        ['employee_number' => $number, 'first_name' => 'Lock', 'last_name' => $number, 'full_name' => 'Lock '.$number, 'status' => EmployeeStatus::Active],
        ['organization_id' => $org->id, 'position_id' => $position->id, 'effective_from' => now()->toDateString()],
        $actor,
    );
}

test('a vacant approved position is locked at once, opened by the unlock authority, carries no lock once filled and locks again when vacated', function (): void {
    $org = lockTestOrg('LOCK-A');
    $position = Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Records officer', 'job_position_code' => 'LOCK-A-1', 'is_active' => true]);
    $approver = lockTestActor('position-establishments.create', 'position-establishments.approve', 'position-establishments.view', 'position-establishments.viewAny');
    $registrar = User::factory()->create();

    expect($position->locked_at)->toBeNull();

    $this->actingAs($approver)->post(route('positions.approve-establishment', $position))->assertRedirect();
    $position->refresh();
    expect($position->locked_at)->not->toBeNull()
        ->and((int) $position->locked_by)->toBe((int) $approver->id)
        ->and(AuditLog::query()->where('event_type', AuditEventType::PositionLocked->value)->where('auditable_id', $position->id)->exists())->toBeTrue();

    // Nobody can place an employee on a locked position, and the lock is named before the seat count.
    try {
        lockTestRegister($org, $position, 'LOCK-A-E1', $registrar);
        $this->fail('A locked position accepted an employee.');
    } catch (ValidationException $e) {
        expect($e->errors()['position_id'][0])->toBe(__('validation.position_locked'));
    }
    expect(Employee::query()->where('employee_number', 'LOCK-A-E1')->exists())->toBeFalse();

    // Only the unlock authority opens it.
    $this->actingAs(lockTestActor('positions.view'))->post(route('positions.unlock', $position), ['reason' => 'New hire'])->assertForbidden();
    $unlocker = lockTestActor('positions.view', 'positions.unlock');
    // The reason is required for the audit.
    $this->actingAs($unlocker)->post(route('positions.unlock', $position), ['reason' => '  '])->assertSessionHasErrors('reason');
    expect($position->fresh()->locked_at)->not->toBeNull();
    $this->actingAs($unlocker)->post(route('positions.unlock', $position), ['reason' => 'New hire'])
        ->assertRedirect()->assertSessionHas('flash', fn (array $flash) => $flash['type'] === 'success');
    $position->refresh();
    expect($position->locked_at)->toBeNull()
        ->and((int) $position->unlocked_by)->toBe((int) $unlocker->id)
        ->and($position->unlock_reason)->toBe('New hire')
        ->and(AuditLog::query()->where('event_type', AuditEventType::PositionUnlocked->value)->where('auditable_id', $position->id)->exists())->toBeTrue();

    // The placement goes through; a filled position carries no lock at all.
    $employee = lockTestRegister($org, $position, 'LOCK-A-E1', $registrar);
    expect($employee->fresh()->currentAssignment?->position_id)->toBe($position->id);
    $position->refresh();
    expect($position->locked_at)->toBeNull()
        ->and($position->unlocked_at)->toBeNull()
        ->and($position->unlock_reason)->toBeNull();
    $this->actingAs($unlocker)->get(route('positions.show', $position))
        ->assertInertia(fn (Assert $page) => $page->where('position.is_locked', false)->where('position.open_until', null));

    // When the employee leaves, the vacated position locks again.
    DB::transaction(fn () => app(EndAssignment::class)->execute($employee->fresh(), now(), 'resigned'));
    expect($position->fresh()->locked_at)->not->toBeNull();

    // Opened again without a placement, the unlocker can close it by hand.
    $this->actingAs($unlocker)->post(route('positions.unlock', $position), ['reason' => 'Letter 12/2019'])->assertRedirect();
    expect($position->fresh()->locked_at)->toBeNull();
    $this->actingAs($unlocker)->post(route('positions.lock', $position))->assertRedirect();
    expect($position->fresh()->locked_at)->not->toBeNull();
});

test('a position that was never approved has no lock and accepts an employee as before', function (): void {
    $org = lockTestOrg('LOCK-B');
    $position = Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Clerk', 'job_position_code' => 'LOCK-B-1', 'is_active' => true]);

    $employee = lockTestRegister($org, $position, 'LOCK-B-E1', User::factory()->create());

    expect($employee->fresh()->currentAssignment?->position_id)->toBe($position->id)
        ->and($position->fresh()->locked_at)->toBeNull()
        ->and(PositionEstablishment::query()->where('position_id', $position->id)->where('status', EstablishmentStatus::Approved)->exists())->toBeFalse();
});

test('the registry and the position page show the lock and offer the unlock action to the authority only', function (): void {
    $org = lockTestOrg('LOCK-C');
    $position = Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Auditor', 'job_position_code' => 'LOCK-C-1', 'is_active' => true]);
    $approver = lockTestActor('position-establishments.create', 'position-establishments.approve', 'position-establishments.view', 'position-establishments.viewAny');
    $this->actingAs($approver)->post(route('positions.approve-establishment', $position))->assertRedirect();

    $unlocker = lockTestActor('positions.viewAny', 'positions.view', 'positions.unlock');
    $this->actingAs($unlocker)->get(route('positions.index', ['search' => 'LOCK-C-1']))
        ->assertInertia(fn (Assert $page) => $page->component('Positions/Index')
            ->where('can.unlock', true)
            ->where('positions.0.is_locked', true)
            ->where('positions.0.can.unlock', true));
    $this->actingAs($unlocker)->get(route('positions.show', $position))
        ->assertInertia(fn (Assert $page) => $page->component('Positions/Show')->where('position.is_locked', true)->where('position.is_approved', true)->where('position.can.unlock', true));

    // The employee form lists the position with its lock, so the registrar sees it before choosing.
    $super = User::factory()->create();
    $super->assignRole(Role::findOrCreate('Super Admin', 'web'));
    $this->actingAs($super)->get(route('employees.create', ['organization_id' => $org->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Employees/Create')
            ->where('positions', fn ($positions) => collect($positions)->firstWhere('id', $position->id)['is_locked'] === true));

    $viewer = lockTestActor('positions.viewAny', 'positions.view');
    $this->actingAs($viewer)->get(route('positions.index', ['search' => 'LOCK-C-1']))
        ->assertInertia(fn (Assert $page) => $page->where('can.unlock', false)->where('positions.0.is_locked', true)->where('positions.0.can.unlock', false));
});

test('an opening that is not used in time locks again on its own, before a placement and by the daily run', function (): void {
    config(['positions.unlock_expiry_days' => 7]);
    $org = lockTestOrg('LOCK-D');
    $make = fn (string $code): Position => Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Officer '.$code, 'job_position_code' => $code, 'is_active' => true]);
    $approver = lockTestActor('position-establishments.create', 'position-establishments.approve', 'position-establishments.view', 'position-establishments.viewAny');
    $unlocker = lockTestActor('positions.view', 'positions.unlock');
    [$first, $second] = [$make('LOCK-D-1'), $make('LOCK-D-2')];
    foreach ([$first, $second] as $position) {
        $this->actingAs($approver)->post(route('positions.approve-establishment', $position))->assertRedirect();
        $this->actingAs($unlocker)->post(route('positions.unlock', $position), ['reason' => 'Hire'])->assertRedirect();
    }
    expect($first->fresh()->locked_at)->toBeNull();

    $this->travel(8)->days();

    // A placement after the deadline is refused: the opening has expired.
    try {
        lockTestRegister($org, $first, 'LOCK-D-E1', User::factory()->create());
        $this->fail('An expired opening accepted an employee.');
    } catch (ValidationException $e) {
        expect($e->errors()['position_id'][0])->toBe(__('validation.position_locked'));
    }
    // The screens already show it locked; the daily run then closes it for good.
    $this->actingAs(lockTestActor('positions.viewAny', 'positions.view'))->get(route('positions.show', $first))
        ->assertInertia(fn (Assert $page) => $page->where('position.is_locked', true)->where('position.open_until', null));

    // It can be opened afresh from that state.
    $this->actingAs($unlocker)->post(route('positions.unlock', $first), ['reason' => 'Hire again'])->assertRedirect();
    expect($first->fresh()->unlocked_at->isToday())->toBeTrue();
    $this->actingAs($unlocker)->post(route('positions.lock', $first))->assertRedirect();

    // The daily run locks every expired opening, and records it as the system.
    $this->artisan('positions:settle-locks')->assertSuccessful();
    expect($first->fresh()->locked_at)->not->toBeNull()
        ->and($second->fresh()->locked_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event_type', AuditEventType::PositionLocked->value)->where('auditable_id', $second->id)->whereNull('actor_user_id')->exists())->toBeTrue();
});

test('within the allowed days the opening holds and the position page says until when', function (): void {
    config(['positions.unlock_expiry_days' => 7]);
    $org = lockTestOrg('LOCK-E');
    $position = Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Cashier', 'job_position_code' => 'LOCK-E-1', 'is_active' => true]);
    $approver = lockTestActor('position-establishments.create', 'position-establishments.approve', 'position-establishments.view', 'position-establishments.viewAny');
    $this->actingAs($approver)->post(route('positions.approve-establishment', $position))->assertRedirect();
    $unlocker = lockTestActor('positions.viewAny', 'positions.view', 'positions.unlock');
    $this->actingAs($unlocker)->post(route('positions.unlock', $position), ['reason' => 'Hire'])->assertRedirect();

    $this->travel(6)->days();
    $this->artisan('positions:settle-locks')->assertSuccessful();
    expect($position->fresh()->locked_at)->toBeNull();
    $this->actingAs($unlocker)->get(route('positions.show', $position))
        ->assertInertia(fn (Assert $page) => $page->where('position.is_locked', false)->where('position.open_until', fn ($value) => is_string($value) && $value !== ''));

    $employee = lockTestRegister($org, $position, 'LOCK-E-E1', User::factory()->create());
    expect($employee->fresh()->currentAssignment?->position_id)->toBe($position->id);
});

test('approving a position that already has its employee leaves it without a lock; the daily run locks vacant approved ones', function (): void {
    $org = lockTestOrg('LOCK-F');
    $filled = Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Driver', 'job_position_code' => 'LOCK-F-1', 'is_active' => true]);
    $vacant = Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Guard', 'job_position_code' => 'LOCK-F-2', 'is_active' => true]);
    lockTestRegister($org, $filled, 'LOCK-F-E1', User::factory()->create());
    $approver = lockTestActor('position-establishments.create', 'position-establishments.approve', 'position-establishments.view', 'position-establishments.viewAny');

    $this->actingAs($approver)->post(route('positions.approve-establishments'), ['position_ids' => [$filled->id, $vacant->id]])->assertRedirect();

    expect($filled->fresh()->locked_at)->toBeNull()
        ->and($vacant->fresh()->locked_at)->not->toBeNull();

    // An approval written outside the action (an import, a seeder) is caught by the daily run.
    $other = Position::query()->create(['organization_id' => $org->id, 'title_en' => 'Clerk', 'job_position_code' => 'LOCK-F-3', 'is_active' => true]);
    PositionEstablishment::query()->create(['establishment_number' => 'LOCK-F-EST', 'organization_id' => $org->id, 'position_id' => $other->id, 'approved_slots' => 1, 'effective_from' => '2025-01-01', 'status' => 'approved']);
    $this->artisan('positions:settle-locks')->assertSuccessful();
    expect($other->fresh()->locked_at)->not->toBeNull()
        ->and($filled->fresh()->locked_at)->toBeNull();
});
