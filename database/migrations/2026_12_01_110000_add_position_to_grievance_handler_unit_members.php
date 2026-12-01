<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision (2026-12-01): a Team, Directorate or Bureau Head member is on
 * the institution's regular structure, so the term is not ended by hand. It
 * lasts until the employee leaves that work unit or job position. The job
 * position held when the member was named is kept here so a later change can
 * be seen. Earlier terms have none and are followed by work unit only.
 * Guarded so a retry on MySQL can resume.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('grievance_handler_unit_members', 'position_id')) {
            Schema::table('grievance_handler_unit_members', function (Blueprint $table): void {
                $table->uuid('position_id')->nullable()->after('responsibility');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('grievance_handler_unit_members', 'position_id')) {
            Schema::table('grievance_handler_unit_members', function (Blueprint $table): void {
                $table->dropColumn('position_id');
            });
        }
    }
};
