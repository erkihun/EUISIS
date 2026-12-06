<?php

declare(strict_types=1);

use App\Contracts\SmsGateway;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Grievance\Application\Notifications\CommitteeMembershipNotification;
use Modules\Grievance\Application\Services\GrievanceCaseAccessService;
use Modules\Grievance\Application\Services\GrievanceCaseService;
use Modules\Grievance\Application\Services\GrievanceCommitteeService;
use Modules\Grievance\Contracts\CommitteeSeats;
use Modules\Grievance\Contracts\Data\CommitteeType;
use Modules\Grievance\Contracts\Data\GrievanceCommitteeSelectionSource as Source;
use Modules\Grievance\Contracts\Data\GrievanceRoles;
use Modules\Grievance\Domain\Models\Grievance;
use Modules\Grievance\Domain\Models\GrievanceCommittee;
use Modules\Grievance\Domain\Models\GrievanceCommitteeMember;
use Tests\Support\GrievanceScenario;

/*
 * ADR 0043: a serving committee seat gives the committee role's work, My
 * Portal lists seats and cases, the profile shows memberships, and members
 * are told when named, approved and ended.
 */

final class SeatsFakeSms implements SmsGateway
{
    /** @var list<array{0: string, 1: string}> */
    public array $sent = [];

    public function send(string $phoneNumber, string $message): bool
    {
        $this->sent[] = [$phoneNumber, $message];

        return true;
    }

    public function isConfigured(): bool
    {
        return true;
    }
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-05 09:00:00'));
    $this->s = GrievanceScenario::build();
});

afterEach(fn () => Carbon::setTestNow());

/** An employee whose account holds the Employee permissions only, seated on $committee. */
function seatsEmployeeOnlyMember(GrievanceScenario $s, GrievanceCommittee $committee, string $role = 'member'): User
{
    $user = GrievanceScenario::user(GrievanceScenario::employee($s->woreda, $s->woredaUnit), GrievanceRoles::EMPLOYEE_PERMISSIONS);
    GrievanceCommitteeMember::query()->create([
        'committee_id' => $committee->id, 'employee_id' => $user->employee_id, 'role' => $role,
        'selection_source' => Source::ElectedByEmployees->value, 'effective_from' => now()->subMonth()->toDateString(),
        'status' => 'active', 'term_number' => 1,
    ]);
    app(CommitteeSeats::class)->flush();

    return $user->refresh();
}

function seatsFileAndAccept(GrievanceScenario $s): Grievance
{
    $cases = app(GrievanceCaseService::class);
    $g = $cases->submit($cases->createDraft($s->complainant, [
        'subject' => 'Unfair shift allocation', 'description' => 'Confidential narrative.',
        'category_id' => $s->category->id, 'incident_date' => '2026-09-20',
    ]), $s->complainant);

    return $cases->intakeAccept($g, $s->intake, 'Complete');
}

function seatsAdministrator(GrievanceScenario $s): User
{
    $admin = GrievanceScenario::user(GrievanceScenario::employee($s->woreda, $s->woredaUnit), GrievanceRoles::ADMINISTRATOR_PERMISSIONS);
    GrievanceScenario::scope($admin, $s->woreda);

    return $admin;
}

function seatsSetting(string $key, bool $on): void
{
    SystemSetting::query()->updateOrCreate(['group' => 'notifications', 'key' => $key], ['value' => $on ? '1' : '0', 'type' => 'boolean', 'label_en' => $key, 'label_am' => $key]);
    app(SystemSettingsService::class)->clearCache();
}

it('lets an employee-only member work the cases of their committee', function (): void {
    $member = seatsEmployeeOnlyMember($this->s, $this->s->committee);
    expect($member->can('grievances.review'))->toBeTrue()
        ->and($member->can('dashboard.view'))->toBeFalse()
        // A member is not given the chair's work.
        ->and($member->can('grievance_decisions.finalize'))->toBeFalse();

    $g = seatsFileAndAccept($this->s);
    $access = app(GrievanceCaseAccessService::class);

    expect($access->canView($member, $g))->toBeTrue()
        ->and($access->canReview($member, $g))->toBeTrue()
        ->and($access->canSeeInternalNotes($member, $g))->toBeTrue();

    $this->actingAs($member)->get(route('grievances.cases.show', $g))->assertOk();
    $this->actingAs($member)->get(route('employee.committees'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Employee/MyCommittees')
            ->where('linked', true)
            ->has('memberships', 1)
            ->where('memberships.0.serving', true)
            ->where('memberships.0.role', 'member')
            ->has('grievance_cases', 1)
            ->where('grievance_cases.0.id', $g->id)
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('grievances.review')));
});

it('lists each serving committee under Committee work and opens its own tasks', function (): void {
    $member = seatsEmployeeOnlyMember($this->s, $this->s->committee);
    $g = seatsFileAndAccept($this->s);
    $committeeId = (string) $this->s->committee->id;

    $this->actingAs($member)->get(route('employee.portal'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('portal_committees.0.id', $committeeId)
            ->where('portal_committees.0.role', 'member')
            ->where('committee_work.committees.0.id', $committeeId)
            ->where('committee_work.committees.0.open_cases', 1)
            ->where('committee_work.cases.0.id', $g->id));

    $this->actingAs($member)->get(route('employee.committees', ['committee' => $committeeId]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('committee.committee_id', $committeeId)
            ->where('committee.role', 'member')
            ->has('grievance_cases', 1)
            ->where('grievance_cases.0.committee_id', $committeeId));

    // A committee the employee does not serve on is refused.
    $pending = GrievanceCommittee::query()->create([
        'organization_id' => $this->s->woreda->id, 'committee_type' => CommitteeType::Grievance->value,
        'name_en' => 'Other committee', 'status' => 'active', 'created_by' => $this->s->intake->id,
        'effective_from' => now()->subMonth()->toDateString(),
    ]);
    $this->actingAs($member)->get(route('employee.committees', ['committee' => $pending->id]))->assertNotFound();
});

it('lists a committee awaiting approval under Committee work without giving its work', function (): void {
    $pending = GrievanceCommittee::query()->create([
        'organization_id' => $this->s->woreda->id, 'committee_type' => CommitteeType::Grievance->value,
        'name_en' => 'Pending committee', 'status' => 'pending_approval', 'created_by' => $this->s->intake->id,
        'effective_from' => now()->subMonth()->toDateString(),
    ]);
    $named = seatsEmployeeOnlyMember($this->s, $pending);

    expect($named->can('grievances.review'))->toBeFalse();
    $this->actingAs($named)->get(route('employee.portal'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('portal_committees.0.id', (string) $pending->id)
            ->where('portal_committees.0.serving', false)
            ->where('committee_work.committees.0.serving', false));
    $this->actingAs($named)->get(route('employee.committees', ['committee' => $pending->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('committee.serving', false)->has('grievance_cases', 0));
});

it('lists every committee a member sits on, of any kind', function (): void {
    $member = seatsEmployeeOnlyMember($this->s, $this->s->committee);
    $disciplinary = GrievanceCommittee::query()->create([
        'organization_id' => $this->s->woreda->id, 'committee_type' => CommitteeType::Disciplinary->value,
        'name_en' => 'Discipline committee', 'name_am' => 'የዲሲፕሊን ኮሚቴ', 'status' => 'active', 'created_by' => $this->s->intake->id,
        'effective_from' => now()->subMonth()->toDateString(),
    ]);
    GrievanceCommitteeMember::query()->create([
        'committee_id' => $disciplinary->id, 'employee_id' => $member->employee_id, 'role' => 'chairperson',
        'selection_source' => Source::ElectedByEmployees->value, 'effective_from' => now()->subMonth()->toDateString(),
        'status' => 'active', 'term_number' => 1,
    ]);
    app(CommitteeSeats::class)->flush();

    $this->actingAs($member->fresh())->get(route('employee.portal'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('portal_committees', 2)
            ->where('portal_committees', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all()
                === collect([(string) $this->s->committee->id, (string) $disciplinary->id])->sort()->values()->all())
            ->has('committee_work.committees', 2));
});

it('gives a chair seat the chair work and never widens case access', function (): void {
    $chair = seatsEmployeeOnlyMember($this->s, $this->s->committee, 'chairperson');
    expect($chair->can('grievance_decisions.finalize'))->toBeTrue();

    // A case of another institution is not visible through the seat.
    $other = GrievanceScenario::user(GrievanceScenario::employee($this->s->bureau, $this->s->directorate), GrievanceRoles::EMPLOYEE_PERMISSIONS);
    $cases = app(GrievanceCaseService::class);
    $g = $cases->submit($cases->createDraft($other, ['subject' => 'S', 'description' => 'D', 'category_id' => $this->s->category->id]), $other);

    expect(app(GrievanceCaseAccessService::class)->canView($chair, $g))->toBeFalse();
    $this->actingAs($chair)->get(route('grievances.cases.show', $g))->assertNotFound();
});

it('gives nothing for a committee awaiting approval or a term that has ended', function (): void {
    $pending = GrievanceCommittee::query()->create([
        'organization_id' => $this->s->woreda->id, 'committee_type' => CommitteeType::Grievance->value,
        'name_en' => 'Pending committee', 'status' => 'pending_approval', 'created_by' => $this->s->intake->id,
        'effective_from' => now()->subMonth()->toDateString(),
    ]);
    $named = seatsEmployeeOnlyMember($this->s, $pending);
    expect($named->can('grievances.review'))->toBeFalse();

    $member = seatsEmployeeOnlyMember($this->s, $this->s->committee);
    expect($member->can('grievances.review'))->toBeTrue();

    GrievanceCommitteeMember::query()->where('employee_id', $member->employee_id)
        ->update(['status' => 'inactive', 'effective_to' => now()->subDay()->toDateString()]);
    app(CommitteeSeats::class)->flush();
    $fresh = User::query()->find($member->id);

    expect($fresh->can('grievances.review'))->toBeFalse();
    $this->actingAs($fresh)->get(route('employee.committees'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('memberships.0.serving', false)->has('grievance_cases', 0));
});

it('shows committee memberships on My Profile', function (): void {
    $member = seatsEmployeeOnlyMember($this->s, $this->s->committee, 'writer');

    $this->actingAs($member)->get(route('employee.profile'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Employee/SelfService')
            ->has('committee_memberships', 1)
            ->where('committee_memberships.0.committee_id', $this->s->committee->id)
            ->where('committee_memberships.0.role', 'writer'));
});

it('tells a member when named, when the committee is approved and when the term ends', function (): void {
    Notification::fake();
    seatsSetting('email_notifications_enabled', true);
    seatsSetting('sms_notifications_enabled', true);
    $sms = new SeatsFakeSms;
    $this->app->instance(SmsGateway::class, $sms);

    $admin = seatsAdministrator($this->s);
    $committee = GrievanceCommittee::query()->create([
        'organization_id' => $this->s->woreda->id, 'committee_type' => CommitteeType::Grievance->value,
        'name_en' => 'Woreda Grievance Committee', 'name_am' => 'የወረዳው ቅሬታ ሰሚ ኮሚቴ',
        'status' => 'pending_approval', 'created_by' => $admin->id, 'effective_from' => now()->subMonth()->toDateString(),
    ]);
    $service = app(GrievanceCommitteeService::class);

    // Register the statutory five through the service; the first is our member.
    $users = [];
    foreach ([['chairperson', Source::AppointedByHead, 'male'], ['writer', Source::HrRepresentative, 'male'], ['member', Source::ElectedByEmployees, 'female'], ['member', Source::ElectedByEmployees, 'male'], ['member', Source::ElectedByEmployees, 'male']] as [$role, $source, $gender]) {
        $employee = GrievanceScenario::employee($this->s->woreda, $this->s->woredaUnit);
        $employee->forceFill(['gender' => $gender, 'phone' => '+2519'.random_int(10000000, 99999999)])->save();
        $users[$role.count($users)] = GrievanceScenario::user($employee, GrievanceRoles::EMPLOYEE_PERMISSIONS);
        $service->addMember($committee, $admin, [
            'employee_id' => $employee->id, 'role' => $role, 'effective_from' => now()->subWeek()->toDateString(), 'selection_source' => $source->value,
        ]);
    }
    $chair = $users['chairperson0'];

    Notification::assertSentTo($chair, CommitteeMembershipNotification::class, fn (CommitteeMembershipNotification $n) => $n->kind === 'named_pending' && in_array('mail', $n->channels, true) && in_array('database', $n->channels, true));
    expect($sms->sent)->toHaveCount(5);

    // A different user approves (separation of duties).
    $approver = seatsAdministrator($this->s);
    $service->approve($committee->refresh(), $approver);
    Notification::assertSentTo($chair, CommitteeMembershipNotification::class, fn (CommitteeMembershipNotification $n) => $n->kind === 'committee_approved');
    expect($chair->refresh()->can('grievance_decisions.finalize'))->toBeTrue();

    $memberRow = GrievanceCommitteeMember::query()->where('committee_id', $committee->id)->where('employee_id', $users['member4']->employee_id)->firstOrFail();
    $service->endMember($committee->refresh(), $memberRow, $admin, 'Transferred');
    Notification::assertSentTo($users['member4'], CommitteeMembershipNotification::class, fn (CommitteeMembershipNotification $n) => $n->kind === 'term_ended');
    expect($sms->sent)->toHaveCount(11);
});

it('renders the notice in the reader language with the committee name and role', function (): void {
    $data = ['module' => 'committee', 'kind' => 'appointed', 'committee_name_en' => 'Woreda Grievance Committee', 'committee_name_am' => 'የወረዳው ቅሬታ ሰሚ ኮሚቴ', 'role' => 'chairperson'];

    expect(CommitteeMembershipNotification::render($data, 'en')['message'])->toContain('Woreda Grievance Committee')->toContain('Chairperson')
        ->and(CommitteeMembershipNotification::render($data, 'am')['message'])->toContain('የወረዳው ቅሬታ ሰሚ ኮሚቴ')->toContain('ሰብሳቢ');
});
