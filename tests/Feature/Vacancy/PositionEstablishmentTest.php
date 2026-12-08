<?php

declare(strict_types=1);

use App\Enums\EstablishmentStatus;
use App\Enums\OrganizationStatus;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\User;
use App\Services\Positions\PositionCapacityService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    app()->setLocale('en');

    foreach ([
        'position-establishments.viewAny',
        'position-establishments.view',
        'position-establishments.create',
        'position-establishments.update',
        'position-establishments.approve',
        'position-establishments.archive',
        'positions.viewAny',
    ] as $perm) {
        Permission::findOrCreate($perm, 'web');
    }

    Role::findOrCreate('Super Admin', 'web')->syncPermissions(Permission::all());
});

function makeTestOrganization(): Organization
{
    $orgType = OrganizationType::query()->firstOrCreate(
        ['code' => 'TEST-TYPE-EST'],
        ['name_en' => 'Test Type', 'is_active' => true],
    );

    return Organization::query()->create([
        'organization_type_id' => $orgType->id,
        'code' => 'ORG-EST-'.uniqid(),
        'name_en' => 'Test Organization',
        'status' => OrganizationStatus::Active,
        'effective_from' => now()->toDateString(),
    ]);
}

function superAdminForEstablishment(): User
{
    $user = User::factory()->create();
    $user->assignRole('Super Admin');

    return $user;
}

function makeEstablishment(array $overrides = []): PositionEstablishment
{
    $org = makeTestOrganization();
    $pos = (new Position)->forceFill([
        'organization_id' => $org->id,
        'job_position_code' => 'JPC-'.uniqid(),
        'title_en' => 'Test Position',
        'is_active' => true,
    ]);
    $pos->save();

    return PositionEstablishment::create(array_merge([
        'establishment_number' => 'EST-TEST-'.uniqid(),
        'organization_id' => $org->id,
        'position_id' => $pos->id,
        'approved_slots' => 3,
        'effective_from' => '2026-01-01',
        'status' => EstablishmentStatus::Draft->value,
    ], $overrides));
}

it('super admin can create a position establishment', function (): void {
    $user = superAdminForEstablishment();
    $org = makeTestOrganization();
    $pos = (new Position)->forceFill([
        'organization_id' => $org->id,
        'job_position_code' => 'JPC-'.uniqid(),
        'title_en' => 'My Position',
        'is_active' => true,
    ]);
    $pos->save();

    $response = $this->actingAs($user)->post(route('position-establishments.store'), [
        'organization_id' => $org->id,
        'position_id' => $pos->id,
        'approved_slots' => 5,
        'effective_from' => '2026-06-01',
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();

    expect(PositionEstablishment::where('position_id', $pos->id)->count())->toBe(1);
});

it('approved slots must be at least 1', function (): void {
    $user = superAdminForEstablishment();
    $org = makeTestOrganization();
    $pos = (new Position)->forceFill([
        'organization_id' => $org->id,
        'job_position_code' => 'JPC-'.uniqid(),
        'title_en' => 'My Position',
        'is_active' => true,
    ]);
    $pos->save();

    $response = $this->actingAs($user)->post(route('position-establishments.store'), [
        'organization_id' => $org->id,
        'position_id' => $pos->id,
        'approved_slots' => 0,
        'effective_from' => '2026-06-01',
    ]);

    $response->assertSessionHasErrors('approved_slots');
});

it('super admin can approve a draft establishment', function (): void {
    $user = superAdminForEstablishment();
    $establishment = makeEstablishment();

    expect($establishment->status)->toBe(EstablishmentStatus::Draft);

    $response = $this->actingAs($user)->post(route('position-establishments.approve', $establishment->id));

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();

    expect($establishment->fresh()->status)->toBe(EstablishmentStatus::Approved);
});

it('turns an approval for three seats into three positions, each with its own code and one seat', function (): void {
    $user = superAdminForEstablishment();
    $establishment = makeEstablishment(['approved_slots' => 3]);
    $origin = Position::query()->findOrFail($establishment->position_id);

    $this->actingAs($user)->post(route('position-establishments.approve', $establishment))->assertSessionHasNoErrors();

    $positions = Position::query()->where('organization_id', $origin->organization_id)->where('title_en', $origin->title_en)->get();
    $capacity = app(PositionCapacityService::class);

    expect($positions)->toHaveCount(3)
        ->and($positions->pluck('job_position_code')->unique())->toHaveCount(3)
        ->and($positions->pluck('job_position_code'))->toContain($origin->job_position_code)
        ->and($establishment->fresh()->approved_slots)->toBe(1);
    foreach ($positions as $position) {
        $records = PositionEstablishment::query()->where('position_id', $position->id)->get();
        expect($records)->toHaveCount(1)
            ->and($records->first()->status)->toBe(EstablishmentStatus::Approved)
            ->and($records->first()->approved_slots)->toBe(1)
            ->and($capacity->capacity($position->id))->toBe(1);
    }
});

it('cannot approve an already-approved establishment', function (): void {
    $user = superAdminForEstablishment();
    $establishment = makeEstablishment(['status' => EstablishmentStatus::Approved->value]);

    $response = $this->actingAs($user)->postJson(route('position-establishments.approve', $establishment->id));

    expect($response->status())->toBe(422);
});

it('super admin can view establishment index', function (): void {
    $user = superAdminForEstablishment();

    $response = $this->actingAs($user)->get(route('position-establishments.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('PositionEstablishments/Index'));
});

it('counts approved slots for today by default, including the last effective day', function (): void {
    $establishment = makeEstablishment([
        'status' => EstablishmentStatus::Approved->value, 'approved_slots' => 3,
        'effective_from' => now()->subMonth()->toDateString(), 'effective_to' => now()->toDateString(),
    ]);
    $capacity = app(PositionCapacityService::class);

    expect($capacity->approvedSlotsForPosition($establishment->position_id))->toBe(3)
        ->and($capacity->approvedSlotsForPosition($establishment->position_id, now()->addDay()))->toBe(0);
});

it('filters the establishment index by search and status like every other list', function (): void {
    makeEstablishment(['establishment_number' => 'EST-ALPHA', 'status' => EstablishmentStatus::Approved->value]);
    makeEstablishment(['establishment_number' => 'EST-BETA']);
    $user = superAdminForEstablishment();

    $this->actingAs($user)
        ->get(route('position-establishments.index', ['search' => 'alpha']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('PositionEstablishments/Index')
            ->has('establishments.data', 1)
            ->where('establishments.data.0.establishment_number', 'EST-ALPHA')
            ->where('filters.search', 'alpha')
        );

    $this->actingAs($user)
        ->get(route('position-establishments.index', ['status' => 'draft']))
        ->assertInertia(fn ($page) => $page
            ->has('establishments.data', 1)
            ->where('establishments.data.0.establishment_number', 'EST-BETA')
        );
});
