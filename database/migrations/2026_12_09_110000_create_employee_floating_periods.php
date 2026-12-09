<?php

declare(strict_types=1);

use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Floating employees (ADR 0071): one row for each period an employee spends
 * off any position after a structure change. The period points at the
 * position-less assignment that carries the employee meanwhile. The two
 * permissions are registered and granted to the roles of the default matrix
 * that already exist, additively.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_floating_periods')) {
            Schema::create('employee_floating_periods', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('employee_id');
                $table->uuid('organization_id');
                $table->uuid('host_organization_unit_id')->nullable();
                $table->uuid('from_assignment_id')->nullable();
                $table->uuid('from_position_id')->nullable();
                $table->uuid('from_organization_unit_id')->nullable();
                $table->uuid('floating_assignment_id')->nullable();
                $table->string('reason', 40);
                $table->string('decision_reference', 120)->nullable();
                $table->date('decision_date')->nullable();
                $table->date('started_on');
                $table->date('ended_on')->nullable();
                $table->string('end_kind', 20)->nullable();
                $table->uuid('ended_assignment_id')->nullable();
                $table->uuid('to_position_id')->nullable();
                $table->string('pay_outcome', 20)->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->unsignedBigInteger('ended_by')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'ended_on'], 'employee_floating_periods_employee_ix');
                $table->index(['organization_id', 'ended_on'], 'employee_floating_periods_org_ix');
            });
        }

        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        $rbac->ensureRoles(createMissing: false);
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_floating_periods');
    }
};
