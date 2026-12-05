<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Enums\EstablishmentStatus;
use App\Enums\OrganizationStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\User;
use Modules\Transfer\Application\Actions\ApproveTransferApprovalAction;
use Modules\Transfer\Application\Actions\CompleteTransferAction;
use Modules\Transfer\Application\Actions\SelectTransferCandidateAction;
use Modules\Transfer\Application\Services\TransferAnnouncementReadinessService;
use Modules\Transfer\Application\Services\TransferEligibilityService;
use Modules\Transfer\Contracts\Data\TransferAnnouncementStatus;
use Modules\Transfer\Contracts\Data\TransferApplicationStatus;
use Modules\Transfer\Domain\Enums\TransferApprovalType;
use Modules\Transfer\Domain\Models\TransferAnnouncement;
use Modules\Transfer\Domain\Models\TransferApplication;
use Modules\Transfer\Domain\Models\TransferApproval;
use Modules\Transfer\Domain\Models\TransferSetting;

function tsrOrg(string $code): Organization
{
    $type = OrganizationType::query()->firstOrCreate(['code' => 'DEPT'], ['name_en' => 'Department']);

    return Organization::query()->create([
        'organization_type_id' => $type->id,
        'code' => $code,
        'name_en' => 'Organization '.$code,
        'status' => OrganizationStatus::Active,
    ]);
}

function tsrPosition(string $orgId, string $title, int $slots = 5): Position
{
    static $counter = 0;
    $counter++;
    $position = Position::query()->create([
        'organization_id' => $orgId,
        'title_en' => $title,
        'job_position_code' => 'POS-TSR-'.$counter,
        'is_active' => true,
    ]);
    PositionEstablishment::query()->create([
        'organization_id' => $orgId,
        'position_id' => $position->id,
        'establishment_number' => 'EST-TSR-'.$counter,
        'approved_slots' => $slots,
        'status' => EstablishmentStatus::Approved,
        'effective_from' => now()->subYear()->toDateString(),
    ]);

    return $position;
}

function tsrEmployee(Organization $org, Position $position): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => 'EMP-'.uniqid(),
        'full_name' => 'Test Employee',
        'first_name' => 'Test',
        'last_name' => 'Employee',
        'gender' => 'M',
        'status' => EmployeeStatus::Active,
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id,
        'organization_id' => $org->id,
        'position_id' => $position->id,
        'assignment_status' => AssignmentStatus::Active,
        'effective_from' => now()->subMonths(6)->toDateString(),
        'is_current' => true,
    ]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee->fresh(['currentAssignment']);
}

function tsrAnnouncement(Organization $to, Position $position, int $vacancies = 1): TransferAnnouncement
{
    return TransferAnnouncement::query()->create([
        'organization_id' => $to->id,
        'position_id' => $position->id,
        'number_of_vacancies' => $vacancies,
        'opening_date' => now()->subDay()->toDateString(),
        'closing_date' => now()->addDays(30)->toDateString(),
        'status' => TransferAnnouncementStatus::Published,
        'created_by' => User::factory()->create()->id,
    ]);
}

function tsrApplication(TransferAnnouncement $announcement, Employee $employee, Organization $from, TransferApplicationStatus $status = TransferApplicationStatus::UnderReview): TransferApplication
{
    return TransferApplication::query()->create([
        'announcement_id' => $announcement->id,
        'employee_id' => $employee->id,
        'current_assignment_id' => $employee->current_assignment_id,
        'releasing_organization_id' => $from->id,
        'receiving_organization_id' => $announcement->organization_id,
        'status' => $status,
        'submitted_at' => now(),
    ]);
}

/** @return array{0: Organization, 1: Organization, 2: Position, 3: TransferAnnouncement} */
function tsrSetup(int $vacancies = 1): array
{
    $from = tsrOrg('TSR-FROM-'.uniqid());
    $to = tsrOrg('TSR-TO-'.uniqid());
    $destination = tsrPosition($to->id, 'Accountant');

    return [$from, $to, $destination, tsrAnnouncement($to, $destination, $vacancies)];
}

beforeEach(function (): void {
    TransferSetting::current()->update([
        'releasing_consent_required' => true,
        'receiving_consent_required' => true,
        'final_approval_required' => false,
        'require_same_position' => false,
        'require_same_grade' => false,
        'card_reprint_policy' => 'no_reprint',
        'service_recalculation_policy' => 'no_recalculation',
    ]);
});

test('selection keeps the effective date the selector chose', function (): void {
    [$from, , , $announcement] = tsrSetup();
    $employee = tsrEmployee($from, tsrPosition($from->id, 'Clerk'));
    $application = tsrApplication($announcement, $employee, $from);
    $date = now()->addDays(20)->toDateString();

    $selected = app(SelectTransferCandidateAction::class)->execute($application, User::factory()->create(), null, $date);

    expect($selected->effective_date->toDateString())->toBe($date)
        ->and($selected->status)->toBe(TransferApplicationStatus::ReleasePending);
});

test('a candidate cannot be selected for a position locked for assignment', function (): void {
    [$from, , $destination, $announcement] = tsrSetup();
    $destination->forceFill(['locked_at' => now()])->save();
    $application = tsrApplication($announcement, tsrEmployee($from, tsrPosition($from->id, 'Clerk')), $from);

    expect(fn () => app(SelectTransferCandidateAction::class)->execute($application, User::factory()->create()))
        ->toThrow(DomainException::class, __('transfers.positionLocked'));
    expect($application->fresh()->status)->toBe(TransferApplicationStatus::UnderReview);
});

test('a locked advertised position makes the announcement not ready to publish', function (): void {
    [, , $destination, $announcement] = tsrSetup();
    $destination->forceFill(['locked_at' => now()])->save();

    $result = app(TransferAnnouncementReadinessService::class)->assess($announcement);

    expect($result['ready'])->toBeFalse()
        ->and(collect($result['issues'])->pluck('code'))->toContain('POSITION_LOCKED');
});

test('no more candidates are selected than the advertised vacancies', function (): void {
    [$from, , , $announcement] = tsrSetup(vacancies: 1);
    $first = tsrApplication($announcement, tsrEmployee($from, tsrPosition($from->id, 'Clerk')), $from);
    $second = tsrApplication($announcement, tsrEmployee($from, tsrPosition($from->id, 'Clerk')), $from);
    $actor = User::factory()->create();

    app(SelectTransferCandidateAction::class)->execute($first, $actor);

    expect(fn () => app(SelectTransferCandidateAction::class)->execute($second, $actor))
        ->toThrow(DomainException::class, __('transfers.noSlotsLeft'));
});

test('an employee already selected elsewhere cannot be selected again', function (): void {
    [$from, , , $announcementA] = tsrSetup();
    [, , , $announcementB] = tsrSetup();
    $employee = tsrEmployee($from, tsrPosition($from->id, 'Clerk'));
    tsrApplication($announcementA, $employee, $from, TransferApplicationStatus::ReleasePending);
    $second = tsrApplication($announcementB, $employee, $from);

    expect(fn () => app(SelectTransferCandidateAction::class)->execute($second, User::factory()->create()))
        ->toThrow(DomainException::class, __('transfers.employeeHasActiveTransfer'));
});

test('the approval chain follows its own approval rows when settings change mid-way', function (): void {
    [$from, , , $announcement] = tsrSetup();
    $application = tsrApplication($announcement, tsrEmployee($from, tsrPosition($from->id, 'Clerk')), $from);
    $actor = User::factory()->create();
    app(SelectTransferCandidateAction::class)->execute($application, $actor);

    // Final approval switched on after selection: no final row exists, so it
    // must not become a stage the application waits for.
    TransferSetting::current()->update(['final_approval_required' => true, 'receiving_consent_required' => false]);
    $approve = app(ApproveTransferApprovalAction::class);
    $approval = fn (TransferApprovalType $type) => TransferApproval::query()
        ->where('transfer_application_id', $application->id)->where('approval_type', $type->value)->firstOrFail();

    $approve->execute($approval(TransferApprovalType::Release), $actor);
    expect($application->fresh()->status)->toBe(TransferApplicationStatus::ReceivingPending);

    $approve->execute($approval(TransferApprovalType::Receiving), $actor);
    expect($application->fresh()->status)->toBe(TransferApplicationStatus::Approved);
});

test('the same-position rule compares the kind of post, not the position record', function (): void {
    TransferSetting::current()->update(['require_same_position' => true]);
    [$from, , , $announcement] = tsrSetup();
    $eligibility = app(TransferEligibilityService::class);

    $accountant = tsrEmployee($from, tsrPosition($from->id, 'Accountant'));
    $clerk = tsrEmployee($from, tsrPosition($from->id, 'Clerk'));

    expect($eligibility->evaluate($accountant, $announcement)['rules']['same_position']['passed'])->toBeTrue()
        ->and($eligibility->evaluate($clerk, $announcement)['rules']['same_position']['passed'])->toBeFalse();
});

test('a system error is not stored as the implementation failure reason', function (): void {
    [$from, , , $announcement] = tsrSetup();
    $application = tsrApplication($announcement, tsrEmployee($from, tsrPosition($from->id, 'Clerk')), $from, TransferApplicationStatus::Approved);

    $record = new ReflectionMethod(CompleteTransferAction::class, 'recordImplementationFailure');
    $record->invoke(app(CompleteTransferAction::class), $application, new RuntimeException('SQLSTATE[23000]: insert into employees values (secret)'));
    $record->invoke(app(CompleteTransferAction::class), $application->fresh(), new DomainException('The transfer destination has no available approved capacity.'));

    expect($application->fresh()->implementation_failure)->toBe('The transfer destination has no available approved capacity.');

    $record->invoke(app(CompleteTransferAction::class), $application->fresh(), new RuntimeException('SQLSTATE[23000]: secret'));
    expect($application->fresh()->implementation_failure)->toBe(__('transfers.implementationFailedGeneric'))
        ->and($application->fresh()->status)->toBe(TransferApplicationStatus::ImplementationFailed);
});
