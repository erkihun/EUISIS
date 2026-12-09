<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\OrganizationScope\OrganizationScopeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Training\Application\Notifications\TrainingNotification;
use Modules\Training\Application\Services\TrainingCalendar;
use Modules\Training\Contracts\Data\TrainingRoles;
use Modules\Training\Contracts\EmployeeTrainingHistory;
use Modules\Training\Domain\Models\TrainingEvaluation;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingRound;
use Modules\Training\Domain\Models\TrainingSession;
use Modules\Training\Domain\Models\TrainingTopic;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Training (ADR 0069, Modules/Training/README.md)
|--------------------------------------------------------------------------
|
| Two institutions, Health and Education, each with an HR officer. The
| training unit's coordinator works city-wide. "Today" is 2026-12-09 in
| Addis Ababa, which is in the Ethiopian budget year 2019.
*/

/** @param array<int, string> $permissions */
function trnUser(string $role, array $permissions, ?Organization $scope, ?string $employeeId = null): User
{
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($permissions as $permission) {
        $roleModel->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(['status' => 'active', 'employee_id' => $employeeId]);
    $user->assignRole($roleModel);
    if ($scope !== null) {
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $scope->id, 'scope_type' => 'self', 'is_active' => true]);
    }
    $user->forgetCachedPermissions();

    return $user->fresh();
}

function trnEmployee(string $number, Organization $org, string $gender = 'female'): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} ሠራተኛ", 'name_en' => "{$number} Employee",
        'email' => strtolower($number).'@trn.test', 'status' => 'active', 'gender' => $gender, 'service_start_date' => '2018-01-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => test()->units[$org->id],
        'assignment_status' => 'active', 'effective_from' => '2020-01-01', 'is_current' => true,
    ]);
    $employee->forceFill(['current_assignment_id' => $assignment->id])->save();

    return $employee->fresh();
}

/** @return array<string, mixed> */
function trnNeedForm(array $overrides = []): array
{
    return [
        'title' => 'Customer handling', 'category' => 'service_delivery', 'source' => 'service_feedback',
        'gap' => 'Front desk staff do not follow the service standard.', 'target_group' => 'Front desk officers',
        'male_count' => 4, 'female_count' => 6, 'priority' => 'high', 'preferred_quarter' => 3, 'expected_result' => 'Fewer complaints.',
        ...$overrides,
    ];
}

function trnRound(string $status = TrainingRound::STATUS_OPEN, array $overrides = []): TrainingRound
{
    $round = new TrainingRound(['title' => '2019 needs', 'budget_year' => 2019, 'opens_on' => '2026-12-01', 'closes_on' => '2026-12-31', ...$overrides]);
    $round->forceFill(['status' => $status])->save();

    return $round;
}

function trnNeed(TrainingRound $round, Organization $org, string $status = TrainingNeed::STATUS_SUBMITTED, array $overrides = []): TrainingNeed
{
    $need = new TrainingNeed(trnNeedForm($overrides));
    $need->forceFill(['round_id' => $round->id, 'organization_id' => $org->id, 'status' => $status,
        'submitted_at' => $status === TrainingNeed::STATUS_DRAFT ? null : now(), 'submitted_by' => $status === TrainingNeed::STATUS_DRAFT ? null : test()->hrHealth->id])->save();

    return $need;
}

function trnSession(array $overrides = [], int $capacity = 2): TrainingSession
{
    $program = new TrainingProgram(['budget_year' => 2019, 'title' => 'Customer handling', 'category' => 'service_delivery', 'planned_participants' => 10]);
    $program->forceFill(['status' => TrainingProgram::STATUS_PLANNED])->save();
    $session = new TrainingSession(['starts_on' => '2026-12-08', 'ends_on' => '2026-12-10', 'venue' => 'City hall', 'trainer' => 'Abebe', 'capacity' => $capacity, ...$overrides]);
    $session->forceFill(['program_id' => $program->id, 'status' => TrainingSession::STATUS_SCHEDULED])->save();

    return $session;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Africa/Addis_Ababa'));

    $type = OrganizationType::query()->create(['code' => 'TRN-TYPE', 'name_en' => 'Bureau']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'TRN-HB', 'name_en' => 'Health Bureau', 'name_am' => 'ጤና ቢሮ', 'status' => 'active']);
    $this->education = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'TRN-EB', 'name_en' => 'Education Bureau', 'name_am' => 'ትምህርት ቢሮ', 'status' => 'active']);
    $this->units = [];
    foreach ([$this->health, $this->education] as $org) {
        $this->units[$org->id] = OrganizationUnit::query()->create(['organization_id' => $org->id, 'code' => $org->code.'-HR', 'name_en' => 'HR', 'unit_type' => 'directorate', 'status' => 'active'])->id;
    }

    $this->employeeA = trnEmployee('TRN-A', $this->health, 'female');
    $this->employeeB = trnEmployee('TRN-B', $this->health, 'male');
    $this->employeeC = trnEmployee('TRN-C', $this->education, 'female');

    $this->employeeUserA = trnUser('TRN Employee', TrainingRoles::EMPLOYEE_PERMISSIONS, $this->health, $this->employeeA->id);
    $this->employeeUserB = trnUser('TRN Employee', TrainingRoles::EMPLOYEE_PERMISSIONS, $this->health, $this->employeeB->id);
    $this->hrHealth = trnUser('TRN HR', TrainingRoles::HR_PERMISSIONS, $this->health);
    $this->hrEducation = trnUser('TRN HR', TrainingRoles::HR_PERMISSIONS, $this->education);
    // The training unit: its permission is city-wide by nature, whatever the scope of the account.
    $this->coordinator = trnUser('TRN Coordinator', ['training.manage', 'training.reports.view'], $this->education);

    app(OrganizationScopeService::class)->clearCache();
});

// ── The calendar ────────────────────────────────────────────────────────────

test('the budget year runs from Hamle 1 to Sene 30', function (): void {
    $calendar = app(TrainingCalendar::class);

    expect($calendar->currentBudgetYear())->toBe(2019)
        ->and($calendar->budgetYearOf('2026-07-07'))->toBe(2018)   // Sene 30, 2018
        ->and($calendar->budgetYearOf('2026-07-08'))->toBe(2019);  // Hamle 1, 2018
});

// ── Rounds ──────────────────────────────────────────────────────────────────

test('the training unit opens a round and the officers of the institutions are told', function (): void {
    $this->actingAs($this->coordinator)->post(route('training.rounds.store'), [
        'title' => '2019 needs', 'budget_year' => 2019, 'opens_on' => '2026-12-09', 'closes_on' => '2026-12-31', 'instructions' => 'Send by the closing day.',
    ])->assertRedirect();
    $round = TrainingRound::query()->sole();
    expect($round->status)->toBe(TrainingRound::STATUS_DRAFT);

    // A draft round is not shown to the institutions.
    $this->actingAs($this->hrHealth)->get(route('training.needs.round', $round))->assertNotFound();

    $this->actingAs($this->coordinator)->post(route('training.rounds.open', $round))->assertRedirect();
    expect($round->fresh()->status)->toBe(TrainingRound::STATUS_OPEN)
        ->and($this->hrHealth->notifications()->count())->toBe(1)
        ->and($this->hrEducation->notifications()->count())->toBe(1)
        ->and($this->hrHealth->notifications()->first()->data['kind'])->toBe('round_opened')
        ->and(AuditLog::query()->where('event_type', 'training.round_opened')->count())->toBe(1);
});

test('only the training unit manages rounds', function (): void {
    $round = trnRound();

    $this->actingAs($this->hrHealth)->get(route('training.rounds.index'))->assertForbidden();
    $this->actingAs($this->hrHealth)->get(route('training.rounds.show', $round))->assertForbidden();
    $this->actingAs($this->hrHealth)->post(route('training.rounds.close', $round))->assertForbidden();
    $this->actingAs($this->employeeUserA)->get(route('training.rounds.index'))->assertForbidden();
    $this->actingAs($this->coordinator)->get(route('training.rounds.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/training/Rounds', false)->has('trainingRounds.data', 1));
});

test('a round whose closing day has passed is not opened again until the day is moved', function (): void {
    $round = trnRound(TrainingRound::STATUS_CLOSED, ['closes_on' => '2026-12-05']);

    $this->actingAs($this->coordinator)->post(route('training.rounds.open', $round))->assertSessionHasErrors('round');
    $this->actingAs($this->coordinator)->put(route('training.rounds.update', $round), ['title' => '2019 needs', 'budget_year' => 2019, 'opens_on' => '2026-12-01', 'closes_on' => '2026-12-20'])->assertRedirect();
    $this->actingAs($this->coordinator)->post(route('training.rounds.open', $round))->assertSessionHasNoErrors();
    expect($round->fresh()->status)->toBe(TrainingRound::STATUS_OPEN);
});

// ── The needs collection form ───────────────────────────────────────────────

test('an HR officer enters the needs of their institution and sends them', function (): void {
    $round = trnRound();

    $this->actingAs($this->hrHealth)->get(route('training.needs.create', $round))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/training/NeedForm', false)->where('trainingOrganization.id', $this->health->id));
    $this->actingAs($this->hrHealth)->post(route('training.needs.store', $round), [...trnNeedForm(), 'organization_id' => $this->health->id])->assertRedirect();
    $this->actingAs($this->hrHealth)->post(route('training.needs.store', $round), [...trnNeedForm(['title' => 'Records keeping', 'priority' => 'low']), 'organization_id' => $this->health->id])->assertRedirect();

    $need = TrainingNeed::query()->where('title', 'Customer handling')->sole();
    expect($need->status)->toBe(TrainingNeed::STATUS_DRAFT)->and($need->organization_id)->toBe($this->health->id)->and($need->participants())->toBe(10);

    // The training unit does not see what has not been sent.
    $this->actingAs($this->coordinator)->get(route('training.rounds.show', $round))->assertInertia(fn (Assert $page) => $page->has('trainingNeeds.data', 0));

    $this->actingAs($this->hrHealth)->post(route('training.needs.submit', $round), ['organization_id' => $this->health->id])->assertSessionHasNoErrors();
    expect(TrainingNeed::query()->where('status', TrainingNeed::STATUS_SUBMITTED)->count())->toBe(2)
        ->and($this->coordinator->notifications()->first()->data['kind'])->toBe('needs_submitted')
        ->and(AuditLog::query()->where('event_type', 'training.needs_submitted')->count())->toBe(1);

    // Sent: no longer changed or removed by the institution.
    $this->actingAs($this->hrHealth)->put(route('training.needs.update', $need), trnNeedForm(['title' => 'Changed']))->assertSessionHasErrors('need');
    $this->actingAs($this->hrHealth)->delete(route('training.needs.destroy', $need))->assertSessionHasErrors('need');
    $this->actingAs($this->coordinator)->get(route('training.rounds.show', $round))->assertInertia(fn (Assert $page) => $page
        ->component('modules/training/RoundShow', false)->has('trainingNeeds.data', 2)->where('trainingTotals.submitted.female', 12));
});

test('the form refuses a need without people, a gap or a known field of training', function (): void {
    $round = trnRound();

    $this->actingAs($this->hrHealth)->post(route('training.needs.store', $round), [
        ...trnNeedForm(['male_count' => 0, 'female_count' => 0, 'gap' => 'short', 'category' => 'cooking']), 'organization_id' => $this->health->id,
    ])->assertSessionHasErrors(['female_count', 'gap', 'category']);
    expect(TrainingNeed::query()->count())->toBe(0);
});

test('the training unit keeps the list of topics, and only the unit', function (): void {
    $this->actingAs($this->hrHealth)->get(route('training.topics.index'))->assertForbidden();
    $this->actingAs($this->hrHealth)->post(route('training.topics.store'), ['title' => 'Records keeping', 'category' => 'professional'])->assertForbidden();

    $this->actingAs($this->coordinator)->post(route('training.topics.store'), ['title' => ' Records keeping ', 'category' => 'professional'])->assertSessionHasNoErrors();
    $this->actingAs($this->coordinator)->post(route('training.topics.store'), ['title' => 'Records keeping', 'category' => 'ict'])->assertSessionHasErrors('title');
    $topic = TrainingTopic::query()->sole();
    expect($topic->title)->toBe('Records keeping')->and($topic->is_active)->toBeTrue();

    $this->actingAs($this->coordinator)->put(route('training.topics.update', $topic), ['title' => 'Records and archive keeping', 'category' => 'professional'])->assertSessionHasNoErrors();
    $this->actingAs($this->coordinator)->post(route('training.topics.toggle', $topic))->assertSessionHasNoErrors();
    expect($topic->refresh()->title)->toBe('Records and archive keeping')->and($topic->is_active)->toBeFalse();
    $this->actingAs($this->coordinator)->get(route('training.topics.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/training/Topics', false)->has('trainingTopics.data', 1));
});

test('the training unit chooses the topics of each round on the form of the round', function (): void {
    $kept = TrainingTopic::query()->create(['title' => 'Service standards', 'category' => 'service_delivery']);
    $left = TrainingTopic::query()->create(['title' => 'Budget rules', 'category' => 'finance']);
    $form = ['title' => '2020 needs', 'budget_year' => app(TrainingCalendar::class)->currentBudgetYear() + 1, 'opens_on' => '2026-12-10', 'closes_on' => '2026-12-31'];

    $this->actingAs($this->coordinator)->get(route('training.rounds.create'))->assertInertia(fn (Assert $page) => $page->has('trainingTopics', 2));

    // Ticked topics, and one written on the form that joins the list. A name already in the list is not made twice.
    $this->actingAs($this->coordinator)->post(route('training.rounds.store'), [...$form, 'topic_ids' => [$kept->id], 'new_topics' => [
        ['title' => ' Sign language basics ', 'category' => 'languages'], ['title' => 'sign language basics', 'category' => 'ict'], ['title' => 'Budget rules', 'category' => 'finance'],
    ]])->assertSessionHasNoErrors();
    $round = TrainingRound::query()->where('title', '2020 needs')->sole();
    expect($round->topics()->pluck('title')->sort()->values()->all())->toBe(['Budget rules', 'Service standards', 'Sign language basics'])
        ->and(TrainingTopic::query()->count())->toBe(3)
        ->and(TrainingTopic::query()->where('title', 'Sign language basics')->sole()->category)->toBe('languages');

    // Another round has its own topics.
    $other = trnRound();
    expect($other->topics()->count())->toBe(0);

    // The form of the round shows what it has; unticking takes a topic out of this round only.
    $this->actingAs($this->coordinator)->get(route('training.rounds.edit', $round))->assertInertia(fn (Assert $page) => $page->has('trainingRound.topic_ids', 3));
    $this->actingAs($this->coordinator)->put(route('training.rounds.update', $round), [...$form, 'topic_ids' => [$left->id]])->assertSessionHasNoErrors();
    expect($round->topics()->pluck('title')->all())->toBe(['Budget rules'])->and(TrainingTopic::query()->count())->toBe(3);

    // A round with no topic asks for the subject in words.
    $this->actingAs($this->coordinator)->put(route('training.rounds.update', $round), [...$form, 'topic_ids' => []])->assertSessionHasNoErrors();
    $round->forceFill(['status' => TrainingRound::STATUS_OPEN])->save();
    $this->actingAs($this->hrHealth)->get(route('training.needs.create', $round))->assertInertia(fn (Assert $page) => $page->has('trainingTopics', 0));

    $this->actingAs($this->coordinator)->post(route('training.rounds.store'), [...$form, 'topic_ids' => [(string) Str::uuid()]])->assertSessionHasErrors('topic_ids.0');
});

test('the training needs page counts what was sent by training topic', function (): void {
    $round = trnRound();
    $asked = TrainingTopic::query()->create(['title' => 'Service standards', 'category' => 'service_delivery']);
    $quiet = TrainingTopic::query()->create(['title' => 'Budget rules', 'category' => 'finance']);
    $round->topics()->sync([$asked->id, $quiet->id]);

    $picked = ['title' => 'Service standards', 'category' => 'service_delivery'];
    trnNeed($round, $this->health, TrainingNeed::STATUS_SUBMITTED, $picked)->forceFill(['topic_id' => $asked->id])->save();
    trnNeed($round, $this->education, TrainingNeed::STATUS_ACCEPTED, [...$picked, 'male_count' => 1, 'female_count' => 2, 'priority' => 'low'])->forceFill(['topic_id' => $asked->id])->save();
    trnNeed($round, $this->health, TrainingNeed::STATUS_SUBMITTED, ['title' => 'Sign language basics', 'category' => 'languages', 'male_count' => 2, 'female_count' => 0]);
    // Not sent: still the institution's own, never counted.
    trnNeed($round, $this->education, TrainingNeed::STATUS_DRAFT, $picked)->forceFill(['topic_id' => $asked->id])->save();

    $this->actingAs($this->hrHealth)->get(route('training.collected.index'))->assertForbidden();
    // One table: a row per institution that sent, a column per topic of the round, then the written-in subjects.
    $this->actingAs($this->coordinator)->get(route('training.collected.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('modules/training/CollectedNeeds', false)
        ->where('trainingRound.id', $round->id)
        ->has('trainingColumns', 3)
        ->where('trainingColumns.0.title', 'Budget rules')->where('trainingColumns.0.needs', 0)
        ->where('trainingColumns.1.key', $asked->id)->where('trainingColumns.1.needs', 2)->where('trainingColumns.1.female', 8)->where('trainingColumns.1.male', 5)
        ->where('trainingColumns.2.key', 'written')->where('trainingColumns.2.subjects', 1)->where('trainingColumns.2.male', 2)
        ->has('trainingMatrix', 2)
        ->where('trainingMatrix.0.id', $this->health->id)->where('trainingMatrix.0.needs', 2)->where('trainingMatrix.0.male', 6)->where('trainingMatrix.0.female', 6)
        ->where("trainingMatrix.0.cells.{$asked->id}.female", 6)->where('trainingMatrix.0.cells.written.male', 2)
        ->missing("trainingMatrix.0.cells.{$quiet->id}")
        ->where('trainingMatrix.1.id', $this->education->id)->where("trainingMatrix.1.cells.{$asked->id}.male", 1)->where("trainingMatrix.1.cells.{$asked->id}.female", 2)
        ->missing('trainingMatrix.1.cells.written')
        ->where('trainingTotals.needs', 3)->where('trainingTotals.topics', 2)->where('trainingTotals.institutions', 2)->where('trainingTotals.people', 15));

    $this->actingAs($this->coordinator)->get(route('training.collected.index', ['round' => $round->id, 'category' => 'languages']))
        ->assertInertia(fn (Assert $page) => $page->has('trainingColumns', 1)->where('trainingColumns.0.key', 'written')
            ->has('trainingMatrix', 1)->where('trainingTotals.needs', 1)->where('trainingTotals.institutions', 1));
    $this->actingAs($this->coordinator)->get(route('training.collected.index', ['round' => (string) Str::uuid()]))->assertNotFound();
});

test('a need picks its subject from the list, or writes one that is not on it', function (): void {
    $round = trnRound();
    $topic = TrainingTopic::query()->create(['title' => 'Service standards', 'category' => 'service_delivery']);
    $off = TrainingTopic::query()->create(['title' => 'Old subject', 'category' => 'law', 'is_active' => false]);
    $notInRound = TrainingTopic::query()->create(['title' => 'Budget rules', 'category' => 'finance']);
    $round->topics()->sync([$topic->id, $off->id]);

    // The form offers the topics chosen for the round that the unit still offers.
    $this->actingAs($this->hrHealth)->get(route('training.needs.create', $round))
        ->assertInertia(fn (Assert $page) => $page->has('trainingTopics', 1)->where('trainingTopics.0.id', $topic->id));

    // A picked topic gives the need its name and field, whatever else was typed.
    $this->actingAs($this->hrHealth)->post(route('training.needs.store', $round), [
        ...trnNeedForm(['title' => 'Typed over', 'category' => 'ict']), 'topic_id' => $topic->id, 'organization_id' => $this->health->id,
    ])->assertSessionHasNoErrors();
    $picked = TrainingNeed::query()->where('topic_id', $topic->id)->sole();
    expect($picked->title)->toBe('Service standards')->and($picked->category)->toBe('service_delivery');

    // Not on the list: written in, with no topic.
    $this->actingAs($this->hrHealth)->post(route('training.needs.store', $round), [
        ...trnNeedForm(['title' => 'Sign language basics', 'category' => 'languages']), 'topic_id' => '', 'organization_id' => $this->health->id,
    ])->assertSessionHasNoErrors();
    expect(TrainingNeed::query()->where('title', 'Sign language basics')->sole()->topic_id)->toBeNull();

    // A topic that is switched off, or unknown, is not picked.
    foreach ([$off->id, $notInRound->id, (string) Str::uuid()] as $id) {
        $this->actingAs($this->hrHealth)->post(route('training.needs.store', $round), [
            ...trnNeedForm(), 'topic_id' => $id, 'organization_id' => $this->health->id,
        ])->assertSessionHasErrors('topic_id');
    }

    // A need keeps its topic after the unit takes it out of the round, and may change to its own words.
    $round->topics()->detach($topic->id);
    $this->actingAs($this->hrHealth)->get(route('training.needs.edit', $picked))->assertInertia(fn (Assert $page) => $page->has('trainingTopics', 1));
    $this->actingAs($this->hrHealth)->put(route('training.needs.update', $picked), [...trnNeedForm(['priority' => 'low']), 'topic_id' => $topic->id])->assertSessionHasNoErrors();
    expect($picked->refresh()->topic_id)->toBe($topic->id)->and($picked->priority)->toBe('low');
    $this->actingAs($this->hrHealth)->put(route('training.needs.update', $picked), [...trnNeedForm(['title' => 'Own words']), 'topic_id' => ''])->assertSessionHasNoErrors();
    expect($picked->refresh()->topic_id)->toBeNull()->and($picked->title)->toBe('Own words');
});

test('an HR officer never touches the needs of another institution', function (): void {
    $round = trnRound();
    $need = trnNeed($round, $this->health, TrainingNeed::STATUS_DRAFT);

    $this->actingAs($this->hrEducation)->post(route('training.needs.store', $round), [...trnNeedForm(), 'organization_id' => $this->health->id])->assertForbidden();
    $this->actingAs($this->hrEducation)->get(route('training.needs.round', [$round, 'organization' => $this->health->id]))->assertForbidden();
    $this->actingAs($this->hrEducation)->get(route('training.needs.edit', $need))->assertForbidden();
    $this->actingAs($this->hrEducation)->put(route('training.needs.update', $need), trnNeedForm())->assertForbidden();
    $this->actingAs($this->hrEducation)->delete(route('training.needs.destroy', $need))->assertForbidden();
    $this->actingAs($this->hrEducation)->post(route('training.needs.submit', $round), ['organization_id' => $this->health->id])->assertForbidden();
    $this->actingAs($this->employeeUserA)->get(route('training.needs.index'))->assertForbidden();

    // Their own list does not show it either.
    $this->actingAs($this->hrEducation)->get(route('training.needs.round', $round))->assertOk()->assertInertia(fn (Assert $page) => $page->has('trainingNeeds', 0));
});

test('needs are taken only while the round is open and its closing day has not passed', function (): void {
    $closed = trnRound(TrainingRound::STATUS_CLOSED);
    $late = trnRound(TrainingRound::STATUS_OPEN, ['closes_on' => '2026-12-08']);

    foreach ([$closed, $late] as $round) {
        $this->actingAs($this->hrHealth)->post(route('training.needs.store', $round), [...trnNeedForm(), 'organization_id' => $this->health->id])->assertSessionHasErrors('round');
    }
    expect(TrainingNeed::query()->count())->toBe(0);
});

// ── The decision ────────────────────────────────────────────────────────────

test('the training unit puts needs of several institutions into one new training of the plan', function (): void {
    $round = trnRound();
    $first = trnNeed($round, $this->health);
    $second = trnNeed($round, $this->education, overrides: ['male_count' => 2, 'female_count' => 3]);

    $this->actingAs($this->coordinator)->post(route('training.rounds.decide', $round), [
        'action' => 'accept', 'needs' => [$first->id, $second->id], 'program_title' => 'Customer handling for front desks', 'program_category' => 'service_delivery',
    ])->assertSessionHasNoErrors();

    $program = TrainingProgram::query()->sole();
    expect($program->budget_year)->toBe(2019)->and($program->planned_participants)->toBe(15)
        ->and($first->fresh()->status)->toBe(TrainingNeed::STATUS_ACCEPTED)->and($first->fresh()->program_id)->toBe($program->id)
        ->and($second->fresh()->program_id)->toBe($program->id)
        ->and($this->hrHealth->notifications()->first()->data['kind'])->toBe('need_accepted');

    // A third need joins the same training.
    $third = trnNeed($round, $this->health, overrides: ['title' => 'Phone manners']);
    $this->actingAs($this->coordinator)->post(route('training.rounds.decide', $round), ['action' => 'accept', 'needs' => [$third->id], 'program_id' => $program->id])->assertSessionHasNoErrors();
    expect($third->fresh()->program_id)->toBe($program->id)->and(TrainingProgram::query()->count())->toBe(1);
});

test('a need is sent back or declined only with a reason, and a returned need is corrected and sent again', function (): void {
    $round = trnRound();
    $need = trnNeed($round, $this->health);

    $this->actingAs($this->coordinator)->post(route('training.rounds.decide', $round), ['action' => 'return', 'needs' => [$need->id]])->assertSessionHasErrors('note');
    $this->actingAs($this->coordinator)->post(route('training.rounds.decide', $round), ['action' => 'return', 'needs' => [$need->id], 'note' => 'Say which officers.'])->assertSessionHasNoErrors();
    expect($need->fresh()->status)->toBe(TrainingNeed::STATUS_RETURNED)->and($need->fresh()->decision_note)->toBe('Say which officers.');

    // Decided once: a second decision on the same need is refused.
    $this->actingAs($this->coordinator)->post(route('training.rounds.decide', $round), ['action' => 'decline', 'needs' => [$need->id], 'note' => 'No.'])->assertSessionHasErrors('needs');

    $this->actingAs($this->hrHealth)->put(route('training.needs.update', $need), trnNeedForm(['target_group' => 'Front desk officers of the three clinics']))->assertSessionHasNoErrors();
    $this->actingAs($this->hrHealth)->post(route('training.needs.submit', $round), ['organization_id' => $this->health->id])->assertSessionHasNoErrors();
    expect($need->fresh()->status)->toBe(TrainingNeed::STATUS_SUBMITTED)->and($need->fresh()->decision_note)->toBeNull();

    $this->actingAs($this->coordinator)->post(route('training.rounds.decide', $round), ['action' => 'decline', 'needs' => [$need->id], 'note' => 'Covered by another training.'])->assertSessionHasNoErrors();
    expect($need->fresh()->status)->toBe(TrainingNeed::STATUS_DECLINED)
        ->and(AuditLog::query()->where('event_type', 'training.need_decided')->count())->toBe(2);
    $this->actingAs($this->hrHealth)->post(route('training.rounds.decide', $round), ['action' => 'accept', 'needs' => [$need->id], 'program_title' => 'X', 'program_category' => 'other'])->assertForbidden();
});

// ── The plan and its sessions ───────────────────────────────────────────────

test('the training unit keeps the plan and schedules a session', function (): void {
    $this->actingAs($this->coordinator)->post(route('training.programs.store'), [
        'budget_year' => 2019, 'title' => 'Ethics for public servants', 'category' => 'ethics', 'planned_participants' => 40, 'planned_quarter' => 2, 'duration_days' => 3, 'budget_amount' => '25000.50',
    ])->assertRedirect();
    $program = TrainingProgram::query()->sole();

    $this->actingAs($this->coordinator)->post(route('training.sessions.store', $program), ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-19', 'venue' => 'Hall', 'capacity' => 30])->assertSessionHasErrors('ends_on');
    $this->actingAs($this->coordinator)->post(route('training.sessions.store', $program), ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-22', 'venue' => 'Hall', 'trainer' => 'Sara', 'capacity' => 30])->assertRedirect();
    $session = TrainingSession::query()->sole();
    expect($session->days())->toBe(3)->and($session->status)->toBe(TrainingSession::STATUS_SCHEDULED);

    // With a scheduled session the training stays in the plan.
    $this->actingAs($this->coordinator)->post(route('training.programs.cancel', $program))->assertSessionHasErrors('program');
    $this->actingAs($this->hrHealth)->get(route('training.programs.index'))->assertForbidden();
    $this->actingAs($this->hrHealth)->post(route('training.sessions.store', $program), ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-22', 'venue' => 'Hall', 'capacity' => 30])->assertForbidden();
    $this->actingAs($this->coordinator)->get(route('training.programs.show', $program))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/training/ProgramShow', false)->has('trainingSessions', 1));
});

// ── Participants ────────────────────────────────────────────────────────────

test('an HR officer nominates only their own employees, and the training unit confirms within the seats', function (): void {
    $session = trnSession(capacity: 1);

    $this->actingAs($this->hrHealth)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeC->id])->assertForbidden();
    $this->actingAs($this->hrHealth)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeA->id])->assertSessionHasNoErrors();
    $this->actingAs($this->hrHealth)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeA->id])->assertSessionHasErrors('employee_id');
    $this->actingAs($this->hrHealth)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeB->id])->assertSessionHasNoErrors();
    $this->actingAs($this->hrEducation)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeC->id])->assertSessionHasNoErrors();

    $a = TrainingParticipant::query()->where('employee_id', $this->employeeA->id)->sole();
    $b = TrainingParticipant::query()->where('employee_id', $this->employeeB->id)->sole();
    expect($a->status)->toBe(TrainingParticipant::STATUS_NOMINATED)->and($a->gender)->toBe('female')->and($a->organization_id)->toBe($this->health->id);

    // A nomination is not an invitation: the employee sees nothing yet.
    $this->actingAs($this->employeeUserA)->get(route('employee.training.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('trainingUpcoming', 0));

    // An officer sees the people of their own institution only.
    $this->actingAs($this->hrEducation)->get(route('training.sessions.show', $session))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('modules/training/SessionShow', false)->has('trainingParticipants', 1)->where('trainingCanManage', false)->where('trainingEvaluations', null));
    $this->actingAs($this->coordinator)->get(route('training.sessions.show', $session))->assertInertia(fn (Assert $page) => $page->has('trainingParticipants', 3)->where('trainingCanManage', true));

    $this->actingAs($this->hrHealth)->post(route('training.participants.confirm', $a))->assertForbidden();
    $this->actingAs($this->coordinator)->post(route('training.participants.confirm', $a))->assertSessionHasNoErrors();
    expect($a->fresh()->status)->toBe(TrainingParticipant::STATUS_CONFIRMED)
        ->and($this->employeeUserA->notifications()->first()->data['kind'])->toBe('invited');
    $this->actingAs($this->employeeUserA)->get(route('employee.training.index'))->assertInertia(fn (Assert $page) => $page->has('trainingUpcoming', 1));

    // One seat only.
    $this->actingAs($this->coordinator)->post(route('training.participants.confirm', $b))->assertSessionHasErrors('participant');

    // An officer withdraws a nominee, never a confirmed participant, never another institution's.
    $this->actingAs($this->hrHealth)->delete(route('training.participants.remove', $a))->assertForbidden();
    $this->actingAs($this->hrEducation)->delete(route('training.participants.remove', $b))->assertForbidden();
    $this->actingAs($this->hrHealth)->delete(route('training.participants.remove', $b))->assertSessionHasNoErrors();
    expect(TrainingParticipant::query()->whereKey($b->id)->exists())->toBeFalse();
});

test('closing a session records each result, numbers the certificates and drops unconfirmed nominations', function (): void {
    $session = trnSession();
    $this->actingAs($this->coordinator)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeA->id])->assertSessionHasNoErrors();
    $this->actingAs($this->coordinator)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeB->id])->assertSessionHasNoErrors();
    $this->actingAs($this->hrEducation)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeC->id])->assertSessionHasNoErrors();
    $a = TrainingParticipant::query()->where('employee_id', $this->employeeA->id)->sole();
    $b = TrainingParticipant::query()->where('employee_id', $this->employeeB->id)->sole();
    // The unit's own choice is confirmed at once.
    expect($a->status)->toBe(TrainingParticipant::STATUS_CONFIRMED);

    $this->actingAs($this->hrHealth)->post(route('training.sessions.complete', $session), ['results' => [$a->id => ['outcome' => 'completed']]])->assertForbidden();
    // A result for every confirmed participant.
    $this->actingAs($this->coordinator)->post(route('training.sessions.complete', $session), ['results' => [$a->id => ['outcome' => 'completed', 'days_attended' => 3]]])->assertSessionHasErrors('results');
    $this->actingAs($this->coordinator)->post(route('training.sessions.complete', $session), ['results' => [
        $a->id => ['outcome' => 'completed', 'days_attended' => 9],
        $b->id => ['outcome' => 'absent', 'days_attended' => 2],
    ]])->assertSessionHasNoErrors();

    expect($session->fresh()->status)->toBe(TrainingSession::STATUS_COMPLETED)
        ->and($a->fresh()->status)->toBe(TrainingParticipant::STATUS_COMPLETED)
        ->and($a->fresh()->days_attended)->toBe(3)   // never more than the session's days
        ->and($a->fresh()->certificate_number)->toBe('TRN-2019-00001')
        ->and($b->fresh()->status)->toBe(TrainingParticipant::STATUS_ABSENT)->and($b->fresh()->days_attended)->toBe(0)->and($b->fresh()->certificate_number)->toBeNull()
        ->and(TrainingParticipant::query()->where('employee_id', $this->employeeC->id)->exists())->toBeFalse()
        ->and($this->employeeUserA->notifications()->get()->pluck('data.kind')->all())->toContain('completed');

    // Closed: nothing more is added or recorded.
    $this->actingAs($this->coordinator)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeC->id])->assertSessionHasErrors('session');
    $this->actingAs($this->coordinator)->post(route('training.sessions.complete', $session), ['results' => [$a->id => ['outcome' => 'absent']]])->assertSessionHasErrors('session');

    expect(app(EmployeeTrainingHistory::class)->completedFor($this->employeeA->id))->toHaveCount(1)
        ->and(app(EmployeeTrainingHistory::class)->completedFor($this->employeeB->id))->toBe([]);
});

test('results are not recorded before the first day, and a cancelled session tells the invited', function (): void {
    $session = trnSession(['starts_on' => '2026-12-15', 'ends_on' => '2026-12-16']);
    $this->actingAs($this->coordinator)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeA->id]);
    $a = TrainingParticipant::query()->sole();

    $this->actingAs($this->coordinator)->post(route('training.sessions.complete', $session), ['results' => [$a->id => ['outcome' => 'completed']]])->assertSessionHasErrors('session');
    $this->actingAs($this->coordinator)->post(route('training.sessions.cancel', $session))->assertSessionHasErrors('reason');
    $this->actingAs($this->coordinator)->post(route('training.sessions.cancel', $session), ['reason' => 'The hall is not free.'])->assertSessionHasNoErrors();

    expect($session->fresh()->status)->toBe(TrainingSession::STATUS_CANCELLED)
        ->and($this->employeeUserA->notifications()->get()->pluck('data.kind')->sort()->values()->all())->toBe(['invited', 'session_cancelled']);
    $this->actingAs($this->employeeUserA)->get(route('employee.training.index'))->assertInertia(fn (Assert $page) => $page->has('trainingUpcoming', 0)->has('trainingHistory', 0));
});

// ── My trainings ────────────────────────────────────────────────────────────

test('an employee gives an opinion once, on a training they finished, and only their own', function (): void {
    $session = trnSession();
    $this->actingAs($this->coordinator)->post(route('training.sessions.nominate', $session), ['employee_id' => $this->employeeA->id]);
    $a = TrainingParticipant::query()->sole();
    $marks = ['content_rating' => 5, 'trainer_rating' => 4, 'organization_rating' => 3, 'usefulness_rating' => 5, 'comment' => 'Useful.'];

    // Not finished yet.
    $this->actingAs($this->employeeUserA)->post(route('employee.training.evaluate', $a), $marks)->assertSessionHasErrors('participant');
    $this->actingAs($this->coordinator)->post(route('training.sessions.complete', $session), ['results' => [$a->id => ['outcome' => 'completed']]])->assertSessionHasNoErrors();

    $this->actingAs($this->employeeUserB)->post(route('employee.training.evaluate', $a), $marks)->assertNotFound();
    $this->actingAs($this->employeeUserA)->post(route('employee.training.evaluate', $a), [...$marks, 'trainer_rating' => 6])->assertSessionHasErrors('trainer_rating');
    $this->actingAs($this->employeeUserA)->post(route('employee.training.evaluate', $a), $marks)->assertSessionHasNoErrors();
    $this->actingAs($this->employeeUserA)->post(route('employee.training.evaluate', $a), $marks)->assertSessionHasErrors('participant');
    expect(TrainingEvaluation::query()->count())->toBe(1);

    $this->actingAs($this->employeeUserA)->get(route('employee.training.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('modules/training/MyTraining', false)->has('trainingHistory', 1)
        ->where('trainingHistory.0.certificate_number', 'TRN-2019-00001')->where('trainingHistory.0.evaluation.content_rating', 5));
    // The training unit reads the marks without names.
    $this->actingAs($this->coordinator)->get(route('training.sessions.show', $session))->assertInertia(fn (Assert $page) => $page
        ->where('trainingEvaluations.count', 1)->where('trainingEvaluations.averages.trainer_rating', 4)->where('trainingEvaluations.comments.0', 'Useful.'));
    // A user without an employee record has no My trainings page.
    $this->actingAs(trnUser('TRN Employee', TrainingRoles::EMPLOYEE_PERMISSIONS, $this->health))->get(route('employee.training.index'))->assertForbidden();
});

// ── The report ──────────────────────────────────────────────────────────────

test('the report counts finished trainings by institution, and an officer sees only their own', function (): void {
    $session = trnSession(capacity: 5);
    foreach ([$this->employeeA, $this->employeeB, $this->employeeC] as $employee) {
        $this->actingAs($this->coordinator)->post(route('training.sessions.nominate', $session), ['employee_id' => $employee->id])->assertSessionHasNoErrors();
    }
    $ids = TrainingParticipant::query()->pluck('id', 'employee_id');
    $this->actingAs($this->coordinator)->post(route('training.sessions.complete', $session), ['results' => [
        $ids[$this->employeeA->id] => ['outcome' => 'completed'],
        $ids[$this->employeeB->id] => ['outcome' => 'incomplete', 'days_attended' => 1],
        $ids[$this->employeeC->id] => ['outcome' => 'completed'],
    ]])->assertSessionHasNoErrors();

    $this->actingAs($this->coordinator)->get(route('training.report'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('modules/training/Report', false)
        ->where('trainingTotals.completed', 2)->where('trainingTotals.incomplete', 1)->where('trainingTotals.female', 2)->where('trainingTotals.male', 0)
        ->where('trainingTotals.sessions_held', 1)->has('trainingByInstitution', 2)->where('trainingByCategory.0.category', 'service_delivery'));
    $this->actingAs($this->hrHealth)->get(route('training.report'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('trainingTotals.completed', 1)->where('trainingTotals.incomplete', 1)->where('trainingTotals.sessions_held', null)
        ->has('trainingByInstitution', 1)->where('trainingByInstitution.0.organization.id', $this->health->id));
    $this->actingAs($this->coordinator)->get(route('training.report', ['year' => 2018]))->assertInertia(fn (Assert $page) => $page->where('trainingTotals.completed', 0));
    $this->actingAs($this->employeeUserA)->get(route('training.report'))->assertForbidden();
});

// ── Wiring ──────────────────────────────────────────────────────────────────

test('the notice is written in the reader\'s language', function (): void {
    $data = ['kind' => 'needs_submitted', 'params' => ['title' => 'R1', 'institution_en' => 'Health Bureau', 'institution_am' => 'ጤና ቢሮ']];

    expect(TrainingNotification::render($data, 'en')['message'])->toContain('Health Bureau')
        ->and(TrainingNotification::render($data, 'am')['message'])->toContain('ጤና ቢሮ');
});

test('with the feature switched off every training route is a 404', function (): void {
    config(['features.training' => false]);

    $this->actingAs($this->coordinator)->get(route('training.rounds.index'))->assertNotFound();
    $this->actingAs($this->employeeUserA)->get(route('employee.training.index'))->assertNotFound();
});
