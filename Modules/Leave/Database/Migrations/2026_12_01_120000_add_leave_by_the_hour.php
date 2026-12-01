<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leave by the hour (ADR 0048). A leave type may be opened for requests of
 * a few hours of one working day; the request keeps the hours asked for and
 * the minutes of them that fall inside the employee's working hours, and is
 * counted as that share of the day. A share of a day needs two decimals
 * (two hours of an eight-hour day is 0.25), so the day columns that held one
 * decimal are widened. Whole and half days read exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional: every step is guarded so a failed run can be retried.
        if (! Schema::hasColumn('leave_types', 'allows_hours')) {
            Schema::table('leave_types', function (Blueprint $table): void {
                $table->boolean('allows_hours')->default(false)->after('allows_half_day');
            });
        }

        if (! Schema::hasColumn('leave_requests', 'minutes_counted')) {
            Schema::table('leave_requests', function (Blueprint $table): void {
                $table->string('from_time', 5)->nullable()->after('half_day_part');
                $table->string('to_time', 5)->nullable()->after('from_time');
                $table->unsignedSmallInteger('minutes_counted')->nullable()->after('to_time');
            });
        }

        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->decimal('days_counted', 7, 2)->change();
        });
        Schema::table('leave_request_days', function (Blueprint $table): void {
            $table->decimal('portion', 3, 2)->default(1)->change();
        });
        Schema::table('leave_ledger_entries', function (Blueprint $table): void {
            $table->decimal('days', 8, 2)->change();
        });
    }

    public function down(): void
    {
        // The widened day columns stay: narrowing them would round stored shares of a day.
        if (Schema::hasColumn('leave_requests', 'minutes_counted')) {
            Schema::table('leave_requests', function (Blueprint $table): void {
                $table->dropColumn(['from_time', 'to_time', 'minutes_counted']);
            });
        }
        if (Schema::hasColumn('leave_types', 'allows_hours')) {
            Schema::table('leave_types', function (Blueprint $table): void {
                $table->dropColumn('allows_hours');
            });
        }
    }
};
