<?php

/**
 * Gives the manual's sample employee a performance agreement in the scratch copy.
 *
 * Run only against the scratch database:
 *   DB_DATABASE=agelgay_manual_scratch CACHE_STORE=array php reports/user-manual/tools/prepare_performance.php
 *
 * Modelled on database/seeders/Demo/DemoPerformanceSeeder.php: one goal, an
 * institution plan, a work unit plan, a position plan and a draft agreement
 * with two items. Every title is made up for the screenshots.
 */

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\PositionService;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Performance\Domain\Models\EmployeePerformanceAgreement;
use Modules\Performance\Domain\Models\EmployeePerformanceItem;
use Modules\Performance\Domain\Models\Kpi;
use Modules\Performance\Domain\Models\KpiTarget;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformanceObjective;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\StrategicGoal;

const SCRATCH = 'agelgay_manual_scratch';
const BUREAU = '01a0429d-5228-700a-ab68-83b818e4b185';
const EMPLOYEE = '01a0d825-95a6-722b-ab6c-05ad8aadb78e';

if (DB::connection()->getDatabaseName() !== SCRATCH) {
    fwrite(STDERR, 'Refusing to run: connected to '.DB::connection()->getDatabaseName()."\n");
    exit(1);
}

$admin = User::query()->where('email', 'manual.admin@example.test')->firstOrFail();
$head = User::query()->where('email', 'manual.head@example.test')->firstOrFail();
$assignment = DB::table('employee_assignments')->where('id', DB::table('employees')->where('id', EMPLOYEE)->value('current_assignment_id'))->first();

function plan(PerformanceCycle $cycle, string $type, string $title, ?string $unit = null, ?string $position = null, ?string $parent = null): PerformancePlan
{
    $plan = new PerformancePlan(['cycle_id' => $cycle->id, 'organization_id' => BUREAU, 'plan_type' => $type, 'title' => $title,
        'organization_unit_id' => $unit, 'position_id' => $position, 'parent_plan_id' => $parent,
        'effective_from' => $cycle->start_date, 'effective_to' => $cycle->end_date]);
    $plan->forceFill(['lineage_key' => (string) Str::uuid(), 'live_key' => null, 'version_no' => 1, 'status' => 'PUBLISHED', 'published_at' => now()])->save();
    $plan->forceFill(['live_key' => $plan->lineage_key])->save();

    return $plan;
}

function target(PerformanceCycle $cycle, PerformancePlan $plan, PerformanceObjective $objective, Kpi $kpi, string $value, ?string $parent = null): KpiTarget
{
    return KpiTarget::query()->create(['performance_plan_id' => $plan->id, 'objective_id' => $objective->id, 'kpi_id' => $kpi->id,
        'parent_target_id' => $parent, 'period_type' => 'ANNUAL', 'period_start' => $cycle->start_date, 'period_end' => $cycle->end_date,
        'weight' => 100, 'target_value' => $value]);
}

DB::transaction(function () use ($admin, $head, $assignment): void {
    $cycle = PerformanceCycle::query()->where('organization_id', BUREAU)->where('code', 'MANUAL-2019')->first();
    if ($cycle === null) {
        $cycle = new PerformanceCycle;
        $cycle->forceFill(['code' => 'MANUAL-2019', 'name_en' => 'Budget year 2019 performance cycle', 'name_am' => 'የ2019 በጀት ዓመት የአፈጻጸም ዑደት',
            'organization_id' => BUREAU, 'start_date' => '2026-07-08', 'end_date' => '2027-07-07', 'status' => 'ACTIVE', 'is_current' => true,
            'created_by' => $admin->id])->save();
    }
    if (EmployeePerformanceAgreement::query()->where('cycle_id', $cycle->id)->where('employee_id', EMPLOYEE)->exists()) {
        echo "agreement exists\n";

        return;
    }

    $goal = new StrategicGoal;
    $goal->forceFill(['cycle_id' => $cycle->id, 'organization_id' => BUREAU, 'code' => 'MANUAL-SG-1', 'name_en' => 'Improve service delivery',
        'name_am' => 'የአገልግሎት አሰጣጥን ማሻሻል', 'weight_percent' => 100, 'is_shared' => false, 'is_active' => true, 'status' => 'PUBLISHED',
        'published_at' => now(), 'sort_order' => 1, 'created_by' => $admin->id])->save();
    $allocation = $goal->allocations()->create(['organization_unit_id' => $assignment->organization_unit_id,
        'organization_contribution_percent' => 100, 'allocation_type' => 'PRIMARY', 'is_lead' => true]);

    $kpi = Kpi::query()->create(['organization_id' => BUREAU, 'code' => 'MANUAL-KPI-1', 'name_en' => 'Completed transport assignments',
        'name_am' => 'የተጠናቀቁ የትራንስፖርት ስምሪቶች', 'measurement_type' => 'COUNT', 'unit_of_measure' => 'ስምሪት', 'direction' => 'HIGHER_IS_BETTER',
        'aggregation_method' => 'SUM', 'data_source_type' => 'MANUAL', 'frequency' => 'ANNUAL', 'is_active' => true]);

    $orgPlan = plan($cycle, 'ORGANIZATION', 'የቢሮው የ2019 በጀት ዓመት ዕቅድ');
    $root = PerformanceObjective::query()->create(['performance_plan_id' => $orgPlan->id, 'strategic_goal_id' => $goal->id, 'code' => 'MANUAL-OBJ-1',
        'title_en' => 'Improve service delivery', 'title_am' => 'የአገልግሎት አሰጣጥን ማሻሻል', 'objective_type' => 'STRATEGIC',
        'weight' => 100, 'absolute_weight_percent' => 100, 'local_weight_percent' => 100]);
    $rootTarget = target($cycle, $orgPlan, $root, $kpi, '2000');

    $unitPlan = plan($cycle, 'UNIT', 'የሥራ ክፍሉ የ2019 በጀት ዓመት ዕቅድ', $assignment->organization_unit_id, null, $orgPlan->id);
    $unitObjective = PerformanceObjective::query()->create(['performance_plan_id' => $unitPlan->id, 'parent_objective_id' => $root->id,
        'strategic_goal_id' => $goal->id, 'strategic_goal_allocation_id' => $allocation->id, 'code' => 'MANUAL-UNIT-1',
        'title_en' => 'Timely transport service', 'title_am' => 'የትራንስፖርት አገልግሎትን በወቅቱ መስጠት', 'objective_type' => 'INHERITED',
        'cascade_mode' => 'CONTRIBUTE', 'weight' => 100, 'local_weight_percent' => 100]);
    $unitTarget = target($cycle, $unitPlan, $unitObjective, $kpi, '1000', $rootTarget->id);

    $service = PositionService::query()->firstOrCreate(['position_id' => $assignment->position_id, 'service_no' => 'MANUAL-DRV-1'], [
        'organization_id' => BUREAU, 'name_en' => 'Staff transport', 'name_am' => 'የሠራተኞች ትራንስፖርት አገልግሎት', 'is_active' => true]);

    $posPlan = plan($cycle, 'POSITION', 'የሹፌር I የሥራ መደብ ዕቅድ', $assignment->organization_unit_id, $assignment->position_id, $unitPlan->id);
    $agreement = EmployeePerformanceAgreement::query()->create(['cycle_id' => $cycle->id, 'employee_id' => EMPLOYEE,
        'employee_assignment_id' => $assignment->id, 'performance_plan_id' => $posPlan->id, 'organization_id' => BUREAU,
        'organization_unit_id' => $assignment->organization_unit_id, 'position_id' => $assignment->position_id,
        'manager_user_id' => $head->id, 'effective_from' => $cycle->start_date, 'effective_to' => $cycle->end_date]);

    $items = [
        1 => ['Complete assigned trips on time', 'የተመደቡ ስምሪቶችን በወቅቱ ማጠናቀቅ', 60, 240],
        2 => ['Keep the vehicle inspected and clean', 'ተሽከርካሪውን በየዕለቱ መፈተሽና በንጽሕና መያዝ', 40, 220],
    ];
    foreach ($items as $number => [$en, $am, $weight, $value]) {
        $objective = PerformanceObjective::query()->create(['performance_plan_id' => $posPlan->id, 'parent_objective_id' => $unitObjective->id,
            'strategic_goal_id' => $goal->id, 'strategic_goal_allocation_id' => $allocation->id, 'position_service_id' => $service->id,
            'code' => 'MANUAL-POS-'.$number, 'title_en' => $en, 'title_am' => $am, 'objective_type' => 'INHERITED',
            'cascade_mode' => 'CONTRIBUTE', 'weight' => $weight, 'local_weight_percent' => $weight]);
        $target = target($cycle, $posPlan, $objective, $kpi, (string) $value, $unitTarget->id);
        EmployeePerformanceItem::query()->create(['agreement_id' => $agreement->id, 'objective_id' => $objective->id, 'kpi_id' => $kpi->id,
            'position_target_id' => $target->id, 'expected_output' => $am, 'weight' => $weight, 'target_value' => $value]);
    }
    echo 'agreement '.$agreement->id.' status '.($agreement->fresh()->status?->value ?? $agreement->fresh()->status)."\n";
});
