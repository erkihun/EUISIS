<?php

declare(strict_types=1);

use Database\Seeders\EthiopianPublicHolidaySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Holidays worked out each year (Genna, Siklet, Fasika, the two Eids and
 * Mawlid) carry recurrence_type "computed" and a recurrence_rule. A one-off
 * holiday with a recurrence_rule is the confirmed date of that holiday and
 * replaces the computed estimate near it.
 *
 * On an installation that already has the national holiday list, Genna moves
 * from "Tahsas 29 every year" (a day late after a leap year) to its rule and
 * the movable holidays are added, so nobody has to enter them per year.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('public_holidays', 'recurrence_rule')) {
            Schema::table('public_holidays', function (Blueprint $table): void {
                $table->string('recurrence_rule', 40)->nullable()->after('recurrence_type');
            });
        }

        $seeded = DB::table('public_holidays')
            ->where('name_en', 'Ethiopian New Year (Enkutatash)')
            ->whereNull('deleted_at')
            ->exists();

        if ($seeded) {
            (new EthiopianPublicHolidaySeeder)->run();
        }
    }

    public function down(): void
    {
        DB::table('public_holidays')
            ->where('recurrence_type', 'computed')
            ->where('recurrence_rule', 'genna')
            ->update(['recurrence_type' => 'ethiopian']);

        // Without the rule column the other computed entries mean nothing.
        DB::table('public_holidays')
            ->where('recurrence_type', 'computed')
            ->update(['is_active' => false, 'is_recurring' => false]);

        if (Schema::hasColumn('public_holidays', 'recurrence_rule')) {
            Schema::table('public_holidays', function (Blueprint $table): void {
                $table->dropColumn('recurrence_rule');
            });
        }
    }
};
