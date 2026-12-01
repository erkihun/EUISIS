<?php

declare(strict_types=1);

use App\Models\AdministrativeTribunalCase;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Grievance\Application\Services\GrievanceAppealService;
use Modules\Grievance\Application\Services\GrievanceCaseService;
use Modules\Grievance\Application\Services\GrievanceCorrespondenceService;
use Modules\Grievance\Application\Services\GrievanceEscalationService;
use Modules\Grievance\Application\Services\GrievanceHandlerRegistry;
use Modules\Grievance\Application\Services\GrievanceHandlerUnitService;
use Modules\Grievance\Application\Services\GrievanceRoutingService;
use Modules\Grievance\Contracts\Data\GrievanceRoles;
use Modules\Grievance\Domain\Enums\GrievanceHandlerType;
use Modules\Grievance\Domain\Enums\GrievanceLetterLanguage;
use Modules\Grievance\Domain\Enums\GrievanceMovementType;
use Modules\Grievance\Domain\Models\Grievance;
use Modules\Grievance\Domain\Models\GrievanceAppeal;
use Modules\Grievance\Domain\Models\GrievanceCaseStage;
use Modules\Grievance\Domain\Models\GrievanceDecision;
use Modules\Grievance\Domain\Models\GrievanceExternalAuthority;
use Modules\Grievance\Domain\Models\GrievanceHandlerUnit;
use Tests\Support\GrievanceScenario;

/*
 * ADR 0030 (owner decision): there is one Grievance Directorate, and a case
 * reaches the Administrative Court only from it — after its decision, or when
 * it does not decide in time — never straight from a committee or a team.
 */

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-05 09:00:00'));
    $this->s = GrievanceScenario::build();
    $this->admin = GrievanceScenario::user(GrievanceScenario::employee($this->s->bureau, null), GrievanceRoles::ADMINISTRATOR_PERMISSIONS);
    GrievanceScenario::scope($this->admin, $this->s->bureau);
    $this->tribunal = GrievanceExternalAuthority::query()->create([
        'code' => 'TRB-'.str()->upper(str()->random(6)), 'name_en' => 'Administrative Court',
        'organization_id' => $this->s->bureau->id, 'is_administrative_tribunal' => true, 'is_active' => true,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function gatewayCase(object $test): Grievance
{
    $cases = app(GrievanceCaseService::class);
    $g = $cases->createDraft($test->s->complainant, ['subject' => 'Grading', 'description' => 'Narrative.', 'category_id' => $test->s->category->id, 'incident_date' => '2026-09-20']);

    return $cases->intakeAccept($cases->submit($g, $test->s->complainant), $test->s->intake, 'Complete');
}

it('keeps one Grievance Directorate in the system', function (): void {
    $units = app(GrievanceHandlerUnitService::class);
    $units->designate($this->admin, ['organization_unit_id' => $this->s->directorate->id, 'kind' => 'directorate']);
    $second = GrievanceScenario::unit($this->s->bureau, 'directorate', 'Another Directorate');

    expect(fn () => $units->designate($this->admin, ['organization_unit_id' => $second->id, 'kind' => 'directorate']))
        ->toThrow(ValidationException::class, __('grievances.errors.only_one_directorate'));
    // A team is fine.
    expect($units->designate($this->admin, ['organization_unit_id' => $second->id, 'kind' => 'team'])->kind)->toBe('team');
});

it('allows a route to the court only from the Grievance Directorate', function (): void {
    $payload = fn (string $type, string $id) => [
        'source_handler_type' => $type, 'source_handler_id' => $id,
        'target_handler_type' => 'external_authority', 'target_handler_id' => $this->tribunal->id,
        'movement_type' => 'employee_appeal', 'priority' => 10, 'effective_from' => '2026-10-01',
    ];
    $this->actingAs($this->admin)->post(route('grievances.routes.store'), $payload('committee', $this->s->committee->id))
        ->assertSessionHasErrors('source_handler_id');

    app(GrievanceHandlerUnitService::class)->designate($this->admin, ['organization_unit_id' => $this->s->directorate->id, 'kind' => 'directorate']);
    $this->actingAs($this->admin)->post(route('grievances.routes.store'), $payload('organization_unit', $this->s->directorate->id))
        ->assertSessionHasNoErrors();
});

it('never moves a case to the court from a committee, even along an old route', function (): void {
    $g = gatewayCase($this);
    // A route written before this rule, straight from the committee to the court.
    $route = GrievanceScenario::route('committee', $this->s->committee->id, 'external_authority', $this->tribunal->id, 'referred');

    expect(fn () => app(GrievanceEscalationService::class)->refer($g, $this->s->chair, 'To court.', $route->id))
        ->toThrow(ValidationException::class);
    expect($g->refresh()->current_handler_type)->toBe(GrievanceHandlerType::Committee);
});

it('lets the employee go to the court when the Grievance Directorate does not decide in time', function (): void {
    $g = $this->s->moveToDirectorate(gatewayCase($this));
    GrievanceScenario::route('organization_unit', $this->s->directorate->id, 'external_authority', $this->tribunal->id, 'employee_appeal');
    $appeals = app(GrievanceAppealService::class);

    // Still within the directorate's time: no appeal yet.
    $g->currentStage->forceFill(['due_at' => now()->addDays(3)])->save();
    expect($appeals->eligibility($g->refresh())['allowed'])->toBeFalse();

    // Past due with no decision: the court is open to the employee.
    $g->currentStage->forceFill(['due_at' => now()->subDay()])->save();
    $eligibility = $appeals->eligibility($g->refresh());
    expect($eligibility['allowed'])->toBeTrue()->and($eligibility['overdue'])->toBeTrue();

    $appeal = $appeals->file($g, $this->s->complainant, 'The directorate did not decide in time.');
    expect($appeal->appealed_decision_id)->toBeNull()
        ->and($g->refresh()->current_handler_type)->toBe(GrievanceHandlerType::ExternalAuthority)
        ->and(AdministrativeTribunalCase::query()->where('grievance_id', $g->id)->exists())->toBeTrue()
        ->and(GrievanceAppeal::query()->count())->toBe(1);
});

it('tells the employee about the court only on a Grievance Directorate decision', function (): void {
    $g = gatewayCase($this);
    $letters = app(GrievanceCorrespondenceService::class);
    $atCommittee = GrievanceDecision::query()->forceCreate(['grievance_id' => $g->id, 'case_stage_id' => $g->current_stage_id, 'version_no' => 1, 'status' => 'draft', 'decision_text' => 'x']);
    expect($letters->tokenValues($g, GrievanceLetterLanguage::En, ['decision' => $atCommittee])['appeal_notice'])->toBe(__('grievances.letters.appeal_notice_internal', [], 'en'));

    $g = $this->s->moveToDirectorate($g);
    $atDirectorate = GrievanceDecision::query()->forceCreate(['grievance_id' => $g->id, 'case_stage_id' => $g->current_stage_id, 'version_no' => 1, 'status' => 'draft', 'decision_text' => 'x']);
    expect($letters->tokenValues($g, GrievanceLetterLanguage::En, ['decision' => $atDirectorate])['appeal_notice'])->toBe(__('grievances.letters.appeal_notice', [], 'en'));
});

/*
 * ADR 0047 (owner decision 2026-12-01): the Bureau Head is a level of its own
 * above the Grievance Directorate. Once it is designated it is the last level
 * inside the system, and the court is reached from it instead.
 */

/** Designate the Bureau Head's office in the scenario's bureau; with $named, name the Bureau Head too. */
function bureauHeadLevel(object $test, bool $named = true): OrganizationUnit
{
    $units = app(GrievanceHandlerUnitService::class);
    $office = GrievanceScenario::unit($test->s->bureau, 'office', 'Office of the Bureau Head');
    $designation = $units->designate($test->admin, ['organization_unit_id' => $office->id, 'kind' => 'bureau_head']);
    if ($named) {
        $test->bureauHead = GrievanceScenario::user(GrievanceScenario::employee($test->s->bureau, $office), GrievanceRoles::OFFICER_PERMISSIONS);
        $units->addMember($designation, $test->admin, ['employee_id' => $test->bureauHead->employee_id, 'responsibility' => 'head', 'effective_from' => '2026-10-01']);
    }

    return $office;
}

function moveToBureauHead(Grievance $grievance, OrganizationUnit $office): Grievance
{
    DB::transaction(function () use ($grievance, $office): void {
        $locked = Grievance::query()->whereKey($grievance->getKey())->lockForUpdate()->firstOrFail();
        $from = GrievanceCaseStage::query()->whereKey($locked->current_stage_id)->firstOrFail();
        app(GrievanceRoutingService::class)->createStage($locked, GrievanceHandlerType::OrganizationUnit, $office->id, GrievanceMovementType::ManualEscalation, null, $from, 'Escalated to the Bureau Head.');
    });

    return $grievance->refresh();
}

it('keeps one Bureau Head level, in the bureau of the Grievance Directorate', function (): void {
    $units = app(GrievanceHandlerUnitService::class);
    GrievanceScenario::scope($this->admin, $this->s->subcity);
    $units->designate($this->admin, ['organization_unit_id' => $this->s->directorate->id, 'kind' => 'directorate']);

    // Another institution's unit cannot be the Bureau Head level.
    $elsewhere = GrievanceScenario::unit($this->s->subcity, 'office', 'Sub-city Office');
    expect(fn () => $units->designate($this->admin, ['organization_unit_id' => $elsewhere->id, 'kind' => 'bureau_head']))
        ->toThrow(ValidationException::class, __('grievances.errors.bureau_head_other_institution'));

    bureauHeadLevel($this);
    $second = GrievanceScenario::unit($this->s->bureau, 'office', 'Another Office');
    expect(fn () => $units->designate($this->admin, ['organization_unit_id' => $second->id, 'kind' => 'bureau_head']))
        ->toThrow(ValidationException::class, __('grievances.errors.only_one_bureau_head'));

    $this->actingAs($this->admin)->get(route('grievances.bureau-head.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('kind', 'bureau_head')->where('bureau_head_exists', true)->where('summary.bureau_heads', 1)->has('units.data', 1));
});

it('sends no case to the Bureau Head level before the Bureau Head is named', function (): void {
    $g = $this->s->moveToDirectorate(gatewayCase($this));
    $office = bureauHeadLevel($this, named: false);
    // Someone else who works in that office is not its staff.
    GrievanceScenario::user(GrievanceScenario::employee($this->s->bureau, $office), GrievanceRoles::OFFICER_PERMISSIONS);

    expect(app(GrievanceHandlerRegistry::class)->designatedStaff($office->id))->toBe([])
        ->and(fn () => moveToBureauHead($g, $office))->toThrow(ValidationException::class, __('grievances.errors.bureau_head_not_named'));
    expect($g->refresh()->current_handler_id)->toBe($this->s->directorate->id);
});

it('reaches the court only from the Bureau Head once that level is designated', function (): void {
    $g = $this->s->moveToDirectorate(gatewayCase($this));
    GrievanceScenario::route('organization_unit', $this->s->directorate->id, 'external_authority', $this->tribunal->id, 'employee_appeal');
    $office = bureauHeadLevel($this);
    GrievanceScenario::route('organization_unit', $office->id, 'external_authority', $this->tribunal->id, 'employee_appeal');
    $appeals = app(GrievanceAppealService::class);
    $letters = app(GrievanceCorrespondenceService::class);

    // A new route to the court starts from the Bureau Head, no longer from the directorate.
    $payload = fn (string $kind, string $id) => [
        'source_handler_type' => $kind, 'source_handler_id' => $id,
        'target_handler_type' => 'external_authority', 'target_handler_id' => $this->tribunal->id,
        'movement_type' => 'referred', 'priority' => 10, 'effective_from' => '2026-10-01',
    ];
    $this->actingAs($this->admin)->post(route('grievances.routes.store'), $payload('directorate', $this->s->directorate->id))->assertSessionHasErrors('source_handler_id');
    $this->actingAs($this->admin)->post(route('grievances.routes.store'), $payload('bureau_head', $office->id))->assertSessionHasNoErrors();

    // At the directorate: an overdue stage opens no court path, and its decision points to the Bureau Head.
    $g->currentStage->forceFill(['due_at' => now()->subDay()])->save();
    expect($appeals->eligibility($g->refresh())['allowed'])->toBeFalse();
    $atDirectorate = GrievanceDecision::query()->forceCreate(['grievance_id' => $g->id, 'case_stage_id' => $g->current_stage_id, 'version_no' => 1, 'status' => 'draft', 'decision_text' => 'x']);
    expect($letters->tokenValues($g, GrievanceLetterLanguage::En, ['decision' => $atDirectorate])['appeal_notice'])->toBe(__('grievances.letters.appeal_notice_internal_bureau_head', [], 'en'));

    // At the Bureau Head: the decision letter names the court, and an overdue stage opens it.
    $g = moveToBureauHead($g, $office);
    $atBureauHead = GrievanceDecision::query()->forceCreate(['grievance_id' => $g->id, 'case_stage_id' => $g->current_stage_id, 'version_no' => 1, 'status' => 'draft', 'decision_text' => 'x']);
    expect($letters->tokenValues($g, GrievanceLetterLanguage::En, ['decision' => $atBureauHead])['appeal_notice'])->toBe(__('grievances.letters.appeal_notice', [], 'en'));

    $g->currentStage->forceFill(['due_at' => now()->subDay()])->save();
    $eligibility = $appeals->eligibility($g->refresh());
    expect($eligibility['allowed'])->toBeTrue()->and($eligibility['reason'])->toBe('grievances.appeal.bureau_head_overdue');

    $appeals->file($g, $this->s->complainant, 'The Bureau Head did not decide in time.');
    expect($g->refresh()->current_handler_type)->toBe(GrievanceHandlerType::ExternalAuthority)
        ->and(AdministrativeTribunalCase::query()->where('grievance_id', $g->id)->exists())->toBeTrue();
});

it('gives the Bureau Head level’s cases to the named Bureau Head only', function (): void {
    $office = bureauHeadLevel($this);
    $colleague = GrievanceScenario::user(GrievanceScenario::employee($this->s->bureau, $office), GrievanceRoles::OFFICER_PERMISSIONS);
    $registry = app(GrievanceHandlerRegistry::class);

    expect($registry->handlingUnitIdsOf($this->bureauHead->employee))->toContain($office->id)
        ->and($registry->handlingUnitIdsOf($colleague->employee))->not->toContain($office->id)
        ->and(array_map(fn (User $u) => $u->id, $registry->unitUsersWithPermission($office->id, 'grievances.view_assigned')))->toBe([$this->bureauHead->id]);
});

it('names the Bureau Head by institution and person, with no work unit asked for', function (): void {
    Storage::fake('local');
    $signature = fn () => UploadedFile::fake()->image('signature.png', 40, 20);
    $root = GrievanceScenario::unit($this->s->bureau, 'bureau', 'Bureau');
    app(GrievanceHandlerUnitService::class)->designate($this->admin, ['organization_unit_id' => $this->s->directorate->id, 'kind' => 'directorate']);
    // The Bureau Head is assigned to the institution itself, to no work unit.
    $head = GrievanceScenario::user(GrievanceScenario::employee($this->s->bureau, null, $this->s->headPosition), GrievanceRoles::OFFICER_PERMISSIONS);
    $payload = fn (string $employeeId) => ['kind' => 'bureau_head', 'organization_id' => $this->s->bureau->id, 'employee_id' => $employeeId, 'effective_from' => '2026-10-01', 'signature' => $signature()];

    // Somebody of another institution is refused, and nothing is set up.
    $this->actingAs($this->admin)->post(route('grievances.units.store'), $payload($this->s->teamLead->employee_id))->assertSessionHasErrors('employee_id');
    expect(GrievanceHandlerUnit::query()->where('kind', 'bureau_head')->exists())->toBeFalse();

    $this->actingAs($this->admin)->post(route('grievances.units.store'), $payload($head->employee_id))->assertSessionHasNoErrors();
    $level = GrievanceHandlerUnit::query()->where('kind', 'bureau_head')->sole();
    $registry = app(GrievanceHandlerRegistry::class);

    expect($level->organization_id)->toBe($this->s->bureau->id)
        ->and($level->organization_unit_id)->toBe($root->id)
        ->and($registry->designatedStaff($root->id))->toBe([$head->employee_id => 'head'])
        ->and($registry->handlingUnitIdsOf($head->employee))->toContain($root->id)
        // Shown as the Bureau Head of the institution, not by the unit it hangs on.
        ->and($registry->describe('organization_unit', $root->id)['name_en'])->toBe('Bureau Head')
        ->and($registry->availabilityProblems(GrievanceHandlerType::OrganizationUnit, $root->id))->toBe([]);

    // One Bureau Head for the institution.
    $this->actingAs($this->admin)->post(route('grievances.units.store'), $payload($head->employee_id))->assertSessionHasErrors('organization_id');
});
