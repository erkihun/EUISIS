<?php

declare(strict_types=1);

// migration-safety: reviewed — one nullable column added and backfilled from organization_unit_id; no rows removed.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0042 (owner 2026-11-29): an institution handles public complaints
 * through a complaint committee, a complaint team or a complaint
 * directorate, set up on separate pages like the employee grievance ones.
 * `kind` says which; it is null for Tip-off and feedback units. Existing
 * complaint bodies keep working: one with no work unit is a committee,
 * one tied to a work unit becomes a team.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('public_case_handling_units', 'kind')) {
            Schema::table('public_case_handling_units', function (Blueprint $table): void {
                $table->string('kind', 20)->nullable()->after('stage');
            });
        }
        DB::table('public_case_handling_units')->where('case_type', 'complaint')->whereNull('kind')->whereNull('organization_unit_id')->update(['kind' => 'committee']);
        DB::table('public_case_handling_units')->where('case_type', 'complaint')->whereNull('kind')->whereNotNull('organization_unit_id')->update(['kind' => 'team']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('public_case_handling_units', 'kind')) {
            Schema::table('public_case_handling_units', function (Blueprint $table): void {
                $table->dropColumn('kind');
            });
        }
    }
};
