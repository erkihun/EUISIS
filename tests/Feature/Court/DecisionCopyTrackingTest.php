<?php

declare(strict_types=1);

use App\Models\PublicHoliday;
use App\Services\Calendar\PublicHolidayCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Court\Application\Services\DecisionCopies;
use Modules\Court\Domain\Models\CaseType;
use Modules\Court\Domain\Models\CourtCase;
use Modules\Court\Domain\Models\CourtStaffMember as User;
use Modules\Court\Domain\Models\Decision;
use Modules\Court\Domain\Models\DecisionCopy;
use Modules\Court\Domain\Models\Permission;
use Modules\Court\Domain\Models\Role;
use Modules\Court\Domain\Models\Team;

/*
| ADR 0050: the copy of a decision reaches the two sides within five working
| days of the decision (Proclamation 86/2017, as the court's approved structure
| study quotes it). Working days are the system's: the work week that counts
| statutory deadlines and the shared public holidays.
*/

beforeEach(function (): void {
    // Wednesday; the decision below is given on Monday 2 November 2026.
    Carbon::setTestNow(Carbon::parse('2026-11-04 09:00:00', 'Africa/Addis_Ababa'));
    $this->copies = app(DecisionCopies::class);
});

afterEach(fn () => Carbon::setTestNow());

function copyStaff(array $permissions, ?Team $team = null): User
{
    $role = Role::query()->create(['name' => 'copy-'.Str::uuid()]);
    $role->permissions()->sync(collect($permissions)->map(fn (string $name): int => Permission::query()->firstOrCreate(['name' => $name], ['label' => Str::headline($name)])->id));
    $user = User::factory()->create(['status' => 'active']);
    $user->roles()->attach($role);
    $team?->users()->attach($user);

    return $user;
}

function copyDecision(string $status = 'published', bool $approved = true, string $date = '2026-11-02', ?Team $team = null): Decision
{
    $type = CaseType::query()->firstOrCreate(['name' => 'Copy tracking test']);
    $case = CourtCase::query()->create([
        'case_number' => 'CP-'.Str::upper(Str::random(10)), 'title' => 'Copy tracking case',
        'case_type_id' => $type->id, 'filing_date' => '2026-10-01', 'assigned_team_id' => $team?->id,
    ]);
    $decision = Decision::query()->create([
        'court_case_id' => $case->id, 'case_number' => $case->case_number, 'decision_date' => $date,
        'name' => 'Copy tracking ruling', 'decision_content' => 'Decision content.', 'status' => $status,
    ]);
    if ($approved) {
        $decision->forceFill(['approved_at' => Carbon::parse($date.' 15:00:00'), 'approved_by' => null])->save();
    }

    return $decision->refresh();
}

it('counts five working days from the decision on the system calendar', function (): void {
    $decision = copyDecision();

    // Monday 2 Nov → Tue 3, Wed 4, Thu 5, Fri 6, Mon 9: the weekend is not counted.
    expect($this->copies->givenOn($decision))->toBe('2026-11-02')
        ->and($this->copies->dueOn($decision))->toBe('2026-11-09');

    $summary = $this->copies->summary($decision);
    expect($summary['state'])->toBe('pending')
        ->and($summary['working_days'])->toBe(5)
        ->and($summary['parties'])->toHaveCount(2)
        ->and($summary['parties'][0]['delivered_on'])->toBeNull();
});

it('moves the last day when a public holiday falls inside the five days', function (): void {
    PublicHoliday::query()->create(['name_en' => 'Court test holiday', 'name_am' => 'የፈተና በዓል', 'holiday_date' => '2026-11-05', 'is_recurring' => false, 'is_active' => true]);
    app(PublicHolidayCalendar::class)->clearCache();

    // Thursday 5 is a holiday: Tue 3, Wed 4, Fri 6, Mon 9, Tue 10.
    expect($this->copies->dueOn(copyDecision()))->toBe('2026-11-10');
});

it('gives a draft no deadline', function (): void {
    $draft = copyDecision(status: 'draft', approved: false);

    expect($this->copies->dueOn($draft))->toBeNull()
        ->and($this->copies->summary($draft)['state'])->toBe('not_given');
});

it('records the delivery to each side and the sixty days to appeal that follow', function (): void {
    $decision = copyDecision();
    $registrar = copyStaff(['decision.view', 'decisions.view', 'decision.copy.record']);

    $this->actingAs($registrar)->post(route('court.decisions.copies.store', $decision), [
        'party' => 'applicant', 'delivered_on' => '2026-11-03', 'method' => 'in_person', 'recipient_name' => 'Abebe Kebede',
    ])->assertRedirect(route('court.decisions.show', $decision))->assertSessionHasNoErrors();

    $summary = $this->copies->summary($decision->refresh());
    $applicant = collect($summary['parties'])->firstWhere('party', 'applicant');
    expect($summary['state'])->toBe('pending')
        ->and($applicant['delivered_on'])->toBe('2026-11-03')
        ->and($applicant['on_time'])->toBeTrue()
        ->and($applicant['recipient_name'])->toBe('Abebe Kebede')
        ->and($applicant['appeal_until'])->toBe('2027-01-02')
        ->and(DecisionCopy::query()->sole()->recorded_by_user_id)->toBe($registrar->id);

    $this->actingAs($registrar)->post(route('court.decisions.copies.store', $decision), [
        'party' => 'respondent', 'delivered_on' => '2026-11-04', 'method' => 'letter',
    ])->assertSessionHasNoErrors();

    expect($this->copies->summary($decision->refresh())['state'])->toBe('delivered');

    // A second record for the same side corrects the first; it does not add a row.
    $this->actingAs($registrar)->post(route('court.decisions.copies.store', $decision), [
        'party' => 'applicant', 'delivered_on' => '2026-11-04', 'method' => 'letter',
    ])->assertSessionHasNoErrors();
    expect(DecisionCopy::query()->count())->toBe(2)
        ->and(DecisionCopy::query()->where('party', 'applicant')->sole()->delivered_on->toDateString())->toBe('2026-11-04');
});

it('shows a copy as overdue after the last day and as late when it is delivered then', function (): void {
    $decision = copyDecision();
    $registrar = copyStaff(['decision.view', 'decisions.view', 'decision.copy.record']);

    // Thursday 12 November: three working days past Monday 9 (Tue 10, Wed 11, Thu 12).
    Carbon::setTestNow(Carbon::parse('2026-11-12 10:00:00', 'Africa/Addis_Ababa'));
    $summary = $this->copies->summary($decision);
    expect($summary['state'])->toBe('overdue')
        ->and($summary['working_days_late'])->toBe(3)
        ->and($this->copies->overdueCount())->toBe(1);

    foreach (['applicant', 'respondent'] as $party) {
        $this->copies->record($decision, $registrar, ['party' => $party, 'delivered_on' => '2026-11-11', 'method' => 'in_person']);
    }
    $summary = $this->copies->summary($decision->refresh());
    expect($summary['state'])->toBe('delivered_late')
        ->and($summary['parties'][0]['on_time'])->toBeFalse()
        ->and($summary['parties'][0]['working_days_late'])->toBe(2)
        ->and($this->copies->overdueCount())->toBe(0);
});

it('refuses a delivery before the decision, in the future, or before the approval', function (): void {
    $registrar = copyStaff(['decision.view', 'decision.copy.record']);
    $decision = copyDecision();

    expect(fn () => $this->copies->record($decision, $registrar, ['party' => 'applicant', 'delivered_on' => '2026-11-01', 'method' => 'in_person']))
        ->toThrow(ValidationException::class, __('court::decision_copies.errors.before_decision'))
        ->and(fn () => $this->copies->record($decision, $registrar, ['party' => 'applicant', 'delivered_on' => '2026-11-05', 'method' => 'in_person']))
        ->toThrow(ValidationException::class, __('court::decision_copies.errors.in_future'))
        ->and(fn () => $this->copies->record(copyDecision(approved: false), $registrar, ['party' => 'applicant', 'delivered_on' => '2026-11-03', 'method' => 'in_person']))
        ->toThrow(ValidationException::class, __('court::decision_copies.errors.not_approved'))
        ->and(fn () => $this->copies->record(copyDecision(status: 'draft', approved: false), $registrar, ['party' => 'applicant', 'delivered_on' => '2026-11-03', 'method' => 'in_person']))
        ->toThrow(ValidationException::class, __('court::decision_copies.errors.not_published'));

    // Staff do not record "taken in the portal": only the portal does.
    $this->actingAs($registrar)->post(route('court.decisions.copies.store', $decision), ['party' => 'applicant', 'delivered_on' => '2026-11-03', 'method' => 'system'])
        ->assertSessionHasErrors('method');
    expect(DecisionCopy::query()->count())->toBe(0);
});

it('records the day a party takes the decision in the portal, once, and only when it may be taken', function (): void {
    $decision = copyDecision();

    $this->copies->tookInPortal($decision, 'applicant', 'Abebe Kebede');
    $this->copies->tookInPortal($decision, 'applicant', 'Someone Else');

    $copy = DecisionCopy::query()->sole();
    expect($copy->method)->toBe('system')
        ->and($copy->delivered_on->toDateString())->toBe('2026-11-04')
        ->and($copy->recipient_name)->toBe('Abebe Kebede')
        ->and($copy->recorded_by_user_id)->toBeNull();

    // Not approved: nothing can be taken, so nothing is recorded.
    $this->copies->tookInPortal(copyDecision(approved: false), 'respondent', 'Bureau');
    expect(DecisionCopy::query()->count())->toBe(1);
});

it('lets the registry see published decisions of every bench, never a draft, and keeps recording to its permission', function (): void {
    $team = Team::query()->create(['name' => 'First bench']);
    $published = copyDecision(team: $team);
    $draft = copyDecision(status: 'draft', approved: false, team: $team);
    $registrar = copyStaff(['decision.view', 'decisions.view', 'decision.copy.record']);
    $reader = copyStaff(['decision.view', 'decisions.view']);

    $this->actingAs($registrar)->get(route('court.decisions.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Court/Decisions/Index')
            ->has('decisions.data', 1)
            ->where('decisions.data.0.id', $published->id)
            ->where('decisions.data.0.copy.state', 'pending')
            ->where('decisions.data.0.copy.due_on', '2026-11-09')
            ->where('copy_overdue', 0));
    $this->actingAs($registrar)->get(route('court.decisions.show', $published))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('copy.due_on', '2026-11-09')->where('can.recordCopy', true)->where('copy.appeal_days', 60));
    $this->actingAs($registrar)->get(route('court.decisions.show', $draft))->assertForbidden();

    // Without the permission: no decision of a bench the reader is not on, and no recording.
    $this->actingAs($reader)->get(route('court.decisions.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('decisions.data', 0)->where('copy_overdue', null));
    $this->actingAs($reader)->post(route('court.decisions.copies.store', $published), ['party' => 'applicant', 'delivered_on' => '2026-11-03', 'method' => 'in_person'])
        ->assertRedirect(route('court.dashboard'));
    expect(DecisionCopy::query()->count())->toBe(0);
});

it('lists the decisions whose copy is still to be delivered, oldest first', function (): void {
    $older = copyDecision(date: '2026-10-26');
    $newer = copyDecision();
    $done = copyDecision(date: '2026-10-27');
    $registrar = copyStaff(['decision.view', 'decisions.view', 'decision.copy.record']);
    foreach (['applicant', 'respondent'] as $party) {
        $this->copies->record($done, $registrar, ['party' => $party, 'delivered_on' => '2026-10-28', 'method' => 'in_person']);
    }

    $this->actingAs($registrar)->get(route('court.decisions.index', ['copy' => 'pending']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('decisions.data', 2)
            ->where('decisions.data.0.id', $older->id)
            ->where('decisions.data.0.copy.state', 'overdue')
            ->where('decisions.data.1.id', $newer->id)
            ->where('filters.copy', 'pending')
            ->where('copy_overdue', 1));
});
