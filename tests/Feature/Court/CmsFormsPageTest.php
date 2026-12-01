<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Modules\Court\Domain\Models\CaseType;
use Modules\Court\Domain\Models\CourtStaffMember as User;
use Modules\Court\Domain\Models\Role;

function cmsFormsAdmin(): User
{
    $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $user->roles()->syncWithoutDetaching([Role::query()->firstOrCreate(['name' => 'admin'])->id]);

    return $user;
}

test('case types are created and edited on the React form', function (): void {
    $admin = cmsFormsAdmin();

    $this->actingAs($admin)->get(route('court.case-types.create'))->assertInertia(fn (AssertableInertia $page) => $page->component('Court/CaseTypes/Form')->where('type', null));
    $this->actingAs($admin)->post(route('court.case-types.store'), ['name' => 'Tax', 'prefix' => 'TAX'])->assertRedirect(route('court.case-types.index'));
    $type = CaseType::query()->firstWhere('name', 'Tax');

    $this->actingAs($admin)->get(route('court.case-types.edit', $type->id))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Court/CaseTypes/Form')->where('type.name', 'Tax'));
});
