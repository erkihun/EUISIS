<?php

declare(strict_types=1);

use Database\Seeders\CafeteriaDayRuleSeeder;
use Modules\Cafeteria\Domain\Models\CafeteriaDayRule;

it('fills the week once and never resets a day the administrators changed', function (): void {
    $this->seed(CafeteriaDayRuleSeeder::class);
    expect(CafeteriaDayRule::query()->count())->toBe(7);

    $saturday = CafeteriaDayRule::query()->where('day_of_week', 6)->firstOrFail();
    $saturday->forceFill(['is_open' => true, 'is_subsidy_day' => true])->save();

    $this->seed(CafeteriaDayRuleSeeder::class);

    expect(CafeteriaDayRule::query()->count())->toBe(7)
        ->and($saturday->fresh()->is_open)->toBeTrue()
        ->and($saturday->fresh()->is_subsidy_day)->toBeTrue()
        ->and($saturday->fresh()->id)->toBe($saturday->id);
});
