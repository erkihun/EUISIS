<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Assessment\Application\Services\Oversight\OversightAccess;
use Modules\Assessment\Domain\Models\AssessmentCycle;
use Modules\Assessment\Domain\Models\AssessmentForm;
use Modules\Assessment\Domain\Models\AssessmentInstitutionSubmission;
use Modules\Assessment\Domain\Models\AssessmentRecord;
use Modules\Assessment\Domain\Models\AssessmentResponse;
use Modules\Assessment\Domain\Models\AssessmentResponseEvidence;
use Modules\Assessment\Domain\Models\AssessmentType;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Assessment go-live review fixes (2026-12-06)
|--------------------------------------------------------------------------
| Refused submissions keep the saved draft, city-finalized results stay
| frozen, reviewers are found beyond the first 50 permission holders,
| conflicts reach the people who must act, the legacy submit keeps draft
| comments, evidence removal is audited, and every server message exists
| in Amharic.
*/

function fixUser(array $permissions, ?Organization $scope = null, ?Employee $employee = null, bool $global = false): User
{
    $role = Role::findOrCreate('FIX '.Str::random(8), 'web');
    if ($global) {
        DB::table('roles')->where('id', $role->id)->update(['scope_type' => 'global']);
    }
    foreach ($permissions as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(['status' => 'active', 'employee_id' => $employee?->id]);
    $user->assignRole($role);
    if ($scope !== null) {
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $scope->id, 'scope_type' => 'self', 'is_active' => true]);
    }
    app(OrganizationScopeService::class)->clearCache();
    app(OversightAccess::class)->forget();

    return $user->fresh();
}

function fixEmployee(string $number, Organization $org, OrganizationUnit $unit, Position $position): Employee
{
    $employee = Employee::query()->create(['employee_number' => $number, 'first_name' => $number, 'last_name' => 'F', 'full_name' => "{$number} F", 'status' => 'active', 'gender' => 'female']);
    $assignment = EmployeeAssignment::query()->create(['employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => $unit->id, 'position_id' => $position->id,
        'assignment_status' => 'active', 'effective_from' => '2025-01-01', 'is_current' => true]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee;
}

/**
 * One institution, a published peer form (first criterion: comment and
 * evidence optional), an active cycle with finalized eligibility, and one
 * assessment of $subject rated by $peer.
 *
 * @return array<string, mixed>
 */
function fixScenario($test, int $otherFinalizers = 0): array
{
    Carbon::setTestNow('2026-07-10 09:00:00');
    Storage::fake('local');
    $type = OrganizationType::query()->create(['code' => 'FIX-T', 'name_en' => 'Bureau']);
    $org = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'FIX-ORG', 'name_en' => 'Fix Bureau', 'status' => 'active']);
    $other = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'FIX-OTHER', 'name_en' => 'Other Bureau', 'status' => 'active']);
    $unit = OrganizationUnit::query()->create(['organization_id' => $org->id, 'code' => 'FIX-U', 'name_en' => 'HR', 'unit_type' => 'directorate', 'status' => 'active']);
    $position = Position::query()->create(['organization_id' => $org->id, 'organization_unit_id' => $unit->id, 'job_position_code' => 'FIX-P', 'title_en' => 'Officer', 'is_active' => true]);
    $subject = fixEmployee('F-1', $org, $unit, $position);
    $peerEmployee = fixEmployee('F-2', $org, $unit, $position);
    $behavioural = AssessmentType::query()->where('code', 'BEHAVIORAL_COMPETENCY')->firstOrFail();

    // Finalize-permission holders of another institution, created first so they come first by id.
    for ($i = 0; $i < $otherFinalizers; $i++) {
        fixUser(['assessments.finalize'], $other);
    }
    $city = fixUser([
        'assessment_forms.view', 'assessment_forms.create', 'assessment_forms.edit_draft', 'assessment_forms.publish',
        'assessment_oversight.view_dashboard', 'assessment_oversight.view_institutions', 'assessment_oversight.manage_cycles', 'assessment_oversight.manage_policies',
        'assessment_submissions.review', 'assessment_submissions.verify', 'assessment_submissions.finalize',
    ], global: true);
    $reviewer = fixUser(['assessment_forms.view', 'assessments.review', 'assessments.return_for_correction', 'assessments.finalize', 'assessment_submissions.review', 'assessment_submissions.verify', 'assessment_assignments.reassign'], $org);
    $institution = fixUser(['assessment_oversight.view_dashboard', 'assessment_oversight.view_institutions', 'assessment_submissions.submit'], $org);
    $peer = fixUser(['assessments.view_assigned', 'assessments.complete_assigned', 'assessments.submit'], null, $peerEmployee);

    $test->actingAs($city)->post(route('assessment-forms.store'), ['code' => 'FIX-PEER', 'name_en' => 'Peer behaviour', 'assessment_type_id' => $behavioural->id])->assertSessionHasNoErrors();
    $form = AssessmentForm::query()->where('code', 'FIX-PEER')->firstOrFail();
    $options = [['description_en' => 'Always', 'score' => 3], ['description_en' => 'Rarely', 'score' => 1]];
    $test->actingAs($city)->put(route('assessment-forms.versions.save', $form->draftVersion()), [
        'name_en' => 'Peer behaviour', 'scoring_method' => 'percent_of_max', 'max_total_score' => 6, 'acknowledgement_required' => false, 'review_required' => true,
        'sections' => [['title_en' => 'Teamwork', 'max_score' => 6, 'is_required' => true, 'criteria' => [
            ['title_en' => 'Shares knowledge', 'title_am' => 'ዕውቀት ያካፍላል', 'comment_mode' => 'optional', 'evidence_mode' => 'optional', 'is_required' => true, 'options' => $options],
            ['title_en' => 'Supports colleagues', 'comment_mode' => 'optional', 'evidence_mode' => 'disabled', 'is_required' => true, 'options' => $options],
        ]]],
        'target_rules' => [['target_type' => 'everyone', 'effect' => 'include']],
        'evaluators' => [['evaluator_type' => 'peer', 'required_count' => 1, 'selection_method' => 'admin_selected', 'is_anonymous' => true, 'requires_review' => true]],
    ])->assertSessionHasNoErrors();
    $test->actingAs($city)->post(route('assessment-forms.versions.publish', $form->draftVersion()))->assertSessionHasNoErrors();

    $test->actingAs($city)->post(route('assessment-oversight.cycles.store'), [
        'code' => 'FIX-2026', 'name_en' => '2026 first half', 'assessment_type_id' => $behavioural->id,
        'period_start' => '2026-01-01', 'period_end' => '2026-06-30', 'reference_date' => '2026-06-30', 'submission_deadline' => '2026-07-31', 'population_rule' => 'all_assigned',
    ])->assertSessionHasNoErrors();
    $cycle = AssessmentCycle::query()->where('code', 'FIX-2026')->firstOrFail();
    $test->actingAs($city)->post(route('assessment-oversight.cycles.organizations.store', $cycle), ['organization_ids' => [$org->id]])->assertSessionHasNoErrors();
    $test->actingAs($city)->post(route('assessment-oversight.cycles.status', $cycle), ['status' => 'active'])->assertSessionHasNoErrors();
    $test->actingAs($city)->post(route('assessment-oversight.cycles.eligibility.snapshot', $cycle))->assertSessionHasNoErrors();
    $test->actingAs($city)->post(route('assessment-oversight.cycles.eligibility.finalize', $cycle))->assertSessionHasNoErrors();

    $test->actingAs($city)->post(route('assessment-records.store'), [
        'employee_id' => $subject->id, 'form_id' => $form->id, 'period_start' => '2026-01-01', 'period_end' => '2026-06-30',
        'reviewer_id' => $reviewer->id, 'evaluator_ids' => [$peer->id],
    ])->assertSessionHasNoErrors();
    $record = AssessmentRecord::query()->where('employee_id', $subject->id)->firstOrFail();
    $record->load('version.sections.criteria.options');
    $criteria = $record->version->sections->flatMap->criteria->values();
    $answers = $criteria->mapWithKeys(fn ($c) => [$c->id => $c->options->sortByDesc('score')->first()->id])->all();
    $response = AssessmentResponse::query()->where('assessment_record_id', $record->id)->where('evaluator_id', $peer->id)->firstOrFail();

    return compact('org', 'unit', 'position', 'subject', 'peerEmployee', 'city', 'reviewer', 'institution', 'peer', 'form', 'cycle', 'record', 'criteria', 'answers', 'response');
}

afterEach(fn () => Carbon::setTestNow());

test('a refused submission keeps the saved draft and hands back the new lock version', function (): void {
    $s = fixScenario($this);
    $first = $s['criteria'][0]->id;
    // Only one of two required answers: the server saves the draft, then refuses the submission.
    $this->actingAs($s['peer'])->post(route('assessment-workspace.submit', $s['response']), ['answers' => [$first => $s['answers'][$first]], 'comments' => [], 'lock_version' => 0])
        ->assertSessionHasErrors('answers.'.$s['criteria'][1]->id);
    $response = $s['response']->fresh();
    expect($response->status)->toBe('in_progress')->and($response->lock_version)->toBe(1);
    // The page served after the redirect carries that lock version, so the next save is accepted.
    $this->actingAs($s['peer'])->get(route('assessment-workspace.show', $response))
        ->assertInertia(fn ($p) => $p->where('response.lock_version', 1));
    $this->actingAs($s['peer'])->postJson(route('assessment-workspace.draft', $response), ['answers' => $s['answers'], 'comments' => [], 'lock_version' => 1])
        ->assertOk()->assertJson(['lock_version' => 2]);
});

test('required-answer messages name the criterion in Amharic for an Amharic reader', function (): void {
    $s = fixScenario($this);
    $second = $s['criteria'][1]->id;
    $this->actingAs($s['peer'])->withHeader('X-Locale', 'am')->post(route('assessment-workspace.submit', $s['response']), ['answers' => [$second => $s['answers'][$second]], 'comments' => [], 'lock_version' => 0])
        ->assertSessionHasErrors(['answers.'.$s['criteria'][0]->id]);
    expect(session('errors')->first('answers.'.$s['criteria'][0]->id))->toContain('ዕውቀት ያካፍላል');
});

test('the reviewer is notified even when more than fifty other users hold the finalize permission', function (): void {
    $s = fixScenario($this, otherFinalizers: 55);
    $this->actingAs($s['peer'])->post(route('assessment-workspace.submit', $s['response']), ['answers' => $s['answers'], 'comments' => [], 'lock_version' => 0])->assertSessionHasNoErrors();
    expect($s['reviewer']->fresh()->notifications->filter(fn ($n) => ($n->data['kind'] ?? null) === 'assessment_review_pending')->count())->toBe(1);
});

test('results the city finalized cannot be reopened', function (): void {
    $s = fixScenario($this);
    $this->actingAs($s['peer'])->post(route('assessment-workspace.submit', $s['response']), ['answers' => $s['answers'], 'comments' => [], 'lock_version' => 0])->assertSessionHasNoErrors();
    $this->actingAs($s['reviewer'])->post(route('assessment-reviews.finalize', $s['record']))->assertSessionHasNoErrors();
    expect($s['record']->fresh()->status)->toBe('reviewed');

    // Before the city finalizes, a reopen is still possible (and is put back).
    $this->actingAs($s['reviewer'])->post(route('assessment-reviews.reopen', $s['record']), ['reason' => 'Typo in rating'])->assertSessionHasNoErrors();
    $this->actingAs($s['reviewer'])->post(route('assessment-reviews.finalize', $s['record']))->assertSessionHasNoErrors();

    // The second eligible employee is accounted for (assigned, then reported unassessed) so the institution can sign off.
    $subjectUser = fixUser(['assessments.view_assigned', 'assessments.complete_assigned', 'assessments.submit'], null, $s['subject']);
    $this->actingAs($s['city'])->post(route('assessment-records.store'), [
        'employee_id' => $s['peerEmployee']->id, 'form_id' => $s['form']->id, 'period_start' => '2026-01-01', 'period_end' => '2026-06-30',
        'reviewer_id' => $s['reviewer']->id, 'evaluator_ids' => [$subjectUser->id],
    ])->assertSessionHasNoErrors();
    $second = AssessmentRecord::query()->where('employee_id', $s['peerEmployee']->id)->firstOrFail();
    $this->actingAs($s['city'])->post(route('assessment-records.unassessed', $second), ['reason' => 'illness', 'note' => 'Leave'])->assertSessionHasNoErrors();

    $this->actingAs($s['institution'])->post(route('assessment-oversight.submissions.store', $s['cycle']), ['organization_id' => $s['org']->id])->assertSessionHasNoErrors();
    $submission = AssessmentInstitutionSubmission::query()->firstOrFail();
    $this->actingAs($s['city'])->post(route('assessment-oversight.submissions.move', [$submission, 'verify']))->assertSessionHasNoErrors();
    // A second city officer finalizes: the verifier may not also finalize.
    $finalizer = fixUser(['assessment_oversight.view_dashboard', 'assessment_submissions.review', 'assessment_submissions.finalize'], global: true);
    $this->actingAs($finalizer)->post(route('assessment-oversight.submissions.move', [$submission, 'finalize']))->assertSessionHasNoErrors();

    expect($submission->fresh()->status)->toBe('finalized');
    $this->actingAs($s['reviewer'])->post(route('assessment-reviews.reopen', $s['record']), ['reason' => 'Late change'])
        ->assertRedirect()->assertSessionHasErrors(['record' => __('assessments.messages.results_locked_city')]);
    expect($s['record']->fresh()->status)->toBe('reviewed');
});

test('a closed cycle cannot send a submitted evaluation back for correction', function (): void {
    $s = fixScenario($this);
    $this->actingAs($s['peer'])->post(route('assessment-workspace.submit', $s['response']), ['answers' => $s['answers'], 'comments' => [], 'lock_version' => 0])->assertSessionHasNoErrors();
    $s['cycle']->update(['status' => 'closed']);
    $this->actingAs($s['reviewer'])->post(route('assessment-reviews.responses.return', $s['response']), ['reason' => 'Please check'])
        ->assertSessionHasErrors(['record' => __('assessments.messages.results_locked_closed')]);
    expect($s['response']->fresh()->status)->toBe('submitted');
});

test('a declared conflict reaches those who can reassign, and a rejection reaches the evaluator', function (): void {
    $s = fixScenario($this);
    $this->actingAs($s['peer'])->post(route('assessment-workspace.conflict', $s['response']), ['reason' => 'She is my sister'])->assertSessionHasNoErrors();
    expect($s['reviewer']->fresh()->notifications->filter(fn ($n) => ($n->data['kind'] ?? null) === 'assessment_conflict_declared')->count())->toBe(1);

    $this->actingAs($s['reviewer'])->post(route('assessment-reviews.responses.reject-conflict', $s['response']), ['reason' => 'Not related'])->assertSessionHasNoErrors();
    expect($s['response']->fresh()->status)->toBe('not_started')
        ->and($s['peer']->fresh()->notifications->filter(fn ($n) => ($n->data['kind'] ?? null) === 'assessment_conflict_rejected')->count())->toBe(1);
});

test('the legacy records submit keeps the comments saved in the draft', function (): void {
    $s = fixScenario($this);
    $first = $s['criteria'][0]->id;
    $this->actingAs($s['peer'])->postJson(route('assessment-workspace.draft', $s['response']), ['answers' => [], 'comments' => [$first => 'Mentors new staff'], 'lock_version' => 0])->assertOk();
    $this->actingAs($s['peer'])->post(route('assessment-records.submit', $s['record']), ['answers' => $s['answers']])->assertSessionHasNoErrors();
    expect($s['response']->fresh()->status)->toBe('submitted')
        ->and($s['response']->items()->where('criterion_id', $first)->value('comment'))->toBe('Mentors new staff');
});

test('removing evidence deletes the row and the file and is audited', function (): void {
    $s = fixScenario($this);
    $first = $s['criteria'][0]->id;
    $this->actingAs($s['peer'])->post(route('assessment-workspace.evidence.store', $s['response']), ['criterion_id' => $first, 'file' => UploadedFile::fake()->create('proof.pdf', 20, 'application/pdf')])
        ->assertSessionHasNoErrors();
    $evidence = AssessmentResponseEvidence::query()->firstOrFail();
    Storage::disk('local')->assertExists($evidence->path);

    $this->actingAs($s['peer'])->delete(route('assessment-workspace.evidence.destroy', $evidence))->assertRedirect();
    expect(AssessmentResponseEvidence::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event_type', 'assessments.evidence_removed')->count())->toBe(1);
    Storage::disk('local')->assertMissing($evidence->path);
});

test('an unassessed period does not block a new overlapping period, and the exact period gets a clear message', function (): void {
    $s = fixScenario($this);
    $this->actingAs($s['city'])->post(route('assessment-records.unassessed', $s['record']), ['reason' => 'illness', 'note' => 'Leave'])->assertSessionHasNoErrors();
    $input = ['employee_id' => $s['subject']->id, 'form_id' => $s['form']->id, 'reviewer_id' => $s['reviewer']->id, 'evaluator_ids' => [$s['peer']->id]];

    $this->actingAs($s['city'])->post(route('assessment-records.store'), $input + ['period_start' => '2026-01-01', 'period_end' => '2026-06-30'])
        ->assertSessionHasErrors(['employee_id' => __('assessments.messages.period_record_exists', ['status' => __('assessments.messages.record_statuses.unassessed')])]);
    $this->actingAs($s['city'])->post(route('assessment-records.store'), $input + ['period_start' => '2026-03-01', 'period_end' => '2026-06-30'])
        ->assertSessionHasNoErrors();
});

test('every assessment server message exists in English and Amharic with the same placeholders', function (): void {
    foreach (['assessments' => ['messages', 'execution', 'oversight'], 'performance' => ['notifications']] as $file => $groups) {
        $en = require lang_path("en/{$file}.php");
        $am = require lang_path("am/{$file}.php");
        foreach ($groups as $group) {
            $flatEn = Arr::dot($en[$group]);
            $flatAm = Arr::dot($am[$group]);
            expect(array_keys($flatAm))->toEqualCanonicalizing(array_keys($flatEn));
            foreach ($flatEn as $key => $text) {
                preg_match_all('/:\w+/', (string) $text, $a);
                preg_match_all('/:\w+/', (string) $flatAm[$key], $b);
                expect($b[0])->toEqualCanonicalizing($a[0], "{$file}.{$group}.{$key}");
            }
        }
    }
});
