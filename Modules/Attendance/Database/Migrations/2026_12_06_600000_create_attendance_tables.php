<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Employee attendance (ADR 0062, Modules/Attendance/README.md).
 *
 *   attendance_settings     per institution: switched on, from which day, tolerance, correction window
 *   attendance_devices      registered fingerprint, face and card readers, each with its own credential
 *   attendance_corrections  an asked-for or recorded correction of one day, and its decision
 *   attendance_punches      every check-in as it arrived; append-only, never changed or removed
 *   attendance_days         the calculated day of each tracked employee (derived, recalculable)
 *
 * No biometric template or image is stored anywhere: the devices keep them.
 * Instants are UTC wall time in dateTime columns: a second non-null MySQL
 * timestamp in one table gets an invalid zero default under strict mode.
 * Each table is created only if missing: MySQL DDL is not transactional, so a
 * run that failed halfway resumes instead of failing on the first table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_settings')) {
            Schema::create('attendance_settings', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                // "city" for the one city-wide setting, else the institution's id: one row per scope.
                $table->string('scope_key', 36)->unique();
                // Null on the city-wide row; set on an institution's own settings (its work practice differs).
                $table->foreignUuid('organization_id')->nullable()->unique()->constrained('organizations')->cascadeOnDelete();
                $table->boolean('enabled')->default(false);
                // No day before this one is calculated, and nobody is absent before it.
                $table->date('starts_on')->nullable();
                // in_only (arrival only), in_out (arrival and departure), four (with the lunch break).
                $table->string('check_in_pattern', 16)->default('in_out');
                $table->unsignedSmallInteger('late_grace_minutes')->default(0);
                $table->unsignedSmallInteger('early_grace_minutes')->default(0);
                $table->unsignedSmallInteger('duplicate_window_minutes')->default(1);
                $table->unsignedSmallInteger('correction_window_days')->default(7);
                // supervisor (the direct manager, HR when none) or hr (always HR).
                $table->string('correction_route', 16)->default('supervisor');
                // Why an institution has its own settings.
                $table->string('reason', 500)->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('attendance_devices')) {
            Schema::create('attendance_devices', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->string('device_code', 64)->unique();
                $table->string('name', 160);
                $table->string('location', 255)->nullable();
                // Any of fingerprint, face, card.
                $table->json('methods');
                // active | suspended | revoked
                $table->string('status', 16)->default('active');
                $table->string('credential_hash', 64)->unique();
                $table->string('credential_prefix', 16);
                $table->timestamp('last_seen_at')->nullable();
                $table->string('last_ip', 45)->nullable();
                $table->string('software_version', 64)->nullable();
                $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('revocation_reason', 500)->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'status']);
            });
        }

        if (! Schema::hasTable('attendance_corrections')) {
            Schema::create('attendance_corrections', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
                // Where the employee served on the day, for scope and team coverage.
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->foreignUuid('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
                $table->date('work_date');
                // "HH:MM" in Addis Ababa time; at least one of the two.
                $table->string('check_in', 5)->nullable();
                $table->string('check_out', 5)->nullable();
                $table->string('reason', 1000);
                // pending → approved | rejected, or pending → cancelled
                $table->string('status', 16)->default('pending');
                // supervisor: the direct manager decides; hr: HR decides; hr_entry: HR recorded it.
                $table->string('route', 16);
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('supervisor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->string('decision_note', 1000)->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'work_date']);
                $table->index(['organization_id', 'status']);
                $table->index(['supervisor_user_id', 'status']);
            });
        }

        if (! Schema::hasTable('attendance_punches')) {
            Schema::create('attendance_punches', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->foreignUuid('device_id')->nullable()->constrained('attendance_devices')->nullOnDelete();
                $table->foreignUuid('correction_id')->nullable()->constrained('attendance_corrections')->nullOnDelete();
                // device | correction
                $table->string('source', 16);
                // fingerprint | face | card | manual
                $table->string('method', 16);
                // What the device said (in | out), kept but not trusted; null when it said nothing.
                $table->string('direction', 8)->nullable();
                $table->dateTime('punched_at');
                $table->date('work_date');
                // The device's own id of the event: a batch sent twice is stored once.
                $table->string('device_event_id', 100)->nullable();
                $table->dateTime('received_at');
                $table->timestamps();

                $table->unique(['device_id', 'device_event_id']);
                $table->index(['employee_id', 'work_date']);
                $table->index(['work_date']);
            });
        }

        if (! Schema::hasTable('attendance_days')) {
            Schema::create('attendance_days', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->date('work_date');
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->foreignUuid('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete();
                // present | late | incomplete | absent | on_leave | part_day_leave | day_off | in_progress
                $table->string('status', 16);
                $table->string('scheduled_start', 5)->nullable();
                $table->string('scheduled_end', 5)->nullable();
                $table->unsignedSmallInteger('scheduled_minutes')->nullable();
                $table->dateTime('first_in')->nullable();
                $table->dateTime('last_out')->nullable();
                $table->unsignedSmallInteger('punch_count')->default(0);
                $table->unsignedSmallInteger('worked_minutes')->nullable();
                $table->unsignedSmallInteger('late_minutes')->default(0);
                $table->unsignedSmallInteger('early_leave_minutes')->default(0);
                $table->boolean('corrected')->default(false);
                $table->dateTime('computed_at');
                $table->timestamps();

                $table->unique(['employee_id', 'work_date']);
                $table->index(['organization_id', 'work_date', 'status']);
                $table->index(['organization_unit_id', 'work_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_days');
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_devices');
        Schema::dropIfExists('attendance_settings');
    }
};
