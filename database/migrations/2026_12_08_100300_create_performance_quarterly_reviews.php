<?php

declare(strict_types=1);

use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/*
 * The record of the review an institution holds each quarter with its
 * management and all staff (ADR 0064, third part).
 *
 * Also registers the permission on installed systems. Additive only:
 * nothing is removed from any role.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_quarterly_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cycle_id')->constrained('performance_cycles')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            // Quarter of the budget year, 1..4 (the first one starts in Hamle).
            $table->unsignedTinyInteger('quarter_no');
            $table->date('held_on');
            $table->unsignedSmallInteger('management_count')->nullable();
            $table->unsignedInteger('staff_count')->nullable();
            $table->text('strengths');
            $table->text('gaps')->nullable();
            $table->text('decisions')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cycle_id', 'organization_id', 'quarter_no'], 'perf_qreview_quarter_unique');
            $table->index('organization_id', 'perf_qreview_org_idx');
            $table->index('recorded_by', 'perf_qreview_recorded_by_idx');
        });

        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permission is kept: removing it would silently strip access people were given.
        Schema::dropIfExists('performance_quarterly_reviews');
    }
};
