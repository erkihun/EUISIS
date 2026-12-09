<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Plan and Development Bureau Directive 177/2017 (ADR 0064):
 *  - a main strategy is either sector work or institutional work (Article 9(6));
 *  - long-term and medium-term plans above the annual plan (Article 11);
 *  - the institution's periodic reports with their due dates (Article 19);
 *  - the institutional assessment, its level and complaints (Articles 35 to 41).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('performance_main_strategies', function (Blueprint $table): void {
            // SECTOR | INSTITUTIONAL
            $table->string('category', 16)->default('SECTOR')->after('organization_id');
        });

        Schema::create('performance_strategic_plans', function (Blueprint $table): void {
            $table->uuid('id');
            // Declared before this table's own foreign keys: PostgreSQL adds a
            // fluent ->primary() after them, and a self-reference then has no key.
            $table->primary('id');
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            // LONG_TERM (ten years) | MEDIUM_TERM (five years)
            $table->string('plan_type', 16);
            $table->foreignUuid('parent_plan_id')->nullable()->constrained('performance_strategic_plans')->restrictOnDelete();
            $table->string('title', 500);
            $table->text('description')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->date('approved_on')->nullable();
            $table->string('approval_reference', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'plan_type'], 'psp_org_type_idx');
            $table->index('parent_plan_id', 'psp_parent_idx');
            $table->index('created_by', 'psp_created_by_idx');
        });

        // The medium-term plan a year's plan is derived from, per organization and cycle.
        Schema::create('performance_annual_plan_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cycle_id')->constrained('performance_cycles')->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('strategic_plan_id')->constrained('performance_strategic_plans')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['cycle_id', 'organization_id'], 'paps_cycle_org_unique');
            $table->index('organization_id', 'paps_org_idx');
            $table->index('strategic_plan_id', 'paps_plan_idx');
        });

        Schema::create('performance_institution_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cycle_id')->constrained('performance_cycles')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            // MONTHLY | QUARTERLY | ANNUAL
            $table->string('report_type', 16);
            // Ethiopian month 1..12 for a monthly report, quarter 1..3 for a periodic one, 1 for the annual.
            $table->unsignedTinyInteger('period_no');
            $table->date('window_start');
            $table->date('due_date');
            // SUBMITTED | REFUSED
            $table->string('status', 16);
            $table->text('achievements');
            $table->text('problems')->nullable();
            $table->text('solutions')->nullable();
            $table->string('approved_by_name', 255);
            $table->string('attachment_path', 500)->nullable();
            $table->string('attachment_name', 255)->nullable();
            $table->dateTime('submitted_at');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('days_late')->default(0);
            $table->decimal('deduction_points', 6, 2)->default(0);
            $table->timestamps();

            $table->unique(['cycle_id', 'organization_id', 'report_type', 'period_no'], 'pir_period_unique');
            $table->index('organization_id', 'pir_org_idx');
            $table->index('submitted_by', 'pir_submitted_by_idx');
        });

        Schema::create('performance_institution_assessments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('cycle_id')->constrained('performance_cycles')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            // MID_YEAR | ANNUAL
            $table->string('period', 16);
            // DRAFT | FINALIZED | RELEASED | CANCELLED
            $table->string('status', 16)->default('DRAFT');
            $table->decimal('sector_score', 10, 4)->nullable();
            $table->decimal('institutional_score', 10, 4)->nullable();
            $table->decimal('field_score', 10, 4)->nullable();
            $table->text('field_note')->nullable();
            $table->decimal('late_deduction', 8, 2)->default(0);
            $table->decimal('final_score', 10, 4)->nullable();
            $table->foreignUuid('rating_band_id')->nullable()->constrained('performance_rating_bands')->nullOnDelete();
            $table->string('level_en', 100)->nullable();
            $table->string('level_am', 100)->nullable();
            $table->json('trace_json')->nullable();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('calculated_at')->nullable();
            $table->dateTime('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('released_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->unique(['cycle_id', 'organization_id', 'period'], 'pia_period_unique');
            $table->index('organization_id', 'pia_org_idx');
            $table->index('rating_band_id', 'pia_band_idx');
            $table->index('assessed_by', 'pia_assessed_by_idx');
            $table->index('finalized_by', 'pia_finalized_by_idx');
        });

        Schema::create('performance_assessment_complaints', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('assessment_id')->constrained('performance_institution_assessments')->cascadeOnDelete();
            $table->text('reason');
            $table->foreignId('filed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('filed_at');
            $table->date('decision_due_on');
            // OPEN | UPHELD | REJECTED
            $table->string('status', 16)->default('OPEN');
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->index('assessment_id', 'pac_assessment_idx');
            $table->index('filed_by', 'pac_filed_by_idx');
            $table->index('decided_by', 'pac_decided_by_idx');
        });

        // The five levels of Article 37, kept as an editable scale like the others.
        if (! DB::table('performance_rating_scales')->where('code', 'INSTITUTION-177')->exists()) {
            $now = now();
            $scale = (string) Str::uuid7();
            DB::table('performance_rating_scales')->insert([
                'id' => $scale, 'code' => 'INSTITUTION-177', 'name_en' => 'Institution levels (Directive 177)', 'name_am' => 'የተቋም ደረጃዎች (መመሪያ 177)',
                'scale_type' => 'INSTITUTION', 'is_default' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $bands = [
                ['95', null, 'Very High (Model)', 'በጣም ከፍተኛ (ሞዴል)'],
                ['85', '94.9999', 'High', 'ከፍተኛ'],
                ['65', '84.9999', 'Medium', 'መካከለኛ'],
                ['50', '64.9999', 'Low', 'ዝቅተኛ'],
                [null, '49.9999', 'Very Low', 'በጣም ዝቅተኛ'],
            ];
            foreach ($bands as $index => [$min, $max, $en, $am]) {
                DB::table('performance_rating_bands')->insert([
                    'id' => (string) Str::uuid7(), 'scale_id' => $scale, 'min_score' => $min, 'max_score' => $max, 'level_value' => null,
                    'label_en' => $en, 'label_am' => $am, 'sort_order' => $index, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_assessment_complaints');
        Schema::dropIfExists('performance_institution_assessments');
        Schema::dropIfExists('performance_institution_reports');
        Schema::dropIfExists('performance_annual_plan_sources');
        Schema::dropIfExists('performance_strategic_plans');
        $scales = DB::table('performance_rating_scales')->where('code', 'INSTITUTION-177')->pluck('id');
        DB::table('performance_rating_bands')->whereIn('scale_id', $scales)->delete();
        DB::table('performance_rating_scales')->whereIn('id', $scales)->delete();
        Schema::table('performance_main_strategies', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
