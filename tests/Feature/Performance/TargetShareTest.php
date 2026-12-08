<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserOrganizationScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Application\Services\PerformanceAggregationService;
use Modules\Performance\Application\Services\PlanCascadeService;
use Modules\Performance\Domain\Enums\CascadeMode;
use Modules\Performance\Domain\Models\Kpi;
use Modules\Performance\Domain\Models\KpiActual;
use Modules\Performance\Domain\Models\KpiTarget;
use Modules\Performance\Domain\Models\PerformanceCascade;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformancePlan;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * A team of three positions with the same title and a team target of 30
 * repairs: each position plan takes its part, not the whole 30 (ADR 0065).
 */

beforeEach(function (): void {
    $type = OrganizationType::query()->create(['code' => 'TS-T', 'name_en' => 'Bureau']);
    $this->org = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'TS-ORG', 'name_en' => 'Bureau', 'status' => 'active']);
    $this->unit = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'TS-U', 'name_en' => 'ICT team', 'unit_type' => 'team', 'status' => 'active']);
    $this->cycle = PerformanceCycle::query()->create(['code' => 'TS-FY', 'name_en' => 'FY', 'organization_id' => $this->org->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);

    $role = Role::findOrCreate('Target Share Planner', 'web');
    foreach (array_column(require database_path('seeders/data/performance-permissions.php'), 'name') as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->planner = User::factory()->create(['status' => 'active'])->assignRole($role);
    UserOrganizationScope::query()->create(['user_id' => $this->planner->id, 'organization_id' => $this->org->id, 'scope_type' => 'self', 'is_active' => true]);

    $this->teamPlan = sharePlan($this, 'UNIT', null, null, 'PUBLISHED');
    $this->objective = $this->teamPlan->objectives()->create(['code' => 'TS-O', 'title_en' => 'Keep computers working', 'objective_type' => 'LOCAL', 'weight' => 100, 'status' => 'ACTIVE']);

    $repairs = Kpi::query()->create(['code' => 'TS-REPAIR', 'name_en' => 'Computers repaired', 'measurement_type' => 'COUNT', 'direction' => 'HIGHER_IS_BETTER', 'aggregation_method' => 'SUM', 'data_source_type' => 'MANUAL', 'frequency' => 'ANNUAL']);
    $quality = Kpi::query()->create(['code' => 'TS-QUALITY', 'name_en' => 'Repairs that last', 'measurement_type' => 'PERCENTAGE', 'direction' => 'HIGHER_IS_BETTER', 'aggregation_method' => 'AVERAGE', 'data_source_type' => 'MANUAL', 'frequency' => 'ANNUAL']);
    $this->repairs = $this->objective->targets()->create(['performance_plan_id' => $this->teamPlan->id, 'kpi_id' => $repairs->id, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'target_value' => 30, 'baseline_value' => 24, 'weight' => 60]);
    $this->repairs->periodTargets()->create(['period_type' => 'QUARTERLY', 'period_number' => 1, 'target_value' => 9]);
    $this->quality = $this->objective->targets()->create(['performance_plan_id' => $this->teamPlan->id, 'kpi_id' => $quality->id, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'target_value' => 90, 'weight' => 40]);

    $this->positionPlans = collect(range(1, 3))->map(function (int $n): PerformancePlan {
        $position = Position::query()->create(['organization_id' => $this->org->id, 'organization_unit_id' => $this->unit->id, 'job_position_code' => 'TS-P'.$n, 'title_en' => 'ICT technician', 'is_active' => true]);

        return sharePlan($this, 'POSITION', $this->teamPlan, $position);
    });
    $this->cascades = app(PlanCascadeService::class);
});

function sharePlan($test, string $type, ?PerformancePlan $parent, ?Position $position, string $status = 'DRAFT'): PerformancePlan
{
    $plan = new PerformancePlan(['cycle_id' => $test->cycle->id, 'organization_id' => $test->org->id, 'plan_type' => $type, 'organization_unit_id' => $test->unit->id, 'position_id' => $position?->id, 'title' => $type.' plan '.($position?->job_position_code ?? '')]);
    $plan->forceFill(['parent_plan_id' => $parent?->id, 'lineage_key' => (string) Str::uuid(), 'version_no' => 1, 'status' => $status])->save();

    return $plan;
}

function shareOf(PerformancePlan $plan, KpiTarget $parent): KpiTarget
{
    return KpiTarget::query()->where('performance_plan_id', $plan->id)->where('parent_target_id', $parent->id)->firstOrFail();
}

it('gives each of three position plans an equal part when no share is written', function (): void {
    foreach ($this->positionPlans as $plan) {
        $this->cascades->cascade($this->objective->fresh(), $plan, CascadeMode::Accept, [], $this->planner);
    }

    // 33.33 + 33.33 + what is left (33.34) = 100.
    expect(PerformanceCascade::query()->where('parent_objective_id', $this->objective->id)->pluck('contribution_weight')->map(fn ($v) => (float) $v)->all())
        ->toBe([33.33, 33.33, 33.34])
        ->and($this->cascades->shareNotes($this->teamPlan))->toBe([]);
    // A count is handed down in whole numbers that add up to the 30: 10, 10 and 10.
    foreach ($this->positionPlans as $plan) {
        $repairs = shareOf($plan, $this->repairs);
        expect((float) $repairs->target_value)->toBe(10.0)
            ->and((float) $repairs->baseline_value)->toBe(8.0)
            ->and((float) $repairs->periodTargets()->firstOrFail()->target_value)->toBe(3.0);
    }
});

it('shares a team objective 30, 30 and 40 among three positions: a count is divided, a rate is taken whole', function (): void {
    foreach ([30, 30, 40] as $index => $share) {
        $this->cascades->cascade($this->objective->fresh(), $this->positionPlans[$index], CascadeMode::Accept, ['share_percent' => $share], $this->planner);
    }

    foreach ([[9.0, 7.2, 2.7], [9.0, 7.2, 2.7], [12.0, 9.6, 3.6]] as $index => [$target, $baseline, $quarter]) {
        $plan = $this->positionPlans[$index];
        $repairs = shareOf($plan, $this->repairs);
        expect((float) $repairs->target_value)->toBe($target)
            // What goes with the target is divided in the same proportion.
            ->and((float) $repairs->baseline_value)->toBe($baseline)
            ->and((float) $repairs->periodTargets()->firstOrFail()->target_value)->toBe($quarter)
            // 90% is not divided: every position is held to 90%.
            ->and((float) shareOf($plan, $this->quality)->target_value)->toBe(90.0)
            // Inside its own plan the position weighs the objective out of 100, not out of its share.
            ->and((float) $plan->objectives()->firstOrFail()->weight)->toBe(100.0);
    }
    expect($this->cascades->shareNotes($this->teamPlan))->toBe([]);
});

it('offers what is left and says when the shares do not add up to 100', function (): void {
    [$first, $second, $third] = $this->positionPlans->all();

    $this->cascades->cascade($this->objective->fresh(), $first, CascadeMode::Accept, ['share_percent' => 40], $this->planner);
    $this->cascades->cascade($this->objective->fresh(), $second, CascadeMode::Accept, ['share_percent' => 35], $this->planner);

    expect($this->cascades->shareNotes($this->teamPlan))->toHaveCount(1)
        ->and($this->cascades->shareNotes($this->teamPlan)[0])->toContain('TS-O')->toContain('75');

    // 40 and 35 are taken: the third is offered the 25 that is left, not an equal 33.33.
    $offer = $this->cascades->share($this->objective->fresh(), $third);
    expect($offer['given'])->toBe(75.0)->and($offer['suggested'])->toBe(25.0)
        ->and(array_column($offer['targets'], 'kpi_code'))->toBe(['TS-REPAIR']);

    $this->cascades->cascade($this->objective->fresh(), $third, CascadeMode::Accept, [], $this->planner);

    // 12 and 11 (10.5 rounded to a whole computer) are taken: the third takes the 7 that are left.
    expect((float) shareOf($first, $this->repairs)->target_value)->toBe(12.0)
        ->and((float) shareOf($second, $this->repairs)->target_value)->toBe(11.0)
        ->and((float) shareOf($third, $this->repairs)->target_value)->toBe(7.0)
        ->and($this->cascades->shareNotes($this->teamPlan))->toBe([]);
});

it('weighs the team result of a rate by the shares, and adds a count up as it is', function (): void {
    foreach ([30, 30, 40] as $index => $share) {
        $this->cascades->cascade($this->objective->fresh(), $this->positionPlans[$index], CascadeMode::Accept, ['share_percent' => $share], $this->planner);
    }
    foreach ([[80, 8], [90, 9], [100, 12]] as $index => [$quality, $repaired]) {
        $plan = $this->positionPlans[$index];
        foreach ([[$this->quality, $quality], [$this->repairs, $repaired]] as [$parent, $value]) {
            $target = shareOf($plan, $parent);
            (new KpiActual)->forceFill([
                'kpi_id' => $target->kpi_id, 'target_id' => $target->id, 'performance_plan_id' => $plan->id, 'organization_id' => $this->org->id, 'organization_unit_id' => $this->unit->id,
                'subject_key' => 'target:'.$target->id, 'source_key' => 'manual', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
                'actual_value' => $value, 'source_type' => 'MANUAL', 'verified' => true,
            ])->save();
        }
    }

    $trace = app(PerformanceAggregationService::class)->planScore($this->teamPlan->fresh(), Carbon::parse('2026-12-31'), persist: false);
    $actuals = collect($trace['objectives'][0]['targets'])->mapWithKeys(fn (array $t): array => [$t['kpi_code'] => (float) $t['actual']]);

    // (80 × 30 + 90 × 30 + 100 × 40) ÷ 100 = 91, not the plain average of 90.
    expect($actuals['TS-QUALITY'])->toBe(91.0)
        // 8 + 9 + 12 = 29 of the 30.
        ->and($actuals['TS-REPAIR'])->toBe(29.0);
});

it('weighs a rate that records its volume by the people actually served, not by the planned shares', function (): void {
    $satisfaction = Kpi::query()->create(['code' => 'TS-SATISFIED', 'name_en' => 'Satisfied service users', 'measurement_type' => 'PERCENTAGE', 'direction' => 'HIGHER_IS_BETTER', 'aggregation_method' => 'RATIO_FROM_TOTALS', 'data_source_type' => 'MANUAL', 'frequency' => 'ANNUAL']);
    $parent = $this->objective->targets()->create(['performance_plan_id' => $this->teamPlan->id, 'kpi_id' => $satisfaction->id, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'target_value' => 90, 'weight' => 0]);

    foreach ($this->positionPlans as $plan) {
        $this->cascades->cascade($this->objective->fresh(), $plan, CascadeMode::Accept, [], $this->planner);
    }
    // Served 100, 60 and 40 people; 95, 54 and 32 of them were satisfied (95%, 90%, 80%).
    foreach ([[95, 100], [54, 60], [32, 40]] as $index => [$satisfied, $served]) {
        $plan = $this->positionPlans[$index];
        $target = shareOf($plan, $parent);
        expect((float) $target->target_value)->toBe(90.0);
        (new KpiActual)->forceFill([
            'kpi_id' => $target->kpi_id, 'target_id' => $target->id, 'performance_plan_id' => $plan->id, 'organization_id' => $this->org->id, 'organization_unit_id' => $this->unit->id,
            'subject_key' => 'target:'.$target->id, 'source_key' => 'manual', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
            'actual_numerator' => $satisfied, 'actual_denominator' => $served, 'source_type' => 'MANUAL', 'verified' => true,
        ])->save();
    }

    $trace = app(PerformanceAggregationService::class)->planScore($this->teamPlan->fresh(), Carbon::parse('2026-12-31'), persist: false);
    $actuals = collect($trace['objectives'][0]['targets'])->mapWithKeys(fn (array $t): array => [$t['kpi_code'] => (float) $t['actual']]);

    // 181 satisfied of 200 served: the team reaches its 90% although one position had 80%.
    expect($actuals['TS-SATISFIED'])->toBe(90.5);
});

it('offers a position its equal part while the other position plans are not written yet, and never refuses a plan for lack of a share', function (): void {
    PerformancePlan::query()->whereKey($this->positionPlans->slice(1)->pluck('id'))->delete();

    // Three positions in the team, one plan so far: a third, not the whole.
    expect($this->cascades->share($this->objective->fresh(), $this->positionPlans[0])['suggested'])->toBe(33.33);

    // Everything is given away already: the next plan is still accepted, and the team plan says so.
    $late = sharePlan($this, 'POSITION', $this->teamPlan, Position::query()->where('job_position_code', 'TS-P2')->firstOrFail());
    $this->cascades->cascade($this->objective->fresh(), $this->positionPlans[0], CascadeMode::Accept, ['share_percent' => 100], $this->planner);
    $this->cascades->cascade($this->objective->fresh(), $late, CascadeMode::Accept, [], $this->planner);

    expect((float) PerformanceCascade::query()->where('child_plan_id', $late->id)->value('contribution_weight'))->toBe(33.33)
        ->and($this->cascades->shareNotes($this->teamPlan))->toHaveCount(1);
});

it('refuses a share of zero or above 100 and leaves nothing behind', function (): void {
    $plan = $this->positionPlans->first();

    foreach ([0, 101] as $share) {
        expect(fn () => $this->cascades->cascade($this->objective->fresh(), $plan, CascadeMode::Accept, ['share_percent' => $share], $this->planner))
            ->toThrow(ValidationException::class);
    }
    expect($plan->objectives()->count())->toBe(0);
});

it('records the share but copies no target when the planner chooses not to take the targets', function (): void {
    $plan = $this->positionPlans->first();

    $this->cascades->cascade($this->objective->fresh(), $plan, CascadeMode::Accept, ['copy_targets' => false, 'share_percent' => 40], $this->planner);

    expect(KpiTarget::query()->where('performance_plan_id', $plan->id)->count())->toBe(0)
        ->and((float) PerformanceCascade::query()->where('child_plan_id', $plan->id)->value('contribution_weight'))->toBe(40.0);
});
