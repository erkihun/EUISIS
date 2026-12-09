<?php

declare(strict_types=1);

use App\Enums\AuditEventType;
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
use App\Support\Rbac\DefaultRoleMatrix;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\DailyWork\Contracts\Data\DailyActivityRoles;
use Modules\KnowledgeSharing\Application\Notifications\KnowledgeSharingNotification;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeSharingRoles;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeAttachment;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeCategory;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeReport;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeRevision;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Knowledge sharing (ADR 0068, Modules/KnowledgeSharing/README.md)
|--------------------------------------------------------------------------
|
| Employee A of the Civil Service Bureau writes; employee F of the Health
| Bureau reads. The reviewer and the administrator belong to the central
| institution. The one rule everything hangs on: nothing reaches a reader
| before the central reviewer approves it.
*/

/** @param array<int, string> $permissions */
function ksUser(string $role, array $permissions, ?string $email = null): User
{
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($permissions as $permission) {
        $roleModel->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(array_filter(['email' => $email, 'status' => 'active']));
    $user->assignRole($roleModel);
    $user->forgetCachedPermissions();

    return $user->fresh();
}

function ksEmployee(string $number, string $email, Organization $org, OrganizationUnit $unit, Position $position): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} Employee",
        'email' => $email, 'status' => 'active', 'gender' => 'male', 'service_start_date' => '2020-01-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => $unit->id, 'position_id' => $position->id,
        'assignment_status' => 'active', 'effective_from' => '2020-01-01', 'is_current' => true,
    ]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee->fresh();
}

/** @return array<string, mixed> */
function ksForm(array $overrides = []): array
{
    return [
        'shared_as' => 'individual',
        'title' => 'How to close a personnel file',
        'summary' => 'The steps an office follows when an employee leaves.',
        'body' => "First check that every document is in the file.\n\nThen record the reason and send the paper to the central archive.",
        'category_id' => test()->category->id,
        'language' => 'en',
        'intent' => 'submit',
        ...$overrides,
    ];
}

/** Writes knowledge as the given user and returns it. */
function ksShare(User $user, array $overrides = []): KnowledgeItem
{
    test()->actingAs($user)->post(route('knowledge-sharing.mine.store'), ksForm($overrides))->assertSessionHasNoErrors();

    return KnowledgeItem::query()->where('author_user_id', $user->id)->latest('created_at')->latest('id')->firstOrFail();
}

/** Writes, sends and has the central reviewer approve. */
function ksPublished(User $author, array $overrides = []): KnowledgeItem
{
    $item = ksShare($author, $overrides);
    test()->actingAs(test()->reviewer)->post(route('knowledge-sharing.review.approve', $item->latest_revision_id))->assertSessionHasNoErrors();

    return $item->fresh();
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-09 08:00:00', 'Africa/Addis_Ababa')->setTimezone(date_default_timezone_get()));
    Notification::fake();
    Storage::fake('local');

    $orgType = OrganizationType::query()->create(['code' => 'KS-TYPE', 'name_en' => 'Bureau']);
    $this->org = Organization::query()->create(['organization_type_id' => $orgType->id, 'code' => 'KS-ORG', 'name_en' => 'Civil Service Bureau', 'name_am' => 'ሲቪል ሰርቪስ ቢሮ', 'status' => 'active']);
    $this->otherOrg = Organization::query()->create(['organization_type_id' => $orgType->id, 'code' => 'KS-OTHER', 'name_en' => 'Health Bureau', 'status' => 'active']);
    $unit = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'KS-HR', 'name_en' => 'HR Directorate', 'unit_type' => 'directorate', 'status' => 'active']);
    $otherUnit = OrganizationUnit::query()->create(['organization_id' => $this->otherOrg->id, 'code' => 'KS-HB', 'name_en' => 'Health HR', 'unit_type' => 'directorate', 'status' => 'active']);
    $position = Position::query()->create(['organization_id' => $this->org->id, 'organization_unit_id' => $unit->id, 'job_position_code' => 'KS-P1', 'title_en' => 'Officer', 'is_active' => true]);
    $otherPosition = Position::query()->create(['organization_id' => $this->otherOrg->id, 'organization_unit_id' => $otherUnit->id, 'job_position_code' => 'KS-P2', 'title_en' => 'Clerk', 'is_active' => true]);

    ksEmployee('KS-A', 'a@ks.test', $this->org, $unit, $position);
    ksEmployee('KS-F', 'f@ks.test', $this->otherOrg, $otherUnit, $otherPosition);
    ksEmployee('KS-H', 'head@ks.test', $this->org, $unit, $position);

    $this->author = ksUser(DailyActivityRoles::EMPLOYEE_ROLE, KnowledgeSharingRoles::EMPLOYEE_PERMISSIONS, 'a@ks.test');
    $this->reader = ksUser(DailyActivityRoles::EMPLOYEE_ROLE, KnowledgeSharingRoles::EMPLOYEE_PERMISSIONS, 'f@ks.test');
    // The head of the Civil Service Bureau may also speak for it.
    $this->head = ksUser('KS Institution Head', KnowledgeSharingRoles::ORGANIZATIONAL_ADMIN_PERMISSIONS, 'head@ks.test');
    UserOrganizationScope::query()->create(['user_id' => $this->head->id, 'organization_id' => $this->org->id, 'scope_type' => 'self', 'is_active' => true]);

    $this->reviewer = ksUser(KnowledgeSharingRoles::REVIEWER_ROLE, KnowledgeSharingRoles::REVIEWER_PERMISSIONS);
    $this->otherReviewer = ksUser(KnowledgeSharingRoles::REVIEWER_ROLE, KnowledgeSharingRoles::REVIEWER_PERMISSIONS);
    $this->admin = ksUser(KnowledgeSharingRoles::ADMINISTRATOR_ROLE, KnowledgeSharingRoles::ADMINISTRATOR_PERMISSIONS);

    $this->category = KnowledgeCategory::query()->where('is_active', true)->orderBy('sort_order')->firstOrFail();
    app(OrganizationScopeService::class)->clearCache();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

// ── Nothing is shown before the central institution approves it ──────────────

test('a draft and a version in review are seen by no reader; approval publishes exactly what was sent', function (): void {
    $draft = ksShare($this->author, ['intent' => 'draft']);
    expect($draft->latestRevision->status)->toBe(KnowledgeStatus::Draft)->and($draft->isVisible())->toBeFalse()
        ->and($draft->organization_id)->toBe($this->org->id)->and($draft->reference_number)->toStartWith('KS-');
    Notification::assertNothingSent();

    // Sent for review: still invisible, and the reviewers are told.
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.update', $draft), ksForm(['shared_as' => null]))->assertSessionHasNoErrors();
    $revision = $draft->fresh()->latestRevision;
    expect($revision->status)->toBe(KnowledgeStatus::Submitted)->and($revision->number)->toBe(1)
        ->and($revision->due_at->toDateString())->toBe($revision->submitted_at->copy()->addDays(5)->toDateString());
    Notification::assertSentTo($this->reviewer, KnowledgeSharingNotification::class, fn ($notice) => $notice->kind === 'submitted');

    $this->actingAs($this->reader)->get(route('knowledge-sharing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('modules/knowledge-sharing/Library', false)->where('knowledgeItems.total', 0));
    $this->actingAs($this->reader)->get(route('knowledge-sharing.show', $draft))->assertNotFound();
    // The author cannot change what waits.
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.update', $draft), ksForm(['title' => 'Changed while waiting']))->assertSessionHasErrors('title');

    $this->actingAs($this->reviewer)->get(route('knowledge-sharing.review.show', $revision))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('modules/knowledge-sharing/ReviewShow', false)->where('knowledgeCan.decide', true));
    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.approve', $revision))->assertSessionHasNoErrors();

    $item = $draft->fresh();
    expect($item->isVisible())->toBeTrue()->and($item->published_revision_id)->toBe($revision->id)
        ->and($item->title)->toBe('How to close a personnel file')->and($item->first_published_at)->not->toBeNull()
        ->and($revision->fresh()->status)->toBe(KnowledgeStatus::Published)->and((int) $revision->fresh()->reviewed_by)->toBe($this->reviewer->id);
    Notification::assertSentTo($this->author, KnowledgeSharingNotification::class, fn ($notice) => $notice->kind === 'published');
    expect(AuditLog::query()->where('event_type', AuditEventType::KnowledgeApproved->value)->count())->toBe(1);

    // A reader of another institution now finds and reads it: published knowledge is city-wide.
    $this->actingAs($this->reader)->get(route('knowledge-sharing.index', ['search' => 'central archive']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeItems.total', 1)->where('knowledgeItems.data.0.reference_number', $item->reference_number));
    $this->actingAs($this->reader)->get(route('knowledge-sharing.show', $item))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('modules/knowledge-sharing/Show', false)
            ->where('knowledgeState.visible', true)->where('knowledgeCan.mark', true)->where('knowledgeCan.edit', false)->where('knowledgeCan.remove', false));
    // One reading per sign-in.
    $this->actingAs($this->reader)->get(route('knowledge-sharing.show', $item));
    expect($item->fresh()->view_count)->toBe(1);
});

test('the text is kept as plain text and tags are dropped', function (): void {
    $item = ksShare($this->author, ['body' => "<script>alert('x')</script>Line one of the knowledge.\r\n\r\n<b>Line two</b> of it.   \n"]);

    expect($item->latestRevision->body)->toBe("alert('x')Line one of the knowledge.\n\nLine two of it.");
});

test('the form refuses what is incomplete', function (): void {
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.store'), ksForm(['title' => '', 'body' => 'short', 'category_id' => null, 'language' => 'fr']))
        ->assertSessionHasErrors(['title', 'body', 'category_id', 'language']);
    // A switched-off category cannot be chosen.
    $off = KnowledgeCategory::query()->create(['name_am' => 'የተዘጋ', 'name_en' => 'Closed', 'sort_order' => 900, 'is_active' => false]);
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.store'), ksForm(['category_id' => $off->id]))->assertSessionHasErrors('category_id');

    expect(KnowledgeItem::query()->count())->toBe(0);
});

// ── Review ──────────────────────────────────────────────────────────────────

test('nobody reviews their own knowledge, and only the central institution reviews', function (): void {
    $item = ksShare($this->reviewer);
    $revision = $item->latestRevision;

    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.approve', $revision))->assertForbidden();
    $this->actingAs($this->reviewer)->get(route('knowledge-sharing.review.show', $revision))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeCan.decide', false)->where('knowledgeReviewState.is_own', true));
    // The author is not told about their own submission as a reviewer; the other reviewer is.
    Notification::assertNotSentTo($this->reviewer, KnowledgeSharingNotification::class);
    Notification::assertSentTo($this->otherReviewer, KnowledgeSharingNotification::class);

    // An ordinary employee and an institution head have no part in review.
    foreach ([$this->author, $this->head] as $outsider) {
        $this->actingAs($outsider)->get(route('knowledge-sharing.review.index'))->assertForbidden();
        $this->actingAs($outsider)->post(route('knowledge-sharing.review.approve', $revision))->assertForbidden();
    }
    expect($item->fresh()->isVisible())->toBeFalse();

    $this->actingAs($this->otherReviewer)->post(route('knowledge-sharing.review.approve', $revision))->assertSessionHasNoErrors();
    expect($item->fresh()->isVisible())->toBeTrue();
    // A decided version cannot be decided again.
    $this->actingAs($this->otherReviewer)->post(route('knowledge-sharing.review.reject', $revision), ['comment' => 'Too late to refuse'])->assertSessionHasErrors('status');
});

test('sending back and refusing need a reason; the author corrects what was sent back', function (): void {
    $item = ksShare($this->author);
    $revision = $item->latestRevision;

    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.return', $revision), ['comment' => ''])->assertSessionHasErrors('comment');
    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.return', $revision), ['comment' => 'Name the directive this is based on.'])->assertSessionHasNoErrors();
    expect($revision->fresh()->status)->toBe(KnowledgeStatus::Returned)->and($revision->fresh()->review_comment)->toBe('Name the directive this is based on.');
    Notification::assertSentTo($this->author, KnowledgeSharingNotification::class, fn ($notice) => $notice->kind === 'returned');

    // The same version is corrected and sent again; it does not become a new one.
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.update', $item), ksForm(['body' => 'Based on the personnel files directive: check every document, record the reason, send the paper.']))
        ->assertSessionHasNoErrors();
    expect($item->fresh()->latest_revision_id)->toBe($revision->id)->and($revision->fresh()->status)->toBe(KnowledgeStatus::Submitted)
        ->and($revision->fresh()->review_comment)->toBeNull()->and(KnowledgeRevision::query()->where('item_id', $item->id)->count())->toBe(1);

    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.reject', $revision), ['comment' => 'no'])->assertSessionHasErrors('comment');
    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.reject', $revision), ['comment' => 'This repeats what is already published.'])->assertSessionHasNoErrors();
    expect($revision->fresh()->status)->toBe(KnowledgeStatus::Rejected)->and($item->fresh()->isVisible())->toBeFalse();
    Notification::assertSentTo($this->author, KnowledgeSharingNotification::class, fn ($notice) => $notice->kind === 'rejected');
});

test('the author takes back what waits and discards what was never published', function (): void {
    $item = ksShare($this->author, ['files' => [UploadedFile::fake()->create('guide.pdf', 60, 'application/pdf')]]);
    $path = KnowledgeAttachment::query()->firstOrFail()->path;
    Storage::disk('local')->assertExists($path);

    // Waiting: it cannot be discarded, and another employee cannot touch it at all.
    $this->actingAs($this->author)->delete(route('knowledge-sharing.mine.destroy', $item))->assertSessionHasErrors('status');
    $this->actingAs($this->reader)->post(route('knowledge-sharing.mine.withdraw', $item))->assertNotFound();
    $this->actingAs($this->reader)->get(route('knowledge-sharing.mine.edit', $item))->assertNotFound();

    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.withdraw', $item))->assertSessionHasNoErrors();
    expect($item->fresh()->latestRevision->status)->toBe(KnowledgeStatus::Draft);
    // It no longer waits, so the reviewer cannot approve it.
    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.approve', $item->latest_revision_id))->assertSessionHasErrors('status');
    $this->actingAs($this->reviewer)->get(route('knowledge-sharing.review.show', $item->latest_revision_id))->assertNotFound();

    $this->actingAs($this->author)->delete(route('knowledge-sharing.mine.destroy', $item))->assertSessionHasNoErrors();
    expect(KnowledgeItem::query()->count())->toBe(0)->and(KnowledgeAttachment::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($path);
});

// ── A change to published knowledge ─────────────────────────────────────────

test('a change to published knowledge is a new version; readers keep the published one until it is approved', function (): void {
    $item = ksPublished($this->author, ['files' => [UploadedFile::fake()->create('steps.pdf', 60, 'application/pdf'), UploadedFile::fake()->create('form.docx', 40)]]);
    $first = $item->publishedRevision;
    [$kept, $dropped] = $first->attachments->all();

    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.update', $item), ksForm([
        'shared_as' => null, 'title' => 'How to close a personnel file (2019 directive)',
        'body' => 'The 2019 directive changed the order: record the reason first, then check every document and send the paper.',
        'keep' => [$kept->id], 'files' => [UploadedFile::fake()->create('directive.pdf', 90, 'application/pdf')],
    ]))->assertSessionHasNoErrors();

    $item->refresh();
    $second = $item->latestRevision;
    expect($second->id)->not->toBe($first->id)->and($second->number)->toBe(2)->and($second->status)->toBe(KnowledgeStatus::Submitted)
        // Readers still get the first version, word for word.
        ->and($item->published_revision_id)->toBe($first->id)->and($item->title)->toBe('How to close a personnel file')
        ->and($first->fresh()->attachments)->toHaveCount(2)
        ->and($second->attachments->pluck('original_name')->all())->toBe(['steps.pdf', 'directive.pdf']);
    $this->actingAs($this->reader)->get(route('knowledge-sharing.show', $item))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeRevision.id', $first->id)->where('knowledgeRevision.title', 'How to close a personnel file'));
    // The new version's file is not a reader's to download yet; the published ones are.
    $new = $second->attachments->firstWhere('original_name', 'directive.pdf');
    $this->actingAs($this->reader)->get(route('knowledge-sharing.attachment', $new))->assertNotFound();
    $this->actingAs($this->reader)->get(route('knowledge-sharing.attachment', $dropped))->assertOk();
    $this->actingAs($this->reviewer)->get(route('knowledge-sharing.attachment', $new))->assertOk();

    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.approve', $second))->assertSessionHasNoErrors();
    $item->refresh();
    expect($item->published_revision_id)->toBe($second->id)->and($item->title)->toBe('How to close a personnel file (2019 directive)')
        ->and($first->fresh()->status)->toBe(KnowledgeStatus::Superseded)->and($item->first_published_at->equalTo($item->published_at))->toBeTrue();
    $this->actingAs($this->reader)->get(route('knowledge-sharing.attachment', $new))->assertOk();
    // The file the author dropped belongs to history only.
    $this->actingAs($this->reader)->get(route('knowledge-sharing.attachment', $dropped))->assertNotFound();
});

test('an unfinished new version can be discarded without touching what is published', function (): void {
    $item = ksPublished($this->author);
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.update', $item), ksForm(['shared_as' => null, 'intent' => 'draft', 'title' => 'A second thought about it']))->assertSessionHasNoErrors();
    expect(KnowledgeRevision::query()->where('item_id', $item->id)->count())->toBe(2);

    $this->actingAs($this->author)->delete(route('knowledge-sharing.mine.destroy', $item))->assertSessionHasNoErrors();

    $item->refresh();
    expect($item->isVisible())->toBeTrue()->and($item->latest_revision_id)->toBe($item->published_revision_id)
        ->and(KnowledgeRevision::query()->where('item_id', $item->id)->count())->toBe(1);
    // What is published cannot be discarded by its author.
    $this->actingAs($this->author)->delete(route('knowledge-sharing.mine.destroy', $item))->assertSessionHasErrors('status');
    expect(KnowledgeItem::query()->whereKey($item->id)->exists())->toBeTrue();
});

// ── In the name of an institution ───────────────────────────────────────────

test('only a person allowed to speak for the institution shares in its name', function (): void {
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.store'), ksForm(['shared_as' => 'institution']))->assertSessionHasErrors('shared_as');
    expect(KnowledgeItem::query()->count())->toBe(0);

    $item = ksShare($this->head, ['shared_as' => 'institution']);
    expect($item->shared_as)->toBe('institution')->and($item->organization_id)->toBe($this->org->id)
        // An institution's knowledge is reviewed by the central institution like any other.
        ->and($item->isVisible())->toBeFalse();

    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.review.approve', $item->latest_revision_id))->assertSessionHasNoErrors();
    $this->actingAs($this->reader)->get(route('knowledge-sharing.index', ['shared_as' => 'institution']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeItems.total', 1)->where('knowledgeItems.data.0.organization.name_en', 'Civil Service Bureau'));
});

// ── Readers: marks and reports; the central institution: take down and put back ──

test('a reader marks what helped once; the author cannot mark their own', function (): void {
    $item = ksPublished($this->author);

    $this->actingAs($this->reader)->post(route('knowledge-sharing.helpful', $item))->assertSessionHasNoErrors();
    expect($item->fresh()->helpful_count)->toBe(1);
    $this->actingAs($this->head)->post(route('knowledge-sharing.helpful', $item));
    expect($item->fresh()->helpful_count)->toBe(2);
    // A second press takes the mark off.
    $this->actingAs($this->reader)->post(route('knowledge-sharing.helpful', $item));
    expect($item->fresh()->helpful_count)->toBe(1);
    $this->actingAs($this->author)->post(route('knowledge-sharing.helpful', $item))->assertSessionHasErrors('helpful');
    expect($item->fresh()->helpful_count)->toBe(1);
});

test('a report reaches the central administrator, who keeps the knowledge or takes it down', function (): void {
    $item = ksPublished($this->author);
    $other = ksPublished($this->author, ['title' => 'How to register an incoming letter']);

    $this->actingAs($this->reader)->post(route('knowledge-sharing.report', $item), ['reason' => 'x'])->assertSessionHasErrors('reason');
    $this->actingAs($this->reader)->post(route('knowledge-sharing.report', $item), ['reason' => 'Step two names a form that was replaced.'])->assertSessionHasNoErrors();
    $this->actingAs($this->reader)->post(route('knowledge-sharing.report', $item), ['reason' => 'Reporting the same thing again.'])->assertSessionHasErrors('reason');
    $this->actingAs($this->reader)->post(route('knowledge-sharing.report', $other), ['reason' => 'This one names a person by mistake.'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->admin, KnowledgeSharingNotification::class, fn ($notice) => $notice->kind === 'reported');

    // A reviewer without the manage permission neither sees nor answers reports.
    $report = KnowledgeReport::query()->where('item_id', $item->id)->firstOrFail();
    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.reports.resolve', $report), ['resolution' => 'kept', 'note' => 'The form is still in use.'])->assertForbidden();
    $this->actingAs($this->admin)->get(route('knowledge-sharing.review.index', ['tab' => 'reports']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeTab', 'reports')->where('knowledgeCounts.reports', 2));

    $this->actingAs($this->admin)->post(route('knowledge-sharing.reports.resolve', $report), ['resolution' => 'kept', 'note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($this->admin)->post(route('knowledge-sharing.reports.resolve', $report), ['resolution' => 'kept', 'note' => 'The form is still in use.'])->assertSessionHasNoErrors();
    expect($report->fresh())->status->toBe('resolved')->resolution->toBe('kept')->and($item->fresh()->isVisible())->toBeTrue();

    $second = KnowledgeReport::query()->where('item_id', $other->id)->firstOrFail();
    $this->actingAs($this->admin)->post(route('knowledge-sharing.reports.resolve', $second), ['resolution' => 'removed', 'note' => 'It names a private person.'])->assertSessionHasNoErrors();
    expect($second->fresh())->status->toBe('resolved')->resolution->toBe('removed')
        ->and($other->fresh()->isVisible())->toBeFalse()->and($other->fresh()->removal_reason)->toBe('It names a private person.');
    Notification::assertSentTo($this->author, KnowledgeSharingNotification::class, fn ($notice) => $notice->kind === 'removed');
});

test('knowledge that is taken down disappears from readers and can be put back', function (): void {
    $item = ksPublished($this->author);

    $this->actingAs($this->reviewer)->post(route('knowledge-sharing.remove', $item), ['reason' => 'A reviewer is not an administrator.'])->assertForbidden();
    $this->actingAs($this->admin)->post(route('knowledge-sharing.remove', $item), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post(route('knowledge-sharing.remove', $item), ['reason' => 'The directive it explains was repealed.'])->assertSessionHasNoErrors();

    expect($item->fresh()->isVisible())->toBeFalse()->and((int) $item->fresh()->removed_by)->toBe($this->admin->id);
    $this->actingAs($this->reader)->get(route('knowledge-sharing.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeItems.total', 0));
    $this->actingAs($this->reader)->get(route('knowledge-sharing.show', $item))->assertNotFound();
    $this->actingAs($this->reader)->post(route('knowledge-sharing.helpful', $item))->assertNotFound();
    // The author still opens it and reads why.
    $this->actingAs($this->author)->get(route('knowledge-sharing.show', $item))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeState.visible', false)->where('knowledgeItem.removal_reason', 'The directive it explains was repealed.'));
    $this->actingAs($this->admin)->post(route('knowledge-sharing.remove', $item), ['reason' => 'Taking it down a second time.'])->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)->post(route('knowledge-sharing.restore', $item))->assertSessionHasNoErrors();
    expect($item->fresh()->isVisible())->toBeTrue()->and($item->fresh()->removal_reason)->toBeNull();
    $this->actingAs($this->reader)->get(route('knowledge-sharing.show', $item))->assertOk();
    expect(AuditLog::query()->whereIn('event_type', [AuditEventType::KnowledgeRemoved->value, AuditEventType::KnowledgeRestored->value])->count())->toBe(2);
});

// ── Settings, reminders, the switch ─────────────────────────────────────────

test('the central administrator keeps the review time limit and the categories', function (): void {
    $this->actingAs($this->reviewer)->get(route('knowledge-sharing.settings'))->assertForbidden();
    $this->actingAs($this->admin)->put(route('knowledge-sharing.settings.update'), ['review_days' => 0])->assertSessionHasErrors('review_days');
    $this->actingAs($this->admin)->put(route('knowledge-sharing.settings.update'), ['review_days' => 3])->assertSessionHasNoErrors();

    $item = ksShare($this->author);
    $revision = $item->latestRevision;
    expect($revision->due_at->toDateString())->toBe($revision->submitted_at->copy()->addDays(3)->toDateString());

    $this->actingAs($this->admin)->post(route('knowledge-sharing.settings.categories.store'), ['name_am' => 'የአገልግሎት አሰጣጥ', 'name_en' => 'Service delivery', 'sort_order' => 80, 'is_active' => true])
        ->assertSessionHasNoErrors();
    $category = KnowledgeCategory::query()->where('name_en', 'Service delivery')->firstOrFail();
    $this->actingAs($this->admin)->put(route('knowledge-sharing.settings.categories.update', $category), ['name_am' => 'የአገልግሎት አሰጣጥ', 'name_en' => 'Service delivery', 'sort_order' => 80, 'is_active' => false])
        ->assertSessionHasNoErrors();
    expect($category->fresh()->is_active)->toBeFalse();
});

test('reviewers are reminded only when something has waited past the time limit', function (): void {
    ksShare($this->author);
    Notification::fake();

    $this->artisan('knowledge-sharing:remind-reviewers')->assertSuccessful();
    Notification::assertNothingSent();

    Carbon::setTestNow(now()->addDays(6));
    $this->artisan('knowledge-sharing:remind-reviewers')->assertSuccessful();
    Notification::assertSentTo($this->reviewer, KnowledgeSharingNotification::class, fn ($notice) => $notice->kind === 'overdue' && $notice->count === 1);
    Notification::assertNotSentTo($this->author, KnowledgeSharingNotification::class);

    $this->actingAs($this->reviewer)->get(route('knowledge-sharing.review.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('knowledgeCounts.waiting', 1)->where('knowledgeCounts.overdue', 1)->where('knowledgeRows.data.0.overdue', true));
});

test('switched off, every page of the module is gone', function (): void {
    config(['features.knowledge_sharing' => false]);

    $this->actingAs($this->reader)->get(route('knowledge-sharing.index'))->assertNotFound();
    $this->actingAs($this->author)->post(route('knowledge-sharing.mine.store'), ksForm())->assertNotFound();
    $this->actingAs($this->reviewer)->get(route('knowledge-sharing.review.index'))->assertNotFound();
});

test('the default roles carry the knowledge-sharing permissions the ADR names', function (): void {
    $roles = DefaultRoleMatrix::roles();

    expect($roles[DailyActivityRoles::EMPLOYEE_ROLE]['permissions'])->toContain('knowledge_sharing.view', 'knowledge_sharing.share')
        ->not->toContain('knowledge_sharing.review', 'knowledge_sharing.share_for_institution')
        ->and($roles['Organizational Admin']['permissions'])->toContain('knowledge_sharing.share_for_institution')->not->toContain('knowledge_sharing.review')
        ->and($roles[KnowledgeSharingRoles::REVIEWER_ROLE]['permissions'])->toContain('knowledge_sharing.review')->not->toContain('knowledge_sharing.manage')
        ->and($roles[KnowledgeSharingRoles::ADMINISTRATOR_ROLE]['permissions'])->toContain('knowledge_sharing.review', 'knowledge_sharing.manage')
        ->and($roles[KnowledgeSharingRoles::REVIEWER_ROLE]['scope'])->toBe(DefaultRoleMatrix::SCOPE_GLOBAL);
});
