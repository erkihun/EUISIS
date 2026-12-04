<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pay and benefits (ADR 0054). Every table belongs to Modules/Pay.
 *
 * Ids of employees, organizations, assignments and users are references to
 * the Core's tables, held without foreign keys, as the other modules do.
 * Figures are money in ETB with two decimals; percentages carry two decimals.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pay_scales')) {
            Schema::create('pay_scales', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('name', 200);
                $table->string('legal_reference', 500)->nullable();
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                // draft: being prepared; active: in force from effective_from; retired: kept for the lines that used it.
                $table->string('status', 20)->default('draft');
                // Whether the figures were checked against the official scale by the institution.
                $table->boolean('is_confirmed')->default(false);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->index(['status', 'effective_from'], 'pay_scales_status_from_ix');
            });
        }

        if (! Schema::hasTable('pay_scale_steps')) {
            Schema::create('pay_scale_steps', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('pay_scale_id');
                // The grade name as it is written on positions (positions.grade_level).
                $table->string('grade', 60);
                $table->unsignedSmallInteger('step_no');
                $table->decimal('basic_salary', 12, 2);
                $table->timestamps();
                $table->unique(['pay_scale_id', 'grade', 'step_no'], 'pay_scale_steps_scale_grade_step_uq');
                $table->foreign('pay_scale_id', 'pay_scale_steps_scale_fk')->references('id')->on('pay_scales')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('pay_allowance_types')) {
            Schema::create('pay_allowance_types', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                // Stable code an exporter can rely on (ADR 0054, decision 2).
                $table->string('code', 40)->unique('pay_allowance_types_code_uq');
                $table->string('name_en', 150);
                $table->string('name_am', 150);
                // fixed: a monthly amount; percent: a share of the basic salary.
                $table->string('calc_method', 20)->default('fixed');
                $table->decimal('default_amount', 12, 2)->nullable();
                $table->decimal('default_percent', 6, 2)->nullable();
                $table->boolean('is_taxable')->default(true);
                $table->boolean('is_pensionable')->default(false);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_system')->default(false);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('employee_pay_records')) {
            Schema::create('employee_pay_records', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('employee_id');
                // The institution that pays this line. Normally the employing institution; the host during a secondment.
                $table->uuid('organization_id');
                $table->uuid('employee_assignment_id')->nullable();
                $table->uuid('pay_scale_id')->nullable();
                $table->uuid('pay_scale_step_id')->nullable();
                $table->string('grade', 60)->nullable();
                $table->unsignedSmallInteger('step_no')->nullable();
                $table->decimal('basic_salary', 12, 2);
                $table->char('currency', 3)->default('ETB');
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                // hire, promotion, step_increment, demotion, scale_change, correction, secondment, other.
                $table->string('reason', 30);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->timestamps();
                $table->index(['employee_id', 'effective_from'], 'employee_pay_records_employee_from_ix');
                $table->index(['organization_id', 'effective_from'], 'employee_pay_records_org_from_ix');
                $table->foreign('pay_scale_step_id', 'employee_pay_records_step_fk')->references('id')->on('pay_scale_steps')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('employee_allowances')) {
            Schema::create('employee_allowances', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('employee_id');
                $table->uuid('organization_id');
                $table->uuid('allowance_type_id');
                $table->decimal('amount', 12, 2)->nullable();
                $table->decimal('percent', 6, 2)->nullable();
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->timestamps();
                $table->index(['employee_id', 'effective_from'], 'employee_allowances_employee_from_ix');
                $table->foreign('allowance_type_id', 'employee_allowances_type_fk')->references('id')->on('pay_allowance_types')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('pay_settings')) {
            Schema::create('pay_settings', function (Blueprint $table): void {
                $table->string('key', 60)->primary();
                $table->json('value')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_settings');
        Schema::dropIfExists('employee_allowances');
        Schema::dropIfExists('employee_pay_records');
        Schema::dropIfExists('pay_allowance_types');
        Schema::dropIfExists('pay_scale_steps');
        Schema::dropIfExists('pay_scales');
    }
};
