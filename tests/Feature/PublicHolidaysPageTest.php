<?php

declare(strict_types=1);

use App\Models\PublicHoliday;
use App\Models\User;
use Database\Seeders\EthiopianPublicHolidaySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config(['security.mfa_enforce' => false]);
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleSeeder::class);
    (new EthiopianPublicHolidaySeeder)->run();

    $this->admin = User::factory()->create(['status' => 'active']);
    $this->admin->assignRole('Cafeteria Admin');
});

it('shows every holiday of a future year, estimated Muslim holidays marked', function (): void {
    $this->actingAs($this->admin)
        ->get(route('cafeteria.holidays.index', ['year' => 2035]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Cafeteria/Holidays/Index')
            ->where('year', 2035)
            ->has('holidays', 13)
            ->where('holidays.0.holiday_date', '2035-01-07')
            ->where('holidays.0.name_en', 'Ethiopian Christmas (Genna)')
            ->where('holidays.0.is_estimated', false)
            ->where('holidays', fn ($holidays): bool => collect($holidays)->firstWhere('name_en', 'Eid al-Fitr')['is_estimated'] === true
                && collect($holidays)->firstWhere('name_en', 'Ethiopian Easter (Fasika)')['holiday_date'] === '2035-04-29'));
});

it('records an announced Eid date that replaces the estimate', function (): void {
    $this->actingAs($this->admin)
        ->post(route('cafeteria.holidays.store'), [
            'name_en' => 'Eid al-Fitr', 'name_am' => 'ዒድ አል ፈጥር',
            'holiday_date' => '2027-03-10', 'is_recurring' => false,
            'recurrence_rule' => 'eid_al_fitr', 'is_active' => true,
        ])
        ->assertRedirect(route('cafeteria.holidays.index'))
        ->assertSessionHasNoErrors();

    expect(PublicHoliday::query()->whereDate('holiday_date', '2027-03-10')->sole()->recurrence_rule)->toBe('eid_al_fitr');

    $this->actingAs($this->admin)
        ->get(route('cafeteria.holidays.index', ['year' => 2027]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('holidays', fn ($holidays): bool => collect($holidays)->where('name_en', 'Eid al-Fitr')->pluck('holiday_date')->all() === ['2027-03-10']
                && collect($holidays)->firstWhere('name_en', 'Eid al-Fitr')['is_estimated'] === false));
});

it('keeps a computed holiday computed when its names are edited', function (): void {
    $fasika = PublicHoliday::query()->where('recurrence_rule', 'fasika')->sole();

    $this->actingAs($this->admin)
        ->patch(route('cafeteria.holidays.update', $fasika), [
            'name_en' => 'Fasika', 'name_am' => 'ፋሲካ',
            'holiday_date' => $fasika->holiday_date->toDateString(),
            'is_recurring' => true, 'recurrence_type' => 'computed', 'recurrence_rule' => 'fasika',
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();

    expect($fasika->fresh())->recurrence_type->toBe('computed')->recurrence_rule->toBe('fasika')->name_en->toBe('Fasika');
});
