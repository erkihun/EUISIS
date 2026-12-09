<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Floating employees (ADR 0071, decisions 11-16): a floating employee may be
 * placed on a position of another institution. The period keeps the
 * institution the employee went to and the letter that ordered the placement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_floating_periods')) {
            return;
        }
        if (! Schema::hasColumn('employee_floating_periods', 'to_organization_id')) {
            Schema::table('employee_floating_periods', function (Blueprint $table): void {
                $table->uuid('to_organization_id')->nullable();
            });
        }
        if (! Schema::hasColumn('employee_floating_periods', 'placement_reference')) {
            Schema::table('employee_floating_periods', function (Blueprint $table): void {
                $table->string('placement_reference', 120)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee_floating_periods')) {
            return;
        }
        foreach (['to_organization_id', 'placement_reference'] as $column) {
            if (Schema::hasColumn('employee_floating_periods', $column)) {
                Schema::table('employee_floating_periods', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
