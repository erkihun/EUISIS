<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\UserOrganizationScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Performance\Application\Services\QuarterlyReviewService;
use Modules\Performance\Application\Services\UnitReportService;
use Modules\Performance\Contracts\Data\PerformanceRoles;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\UnitReport;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * ADR 0064, second part: work units report to their institution every month
 * and the head of the institution reviews them.
 */
beforeEach(function (): void {
    config(['security.mfa_enforce' => false]);
    $type = OrganizationType::query()->create(['code' => 'UR-T', 'name_en' => 'Bureau']);
    $this->org = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'UR-ORG', 'name_en' => 'Bureau', 'name_am' => 'ቢሮ', 'status' => 'active']);
    $this->unitA = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'UR-A', 'name_en' => 'A Directorate', 'unit_type' => 'directorate', 'status' => 'active']);
    $this->unitB = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'UR-B', 'name_en' => 'B Directorate', 'unit_type' => 'directorate', 'status' => 'active']);

    $role = function (string $name, array $permissions): Role {
        $role = Role::findOrCreate($name, 'web');
        foreach ($permissions as $permission) {
            $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $role;
    };
    $user = function (Role $role): User {
        $user = User::factory()->create(['status' => 'active', 'must_change_password' => false])->assignRole($role);
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $this->org->id, 'scope_type' => 'self', 'is_active' => true]);

        return $user;
    };

    // The head of the institution (or its planning officer) and the head of unit A.
    $this->reviewer = $user($role('UR Institution', PerformanceRoles::INSTITUTION_REPORTING_PERMISSIONS));
    $this->head = $user($role('UR Unit Head', ['institution_performance.submit_unit_report']));
    $employee = Employee::query()->create(['employee_number' => 'UR-E', 'first_name' => 'Unit', 'last_name' => 'Head', 'full_name' => 'Unit Head', 'status' => 'active']);
    EmployeeAssignment::query()->create(['employee_id' => $employee->id, 'organization_id' => $this->org->id, 'organization_unit_id' => $this->unitA->id, 'assignment_status' => 'active', 'effective_from' => '2026-07-08', 'is_current' => true]);
    $this->head->forceFill(['employee_id' => $employee->id])->save();

    // The budget year 2019 in the Ethiopian calendar. Meskerem 20 is 2026-09-30 and Meskerem 23 is 2026-10-03.
    $this->cycle = PerformanceCycle::query()->create(['code' => 'UR-FY', 'name_en' => 'FY 2019', 'organization_id' => $this->org->id, 'start_date' => '2026-07-08', 'end_date' => '2027-07-07']);
    $this->cycle->forceFill(['status' => 'ACTIVE'])->save();
    $this->service = app(UnitReportService::class);
    $this->travelTo(Carbon::parse('2026-10-01 10:00'));
});

it('expects a report from each unit every month on the days set, and shows a unit head only their own unit', function (): void {
    $months = $this->service->months($this->cycle);
    $meskerem = collect($months)->firstWhere('period_no', 1);

    expect($months)->toHaveCount(12)
        ->and($meskerem['window_start']->toDateString())->toBe('2026-09-30')
        ->and($meskerem['due_date']->toDateString())->toBe('2026-10-03')
        ->and($this->service->currentMonth($this->cycle))->toBe(1);

    $all = $this->service->rows($this->cycle, $this->org->id, 1, $this->reviewer);
    $own = $this->service->rows($this->cycle, $this->org->id, 1, $this->head);
    expect(array_column($all, 'state'))->toBe(['OPEN', 'OPEN'])
        ->and($own)->toHaveCount(1)
        ->and($own[0]['unit']['id'])->toBe($this->unitA->id)
        ->and($own[0]['can_submit'])->toBeTrue();

    // A cycle still in draft expects nothing.
    $this->cycle->forceFill(['status' => 'DRAFT'])->save();
    expect($this->service->rows($this->cycle->fresh(), $this->org->id, 1, $this->reviewer)[0]['state'])->toBe('NOT_OPEN');
});

it('receives a unit report, lets the head send it back and accept it, and keeps people to their own unit', function (): void {
    $data = ['achievements' => 'Served 400 requests', 'problems' => null, 'solutions' => null];

    expect(fn () => $this->service->submit($this->cycle, $this->org->id, $this->unitB->id, 1, $data, $this->head))->toThrow(AuthorizationException::class);
    $report = $this->service->submit($this->cycle, $this->org->id, $this->unitA->id, 1, $data, $this->head);
    expect($report->status)->toBe(UnitReport::SUBMITTED)->and($report->days_late)->toBe(0);
    expect(fn () => $this->service->submit($this->cycle, $this->org->id, $this->unitA->id, 1, $data, $this->head))->toThrow(ValidationException::class);

    // Only the reviewer decides, and sending back needs the reason.
    expect(fn () => $this->service->review($report, true, null, $this->head))->toThrow(AuthorizationException::class);
    expect(fn () => $this->service->review($report, false, ' ', $this->reviewer))->toThrow(ValidationException::class);
    $this->service->review($report, false, 'Add the figures for the second service', $this->reviewer);
    expect($report->fresh()->status)->toBe(UnitReport::RETURNED);

    // Three days after the last day: the corrected report keeps the lateness of its first hand-in.
    $this->travelTo(Carbon::parse('2026-10-06 10:00'));
    $again = $this->service->submit($this->cycle, $this->org->id, $this->unitA->id, 1, [...$data, 'achievements' => 'Served 400 and 120 requests'], $this->head);
    expect($again->id)->toBe($report->id)->and($again->status)->toBe(UnitReport::SUBMITTED)->and($again->days_late)->toBe(0);
    $this->service->review($again, true, null, $this->reviewer);
    expect($again->fresh()->status)->toBe(UnitReport::ACCEPTED);
    expect(fn () => $this->service->review($again->fresh(), true, null, $this->reviewer))->toThrow(ValidationException::class);

    // Unit B sent nothing: it is late, and the planning officer may still enter its report, marked late.
    $late = collect($this->service->rows($this->cycle, $this->org->id, 1, $this->reviewer))->first(fn (array $row): bool => $row['unit']['id'] === $this->unitB->id);
    expect($late['state'])->toBe('LATE')->and($late['days_late'])->toBe(3)->and($late['can_submit'])->toBeTrue();
    $other = $this->service->submit($this->cycle, $this->org->id, $this->unitB->id, 1, $data, $this->reviewer);
    expect($other->days_late)->toBe(3);

    // The pages follow the same rule.
    $index = route('performance.unit-reports.index', ['cycle_id' => $this->cycle->id, 'organization_id' => $this->org->id, 'month' => 1]);
    $this->actingAs($this->head)->get($index)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Performance/UnitReports/Index')->has('rows', 1)->where('rows.0.state', 'ACCEPTED')->where('can.review', false)->where('can.see_all', false));
    $this->actingAs($this->reviewer)->get($index)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('rows', 2)->where('can.review', true)->where('month', 1));
    $this->actingAs($this->head)->get(route('performance.unit-reports.show', $other->id))->assertForbidden();
    $this->actingAs($this->head)->get(route('performance.unit-reports.show', $again->id))->assertOk();

    // A reviewer does not review a report they handed in themselves.
    $this->actingAs($this->reviewer)->put(route('performance.unit-reports.review', $other->id), ['decision' => 'accept'])->assertForbidden();
    expect($other->fresh()->status)->toBe(UnitReport::SUBMITTED);
});

it('records the quarterly review next to the figures of the quarter', function (): void {
    $service = app(QuarterlyReviewService::class);
    $quarters = $service->quarters($this->cycle);

    // The first quarter runs from Hamle 1 to Meskerem 30, which is 2026-10-10.
    expect($quarters)->toHaveCount(4)
        ->and($quarters[0]['months'])->toBe([11, 12, 1])
        ->and($quarters[0]['starts']->toDateString())->toBe('2026-07-08')
        ->and($quarters[0]['ends']->toDateString())->toBe('2026-10-10');

    $rows = $service->rows($this->cycle, $this->org->id, $this->reviewer);
    expect($rows[0]['state'])->toBe('OPEN')->and($rows[0]['can_record'])->toBeTrue()
        ->and($rows[1]['state'])->toBe('NOT_OPEN')->and($rows[1]['can_record'])->toBeFalse()
        ->and($service->rows($this->cycle, $this->org->id, $this->head)[0]['can_record'])->toBeFalse();

    $this->service->submit($this->cycle, $this->org->id, $this->unitA->id, 1, ['achievements' => 'Served 400 requests'], $this->head);
    $facts = $service->facts($this->cycle, $this->org->id, 1);
    expect($facts['units'])->toBe(2)->and($facts['plan_score'])->toBeNull()
        ->and($facts['months'][2])->toBe(['period_no' => 1, 'handed_in' => 1, 'accepted' => 0, 'late' => 0]);

    $data = ['held_on' => '2026-10-01', 'management_count' => 12, 'staff_count' => 140, 'strengths' => 'Service time fell', 'gaps' => 'Two units reported late', 'decisions' => 'Reports by day 23'];
    expect(fn () => $service->save($this->cycle, $this->org->id, 1, $data, $this->head))->toThrow(AuthorizationException::class);
    expect(fn () => $service->save($this->cycle, $this->org->id, 1, [...$data, 'held_on' => '2026-10-02'], $this->reviewer))->toThrow(ValidationException::class);
    expect(fn () => $service->save($this->cycle, $this->org->id, 1, [...$data, 'held_on' => '2026-07-01'], $this->reviewer))->toThrow(ValidationException::class);
    $review = $service->save($this->cycle, $this->org->id, 1, $data, $this->reviewer);
    $again = $service->save($this->cycle, $this->org->id, 1, [...$data, 'staff_count' => 150], $this->reviewer);
    $row = $service->rows($this->cycle, $this->org->id, $this->reviewer)[0];
    expect($again->id)->toBe($review->id)->and($row['state'])->toBe('RECORDED')->and($row['participants'])->toBe(162)->and($row['held_on'])->toBe('2026-10-01');

    // The pages follow the same rule.
    $query = ['cycle_id' => $this->cycle->id, 'organization_id' => $this->org->id];
    $this->actingAs($this->head)->get(route('performance.quarterly-reviews.index', $query))->assertForbidden();
    $this->actingAs($this->reviewer)->get(route('performance.quarterly-reviews.index', $query))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Performance/QuarterlyReviews/Index')->has('rows', 4)->where('rows.0.state', 'RECORDED'));
    $this->actingAs($this->reviewer)->get(route('performance.quarterly-reviews.form', ['quarter' => 1, ...$query]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Performance/QuarterlyReviews/Form')->where('review.staff_count', 150)->where('facts.units', 2));
    $this->actingAs($this->reviewer)->get(route('performance.quarterly-reviews.form', ['quarter' => 2, ...$query]))->assertNotFound();
    $this->actingAs($this->reviewer)->post(route('performance.quarterly-reviews.store', ['quarter' => 1]), [...$query, ...$data, 'decisions' => 'Reports by day 22'])->assertRedirect();
    expect($review->fresh()->decisions)->toBe('Reports by day 22');
});
