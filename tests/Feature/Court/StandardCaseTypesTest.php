<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Court\Domain\Support\StandardCaseTypes;

/*
| The court's approved structure study (Megabit 2017 E.C.) names three services:
| a petition or direct suit, an appeal, and leave to appeal out of time. The Case
| Types page offers to add them; nothing is added on its own.
*/

function caseTypeManager(array $permissions = ['court.cases.types']): User
{
    $role = Role::query()->create(['name' => 'Court types '.uniqid(), 'guard_name' => 'web', 'scope_type' => 'global']);
    $role->givePermissionTo($permissions);
    $account = User::factory()->create();
    $account->assignRole($role);

    return $account;
}

it('offers the three services until they are in the list, then adds only the missing ones', function (): void {
    $manager = caseTypeManager();
    expect(DB::table('court_case_types')->count())->toBe(0);

    $this->actingAs($manager)->get(route('court.case-types.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Court/CaseTypes/Index')->has('standard_missing', 3));

    // The court already keeps one of them under its own number prefix: it is left as it is.
    DB::table('court_case_types')->insert(['name' => StandardCaseTypes::TYPES[1]['name'], 'prefix' => 'APL', 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($manager)->post(route('court.case-types.standard'))->assertRedirect(route('court.case-types.index'));

    $rows = DB::table('court_case_types')->orderBy('id')->get();
    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('name')->sort()->values()->all())->toBe(collect(StandardCaseTypes::TYPES)->pluck('name')->sort()->values()->all())
        ->and($rows->firstWhere('name', StandardCaseTypes::TYPES[1]['name'])->prefix)->toBe('APL')
        ->and($rows->firstWhere('name', StandardCaseTypes::TYPES[0]['name'])->prefix)->toBe(StandardCaseTypes::TYPES[0]['prefix'])
        ->and($rows->firstWhere('name', StandardCaseTypes::TYPES[2]['name'])->description)->not->toBeEmpty();

    // A second press adds nothing, and the offer is gone.
    $this->actingAs($manager)->post(route('court.case-types.standard'))->assertRedirect(route('court.case-types.index'));
    expect(DB::table('court_case_types')->count())->toBe(3);
    $this->actingAs($manager)->get(route('court.case-types.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('standard_missing', []));
});

it('keeps the three services to those who manage case types', function (): void {
    $this->actingAs(caseTypeManager(['court.cases.view']))->post(route('court.case-types.standard'))->assertForbidden();

    expect(DB::table('court_case_types')->count())->toBe(0);
});

it('names the services in both languages on the page', function (): void {
    foreach (['title', 'help', 'missing', 'load', 'loaded', 'none_missing'] as $key) {
        expect(__("court::case_types.standard.{$key}", [], 'en'))->not->toStartWith('court::')
            ->and(__("court::case_types.standard.{$key}", [], 'am'))->not->toStartWith('court::');
    }
});
