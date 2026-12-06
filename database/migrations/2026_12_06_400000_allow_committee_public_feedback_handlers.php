<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Complaints and appeals are assigned to a committee (handler_type
 * 'committee'), but the PostgreSQL check written with the table only knew
 * 'user', 'organization_unit' and 'role', so on PostgreSQL every assignment
 * to a committee was refused. The check is widened; other engines carry no
 * such check.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE public_feedback_assignments DROP CONSTRAINT IF EXISTS pfa_handler_type_chk');
        DB::statement("ALTER TABLE public_feedback_assignments ADD CONSTRAINT pfa_handler_type_chk CHECK (handler_type IN ('user', 'organization_unit', 'role', 'committee'))");
    }

    public function down(): void
    {
        // Narrowing the check again would refuse committee assignments already recorded.
    }
};
