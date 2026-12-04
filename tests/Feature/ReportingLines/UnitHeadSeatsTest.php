<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\ReportingLines\ReportingGraphRepository;
use App\Services\ReportingLines\UnitHeadSeats;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\DailyWork\Contracts\DailyWorkReviewers;
use Modules\FieldWork\Contracts\Data\FieldWorkRoles;
use Modules\FieldWork\Contracts\Data\FieldWorkStatus;
use Modules\FieldWork\Domain\Models\FieldWorkRequest;
use Modules\FieldWork\Domain\Models\FieldWorkType;
use Tests\Support\ReportingHierarchyFixture;

/*
 * Owner's rule (2026-12-04, ADR 0025): the person on the position marked
 * "Head of this unit" is the immediate supervisor of the unit's staff
 * everywhere, with no role or reviewer assignment handed out by an admin.
 */

const UHS_DAY = '2026-10-12';

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse(UHS_DAY.' 08:00:00', 'Africa/Addis_Ababa')->setTimezone(date_default_timezone_get()));
    Notification::fake();
    config(['features.structural_reporting' => true]);

    $this->f = ReportingHierarchyFixture::build();
    app(ReportingGraphRepository::class)->forget();
    $this->leader = $this->f->person('Leader', $this->f->teamLeader);
    $this->alice = $this->f->person('Alice', $this->f->member);
    // Both hold only the ordinary employee permissions: no supervisor role.
    $this->leaderUser = $this->f->user($this->leader, FieldWorkRoles::EMPLOYEE_PERMISSIONS);
    $this->aliceUser = $this->f->user($this->alice, FieldWorkRoles::EMPLOYEE_PERMISSIONS);
    app(OrganizationScopeService::class)->clearCache();
    app(UnitHeadSeats::class)->flush();
});

afterEach(fn () => Carbon::setTestNow());

it('gives the holder of the head position the supervisor permissions, and nobody else', function (): void {
    foreach (['leave.approve', 'field_work.approve', 'daily_activities.review', 'performance_reviews.manage', 'reporting-lines.view_team'] as $permission) {
        expect($this->leaderUser->fresh()->can($permission))->toBeTrue("head lacks {$permission}");
        expect($this->aliceUser->fresh()->can($permission))->toBeFalse("member has {$permission}");
    }
});

it('derives nothing from the position when structural reporting is off', function (): void {
    config(['features.structural_reporting' => false]);

    expect($this->leaderUser->fresh()->can('leave.approve'))->toBeFalse();
});

it('covers the unit staff for daily work and EPMS without a reviewer assignment', function (): void {
    $coverage = app(DailyWorkReviewers::class)->coverage($this->leaderUser->fresh());

    expect($coverage->employeeIds)->toContain((string) $this->alice->id)
        ->and($coverage->employeeIds)->not->toContain((string) $this->leader->id);
});

it('lets the head decide a field work request of the unit with no role handed out', function (): void {
    $destination = Organization::query()->create(['organization_type_id' => $this->f->bureau->organization_type_id, 'code' => 'UHS-DEST', 'name_en' => 'Health Bureau', 'status' => 'active']);
    $type = FieldWorkType::query()->where('code', 'INSPECTION')->firstOrFail();

    $this->actingAs($this->aliceUser)->post(route('employee.field-work.store'), [
        'action' => 'draft', 'field_work_type_id' => $type->id, 'purpose' => 'Inspect the records office',
        'destination_type' => 'registered_organization', 'destination_organization_id' => $destination->id,
        'start_date' => UHS_DAY, 'start_time' => '09:00', 'return_date' => UHS_DAY, 'return_time' => '15:00',
    ])->assertSessionHasNoErrors();
    $request = FieldWorkRequest::query()->latest('created_at')->latest('id')->firstOrFail();
    $this->actingAs($this->aliceUser)->post(route('employee.field-work.submit', $request))->assertSessionHasNoErrors();

    expect($request->fresh()->supervisor_user_id)->toBe($this->leaderUser->id);

    $this->actingAs($this->leaderUser->fresh())->post(route('field-work.requests.approve', $request))->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe(FieldWorkStatus::Approved);
});
