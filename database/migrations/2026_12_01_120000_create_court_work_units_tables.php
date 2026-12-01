<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0049: the court is a work unit of its institution. An existing
 * organization unit is chosen as the court's own, and employees placed in it
 * are assigned a court responsibility. Nothing is created in the organization
 * structure; an assignment is ended, never deleted. Guarded so a retry on
 * MySQL can resume.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('court_work_units')) {
            Schema::create('court_work_units', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('organization_id')->constrained('organizations');
                $table->foreignUuid('organization_unit_id')->unique()->constrained('organization_units');
                $table->string('status', 20)->default('active'); // active, inactive
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('court_work_unit_members')) {
            Schema::create('court_work_unit_members', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('work_unit_id')->constrained('court_work_units');
                $table->foreignUuid('employee_id')->constrained('employees');
                $table->string('responsibility', 30); // president, judge, registrar, inspector, administrator
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->string('status', 20)->default('active'); // active, ended
                $table->string('end_reason', 40)->nullable(); // ended_by_court, left_unit, left_service, unit_changed
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->unsignedBigInteger('ended_by')->nullable();
                $table->timestamps();

                $table->index(['work_unit_id', 'status'], 'court_work_unit_members_unit_status_index');
                $table->index(['employee_id', 'status'], 'court_work_unit_members_employee_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('court_work_unit_members');
        Schema::dropIfExists('court_work_units');
    }
};
