<?php

declare(strict_types=1);

use App\Actions\SystemSettings\UpdateSystemSettingsGroupAction;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Application\Services\EmployeeScoreCalculator;
use Modules\Performance\Application\Services\InstitutionAssessmentService;
use Modules\Performance\Application\Services\InstitutionReportService;
use Modules\Performance\Application\Services\StrategyHierarchyService;
use Modules\Performance\Application\Services\TargetAmendmentService;
use Modules\Performance\Contracts\Data\PerformanceRoles;
use Modules\Performance\Domain\Models\AssessmentComplaint;
use Modules\Performance\Domain\Models\EmployeePerformanceAgreement;
use Modules\Performance\Domain\Models\InstitutionAssessment;
use Modules\Performance\Domain\Models\InstitutionReport;
use Modules\Performance\Domain\Models\Kpi;
use Modules\Performance\Domain\Models\KpiActual;
use Modules\Performance\Domain\Models\KpiTarget;
use Modules\Performance\Domain\Models\MainStrategy;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\PerformanceRatingScale;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * ADR 0064: Plan and Development Bureau Directive 177/2017 in the performance module.
 */
beforeEach(function (): void {
    config(['security.mfa_enforce' => false]);
    $type = OrganizationType::query()->create(['code' => 'D177-T', 'name_en' => 'Bureau']);
    $this->org = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'D177-ORG', 'name_en' => 'Bureau', 'name_am' => 'ቢሮ', 'status' => 'active']);

    $all = Role::findOrCreate('D177 Assessor', 'web');
    foreach (array_column(require database_path('seeders/data/performance-permissions.php'), 'name') as $permission) {
        $all->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $own = Role::findOrCreate('D177 Institution', 'web');
    foreach (PerformanceRoles::INSTITUTION_REPORTING_PERMISSIONS as $permission) {
        $own->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = function (Role $role): User {
        $user = User::factory()->create(['status' => 'active', 'must_change_password' => false])->assignRole($role);
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $this->org->id, 'scope_type' => 'self', 'is_active' => true]);

        return $user;
    };
    $this->assessor = $user($all);
    $this->decider = $user($all);
    $this->institution = $user($own);

    // The budget year 2019 in the Ethiopian calendar: Hamle 1, 2018 to Sene 30, 2019.
    $this->cycle = PerformanceCycle::query()->create(['code' => 'D177-FY', 'name_en' => 'FY 2019', 'organization_id' => $this->org->id, 'start_date' => '2026-07-08', 'end_date' => '2027-07-07']);
    $this->cycle->forceFill(['status' => 'ACTIVE'])->save();
});

function d177Setting(array $values, User $actor): void
{
    $fields = collect(app(SystemSettingsService::class)->getGroupForAdmin(SystemSettingsRegistry::GROUP_PERFORMANCE))->mapWithKeys(fn ($f) => [$f['key'] => $f['value']])->all();
    app(UpdateSystemSettingsGroupAction::class)->execute(SystemSettingsRegistry::GROUP_PERFORMANCE, [...$fields, ...$values], $actor);
}

/** A published plan with one objective, one target of 100 and an actual of 80, so the plan scores 80. */
function d177Plan($test, string $type = 'ORGANIZATION', ?OrganizationUnit $unit = null): KpiTarget
{
    $plan = new PerformancePlan(['cycle_id' => $test->cycle->id, 'organization_id' => $test->org->id, 'organization_unit_id' => $unit?->id, 'plan_type' => $type, 'title' => 'Plan '.$type]);
    $plan->forceFill(['status' => 'PUBLISHED', 'lineage_key' => (string) Str::uuid()])->save();
    $objective = $plan->objectives()->create(['code' => 'D177-O-'.$type, 'title_en' => 'Serve the public', 'objective_type' => 'LOCAL', 'weight' => 100]);
    $kpi = Kpi::query()->create(['code' => 'D177-K-'.$type, 'name_en' => 'Requests', 'measurement_type' => 'COUNT', 'direction' => 'HIGHER_IS_BETTER', 'aggregation_method' => 'SUM', 'data_source_type' => 'MANUAL', 'frequency' => 'ANNUAL']);
    $target = $objective->targets()->create(['performance_plan_id' => $plan->id, 'kpi_id' => $kpi->id, 'period_start' => '2026-07-08', 'period_end' => '2027-07-07', 'target_value' => 100, 'weight' => 100]);
    KpiActual::query()->create(['kpi_id' => $kpi->id, 'target_id' => $target->id, 'subject_key' => 'target:'.$target->id, 'performance_plan_id' => $plan->id, 'organization_id' => $test->org->id, 'period_start' => '2026-07-08', 'period_end' => '2026-09-30', 'actual_value' => 80, 'source_type' => 'MANUAL', 'source_key' => 'manual']);

    return $target;
}

it('keeps institutional work and sector work inside the shares the directive gives them', function (): void {
    $service = app(StrategyHierarchyService::class);
    $main = fn (string $category, string $weight) => $service->saveMainStrategy(null, [
        'cycle_id' => $this->cycle->id, 'organization_id' => $this->org->id, 'category' => $category,
        'title' => $category.' '.$weight, 'weight_percent' => $weight, 'strategies' => [['title' => 'Only strategy', 'weight_percent' => $weight]],
    ], $this->assessor);

    expect(fn () => $main(MainStrategy::INSTITUTIONAL, '15.01'))->toThrow(ValidationException::class);
    expect($main(MainStrategy::INSTITUTIONAL, '15')->category)->toBe(MainStrategy::INSTITUTIONAL);
    expect(fn () => $main(MainStrategy::SECTOR, '85.01'))->toThrow(ValidationException::class);
    $main(MainStrategy::SECTOR, '85');

    // The shares are settings: another split is accepted once it is set.
    d177Setting(['institutional_goal_weight' => 20], $this->assessor);
    expect(fn () => $main(MainStrategy::SECTOR, '1'))->toThrow(ValidationException::class);
});

it('expects twelve monthly, three quarterly and one annual report on the days set', function (): void {
    $schedule = collect(app(InstitutionReportService::class)->schedule($this->cycle));

    expect($schedule->where('report_type', InstitutionReport::MONTHLY)->count())->toBe(12)
        ->and($schedule->where('report_type', InstitutionReport::QUARTERLY)->pluck('period_no')->sort()->values()->all())->toBe([1, 2, 3])
        ->and($schedule->where('report_type', InstitutionReport::ANNUAL)->count())->toBe(1);

    // Meskerem 1, 2019 is 11 September 2026, so Meskerem 25 to 28 is 5 to 8 October.
    $meskerem = $schedule->first(fn (array $row) => $row['report_type'] === InstitutionReport::MONTHLY && $row['period_no'] === 1);
    expect($meskerem['window_start']->toDateString())->toBe('2026-10-05')
        ->and($meskerem['due_date']->toDateString())->toBe('2026-10-08');
});

it('takes a point for each day a report is late and refuses it after the accepted days', function (): void {
    $reports = app(InstitutionReportService::class);
    $data = ['achievements' => 'Done', 'approved_by_name' => 'Head'];

    $this->travelTo(Carbon::parse('2026-10-04 10:00'));
    expect(fn () => $reports->submit($this->cycle, $this->org->id, InstitutionReport::MONTHLY, 1, $data, null, $this->institution))->toThrow(ValidationException::class);

    // Hamle and Nehase were never handed in; Meskerem comes one day late.
    $this->travelTo(Carbon::parse('2026-10-09 10:00'));
    $report = $reports->submit($this->cycle, $this->org->id, InstitutionReport::MONTHLY, 1, $data, null, $this->institution);
    expect($report->days_late)->toBe(1)->and((string) $report->deduction_points)->toBe('1.00');
    expect(fn () => $reports->submit($this->cycle, $this->org->id, InstitutionReport::MONTHLY, 1, $data, null, $this->institution))->toThrow(ValidationException::class);
    expect(fn () => $reports->submit($this->cycle, $this->org->id, InstitutionReport::MONTHLY, 12, $data, null, $this->institution))->toThrow(ValidationException::class);

    $lost = $reports->deductions($this->cycle, $this->org->id, Carbon::parse('2026-10-09'));
    expect($lost['late'])->toHaveCount(1)->and($lost['missing'])->toHaveCount(2)->and($lost['total'])->toBe('7.00');

    $this->actingAs($this->institution)->get(route('performance.institution-reports.index', ['cycle_id' => $this->cycle->id, 'organization_id' => $this->org->id]))
        ->assertOk()->assertInertia(fn ($page) => $page->component('Performance/InstitutionReports/Index')->has('rows', 16)->where('can.submit', true));
});

it('assesses an institution with the formula, keeps the result confidential until release and reopens it on an upheld complaint', function (): void {
    d177Plan($this);
    $service = app(InstitutionAssessmentService::class);
    $this->travelTo(Carbon::parse('2026-10-09 10:00'));

    $assessment = $service->calculate($this->cycle, $this->org->id, InstitutionAssessment::ANNUAL, $this->assessor);
    expect($assessment->final_score)->toBeNull()->and((string) $assessment->sector_score)->toBe('80.0000');
    expect(fn () => $service->finalize($assessment, $this->assessor))->toThrow(ValidationException::class);

    // 80 × 60% + 60 × 40% = 72; no institutional work, so sector carries 100%; the two monthly reports already refused cost 6 (the third is one day late and still open).
    $assessment = $service->recordField($assessment, '60', 'Visited', $this->assessor);
    expect((string) $assessment->final_score)->toBe('66.0000')
        ->and((string) $assessment->late_deduction)->toBe('6.00')
        ->and($assessment->trace_json['sector_result'])->toBe('72.00')
        ->and($assessment->level_en)->toBe(PerformanceRatingScale::query()->where('scale_type', 'INSTITUTION')->firstOrFail()->bands()->where('min_score', '<=', 66)->where('max_score', '>=', 66)->value('label_en'));

    $show = route('performance.institution-assessments.show', $assessment->id);
    $this->actingAs($this->institution)->get($show)->assertNotFound();
    $service->finalize($assessment, $this->assessor);
    $this->actingAs($this->institution)->get($show)->assertNotFound();
    expect(fn () => $service->complain($assessment->fresh(), 'Too low', $this->institution))->toThrow(ValidationException::class);
    $service->release($assessment->fresh(), $this->assessor);
    $this->actingAs($this->institution)->get($show)->assertOk()->assertInertia(fn ($page) => $page->where('assessment.rank', 1)->where('can.complain', true)->where('can.edit', false));

    $complaint = $service->complain($assessment->fresh(), 'The visit missed two offices', $this->institution);
    expect($complaint->decision_due_on->toDateString())->toBe('2026-10-12');
    expect(fn () => $service->decideComplaint($complaint, true, 'Agreed', $this->assessor))->toThrow(ValidationException::class);
    $service->decideComplaint($complaint, true, 'Agreed', $this->decider);

    expect($complaint->fresh()->status)->toBe(AssessmentComplaint::UPHELD)
        ->and($assessment->fresh()->status)->toBe(InstitutionAssessment::DRAFT);
});

it('does not let a revised plan lower the target of the year', function (): void {
    $target = d177Plan($this);
    $service = app(TargetAmendmentService::class);

    expect(fn () => $service->request($target, ['target_value' => 90], 'Less budget', '2026-12-01', $this->assessor))->toThrow(ValidationException::class);
    expect($service->request($target, ['target_value' => 110], 'More demand', '2026-12-01', $this->assessor))->not->toBeNull();

    d177Setting(['forbid_target_reduction' => false], $this->assessor);
    expect($service->request($target, ['target_value' => 90], 'Less budget', '2026-12-01', $this->assessor))->not->toBeNull();
});

it('scores the head of a unit on the result of the unit', function (): void {
    $unit = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'D177-U', 'name_en' => 'Unit', 'unit_type' => 'directorate', 'status' => 'active']);
    $target = d177Plan($this, 'UNIT', $unit);
    $position = Position::query()->create(['organization_id' => $this->org->id, 'organization_unit_id' => $unit->id, 'job_position_code' => 'D177-P', 'title_en' => 'Director', 'is_active' => true, 'is_unit_head' => true]);
    $employee = Employee::query()->create(['employee_number' => 'D177-E', 'first_name' => 'Unit', 'last_name' => 'Head', 'full_name' => 'Unit Head', 'status' => 'active']);
    $assignment = EmployeeAssignment::query()->create(['employee_id' => $employee->id, 'organization_id' => $this->org->id, 'organization_unit_id' => $unit->id, 'position_id' => $position->id, 'assignment_status' => 'active', 'effective_from' => '2026-07-08', 'is_current' => true]);
    $agreement = EmployeePerformanceAgreement::query()->create(['cycle_id' => $this->cycle->id, 'employee_id' => $employee->id, 'employee_assignment_id' => $assignment->id, 'performance_plan_id' => $target->performance_plan_id, 'organization_id' => $this->org->id, 'organization_unit_id' => $unit->id, 'position_id' => $position->id, 'effective_from' => '2026-07-08', 'effective_to' => '2027-07-07']);
    $this->travelTo(Carbon::parse('2026-10-09 10:00'));

    $trace = app(EmployeeScoreCalculator::class)->trace($agreement);
    expect($trace['results_source'])->toBe('UNIT_PLAN')
        ->and($trace['results_score'])->toBe('80.0000')
        ->and($trace['results_weight'])->toBe('80')
        ->and($trace['competency_weight'])->toBe('20');

    d177Setting(['leader_score_from_unit' => false], $this->assessor);
    expect(app(EmployeeScoreCalculator::class)->trace($agreement)['results_source'])->toBe('OWN_ITEMS');
});

it('scores the head of the institution on the plan of the institution', function (): void {
    $top = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'D177-TOP', 'name_en' => 'Office of the Head', 'unit_type' => 'directorate', 'status' => 'active']);
    $target = d177Plan($this);
    $position = Position::query()->create(['organization_id' => $this->org->id, 'organization_unit_id' => $top->id, 'job_position_code' => 'D177-HP', 'title_en' => 'Bureau Head', 'is_active' => true, 'is_unit_head' => true]);
    $employee = Employee::query()->create(['employee_number' => 'D177-H', 'first_name' => 'Bureau', 'last_name' => 'Head', 'full_name' => 'Bureau Head', 'status' => 'active']);
    $assignment = EmployeeAssignment::query()->create(['employee_id' => $employee->id, 'organization_id' => $this->org->id, 'organization_unit_id' => $top->id, 'position_id' => $position->id, 'assignment_status' => 'active', 'effective_from' => '2026-07-08', 'is_current' => true]);
    $agreement = EmployeePerformanceAgreement::query()->create(['cycle_id' => $this->cycle->id, 'employee_id' => $employee->id, 'employee_assignment_id' => $assignment->id, 'performance_plan_id' => $target->performance_plan_id, 'organization_id' => $this->org->id, 'organization_unit_id' => $top->id, 'position_id' => $position->id, 'effective_from' => '2026-07-08', 'effective_to' => '2027-07-07']);
    $this->travelTo(Carbon::parse('2026-10-09 10:00'));

    $trace = app(EmployeeScoreCalculator::class)->trace($agreement);
    expect($trace['results_source'])->toBe('INSTITUTION_PLAN')
        ->and($trace['results_score'])->toBe('80.0000')
        ->and($trace['results_weight'])->toBe('80')
        ->and($trace['unit_plan']['plan_id'])->toBe((string) $target->performance_plan_id);

    // The rule can be switched off; the unit has no plan of its own, so the head falls back to their own items.
    d177Setting(['head_score_from_institution' => false], $this->assessor);
    expect(app(EmployeeScoreCalculator::class)->trace($agreement)['results_source'])->toBe('OWN_ITEMS');
    d177Setting(['head_score_from_institution' => true], $this->assessor);

    // With a second unit at the top of the structure, neither head leads the whole institution.
    OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'D177-TOP2', 'name_en' => 'Second Sector', 'unit_type' => 'directorate', 'status' => 'active']);
    expect(app(EmployeeScoreCalculator::class)->trace($agreement)['results_source'])->toBe('OWN_ITEMS');
});
