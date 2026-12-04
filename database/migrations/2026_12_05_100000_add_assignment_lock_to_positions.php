<?php

declare(strict_types=1);

use App\Enums\EstablishmentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The assignment lock on a position (ADR 0055): an approved position is locked
 * at once, so nobody can place an employee on it until a user with the unlock
 * authority opens it; the placement locks it again. `locked_at` set = locked.
 * Positions already approved when this runs are locked as of their approval.
 * The user ids carry no foreign key: on SQLite adding one rebuilds `positions`
 * and breaks its composite unique index; the audit log keeps the actor anyway.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table): void {
            if (! Schema::hasColumn('positions', 'locked_at')) {
                $table->dateTime('locked_at')->nullable()->after('is_unit_head');
            }
            if (! Schema::hasColumn('positions', 'locked_by')) {
                $table->unsignedBigInteger('locked_by')->nullable()->after('locked_at');
            }
            if (! Schema::hasColumn('positions', 'unlocked_at')) {
                $table->dateTime('unlocked_at')->nullable()->after('locked_by');
            }
            if (! Schema::hasColumn('positions', 'unlocked_by')) {
                $table->unsignedBigInteger('unlocked_by')->nullable()->after('unlocked_at');
            }
            if (! Schema::hasColumn('positions', 'unlock_reason')) {
                $table->string('unlock_reason', 500)->nullable()->after('unlocked_by');
            }
        });

        // Vacant approved positions are locked as of their approval; a position
        // that has its employee carries no lock (the owner's rule, ADR 0055).
        $approved = DB::table('position_establishments')
            ->where('status', EstablishmentStatus::Approved->value)
            ->whereNull('deleted_at')
            ->whereNotNull('position_id')
            ->orderBy('approved_at')
            ->get(['position_id', 'approved_at', 'approved_by']);
        foreach ($approved as $establishment) {
            $slots = (int) DB::table('position_establishments')->where('position_id', $establishment->position_id)
                ->where('status', EstablishmentStatus::Approved->value)->whereNull('deleted_at')->sum('approved_slots');
            $occupants = DB::table('employee_assignments')->where('position_id', $establishment->position_id)
                ->where('is_current', true)->where('assignment_status', 'active')->count();
            if ($occupants >= max($slots, 1)) {
                continue;
            }
            DB::table('positions')->where('id', $establishment->position_id)->whereNull('locked_at')->whereNull('unlocked_at')->update([
                'locked_at' => $establishment->approved_at ?? now(),
                'locked_by' => $establishment->approved_by,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table): void {
            foreach (['locked_at', 'locked_by', 'unlocked_at', 'unlocked_by', 'unlock_reason'] as $column) {
                if (Schema::hasColumn('positions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
