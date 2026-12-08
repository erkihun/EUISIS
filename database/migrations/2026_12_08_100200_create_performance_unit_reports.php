<?php

declare(strict_types=1);

use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/*
 * Work unit monthly reports inside an institution, and the monthly review of
 * them by the head of the institution (ADR 0064, second part).
 *
 * Also registers the two permissions on installed systems. Additive only:
 * nothing is removed from any role.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_unit_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cycle_id')->constrained('performance_cycles')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('organization_unit_id')->constrained('organization_units')->restrictOnDelete();
            // Ethiopian month 1..12.
            $table->unsignedTinyInteger('period_no');
            $table->date('window_start');
            $table->date('due_date');
            // SUBMITTED | ACCEPTED | RETURNED
            $table->string('status', 16);
            $table->text('achievements');
            $table->text('problems')->nullable();
            $table->text('solutions')->nullable();
            $table->dateTime('submitted_at');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('days_late')->default(0);
            $table->text('review_note')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cycle_id', 'organization_unit_id', 'period_no'], 'pur_period_unique');
            $table->index(['organization_id', 'cycle_id', 'period_no'], 'pur_org_month_idx');
            $table->index('organization_unit_id', 'pur_unit_idx');
            $table->index('submitted_by', 'pur_submitted_by_idx');
            $table->index('reviewed_by', 'pur_reviewed_by_idx');
        });

        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permissions are kept: removing them would silently strip access people were given.
        Schema::dropIfExists('performance_unit_reports');
    }
};
