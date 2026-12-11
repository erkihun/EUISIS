<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Owner rule (2026-12-10): an employee has one subsidised meal a day, and a
 * second scan on the same day takes the next free day of the week; with no
 * day left the scan is refused. The scan engine applies this whatever a
 * policy row says. This brings the stored policies in line, so the policy
 * pages show the rule that is actually applied (some said five a day).
 *
 * Only the two usage settings change; amounts, dates and statuses do not.
 * Transactions keep the policy snapshot they were made with.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cafeteria_service_policies')) {
            return;
        }

        DB::table('cafeteria_service_policies')
            ->where(fn ($query) => $query->where('max_daily_uses', '!=', 1)
                ->orWhereNull('extra_scan_policy')
                ->orWhere('extra_scan_policy', '!=', 'deduct_next_available'))
            ->update(['max_daily_uses' => 1, 'extra_scan_policy' => 'deduct_next_available']);
    }

    public function down(): void
    {
        // The earlier per-policy values are not kept; the rule is the owner's.
    }
};
