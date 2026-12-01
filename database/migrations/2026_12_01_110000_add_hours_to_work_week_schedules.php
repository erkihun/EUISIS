<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Working Days (ADR 0048). A work week schedule gains its working hours
 * (for each working day one or two periods, "HH:MM" in the business
 * timezone) and a mark for the one schedule whose days count statutory
 * deadlines. Both start empty: until someone enters hours nothing is
 * calculated from them, and until a schedule is marked the deadlines keep
 * the week in config/civil_service.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional: every step is guarded so a failed run can be retried.
        if (! Schema::hasColumn('work_week_schedules', 'hours')) {
            Schema::table('work_week_schedules', function (Blueprint $table): void {
                $table->json('hours')->nullable()->after('days');
            });
        }
        if (! Schema::hasColumn('work_week_schedules', 'counts_statutory_deadlines')) {
            Schema::table('work_week_schedules', function (Blueprint $table): void {
                $table->boolean('counts_statutory_deadlines')->default(false)->after('is_default');
            });
        }
    }

    public function down(): void
    {
        foreach (['hours', 'counts_statutory_deadlines'] as $column) {
            if (Schema::hasColumn('work_week_schedules', $column)) {
                Schema::table('work_week_schedules', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
