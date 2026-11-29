<?php

declare(strict_types=1);

use App\Actions\Employees\RefreshDuplicateFlagsAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Duplicate warnings used to stay open after the records were corrected, so
 * "Duplicate Risk" never went down. Flags are now rechecked on every change;
 * this resolves the ones that were already stale. Data only and safe to rerun.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_duplicate_flags') || ! Schema::hasTable('employees')) {
            return;
        }

        app(RefreshDuplicateFlagsAction::class)->all();
    }

    public function down(): void
    {
        // Resolved flags described records that no longer match; nothing to restore.
    }
};
