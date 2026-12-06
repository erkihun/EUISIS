<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Cafeteria\Domain\Models\CafeteriaDayRule;

class CafeteriaDayRuleSeeder extends Seeder
{
    public function run(): void
    {
        $days = [
            ['day' => 1, 'name' => 'Monday',    'open' => true,  'subsidy' => true],
            ['day' => 2, 'name' => 'Tuesday',   'open' => true,  'subsidy' => true],
            ['day' => 3, 'name' => 'Wednesday', 'open' => true,  'subsidy' => true],
            ['day' => 4, 'name' => 'Thursday',  'open' => true,  'subsidy' => true],
            ['day' => 5, 'name' => 'Friday',    'open' => true,  'subsidy' => true],
            ['day' => 6, 'name' => 'Saturday',  'open' => false, 'subsidy' => false],
            ['day' => 7, 'name' => 'Sunday',    'open' => false, 'subsidy' => false],
        ];

        // Adds only the days that have no rule yet. A day the administrators
        // already set (open, subsidy, hours) is never reset, so the seeder is
        // safe to run again on a configured server.
        foreach ($days as $d) {
            if (CafeteriaDayRule::query()->where('day_of_week', $d['day'])->exists()) {
                continue;
            }

            $rule = new CafeteriaDayRule([
                'day_of_week' => $d['day'],
                'is_open' => $d['open'],
                'is_subsidy_day' => $d['subsidy'],
                'is_active' => true,
            ]);
            $rule->id = (string) Str::uuid();
            $rule->save();
        }
    }
}
