<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Enums\OrganizationScopeType;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\HierarchyVersion;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\User;
use App\Models\UserOrganizationScope;
use Inertia\Testing\AssertableInertia;
use Modules\IdCards\Application\Actions\SubmitCardRequestAction;
use Modules\IdCards\Application\Actions\VerifyCardRequestDataAction;
use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Domain\Models\CardRequest;
use Modules\IdCards\Domain\Models\IdCard;
use Spatie\Permission\Models\Permission;

/*
 * "Verify all", "Approve all" and "Reject all" on the card requests list. Each
 * runs the single-request action per row, within the filters applied to the
 * list, and leaves alone what the user may not act on.
 */

beforeEach(function (): void {
    foreach (['id-cards.viewAny', 'id-cards.view', 'id-cards.submitRequest', 'id-cards.verifyRequest', 'id-cards.approveRequest', 'id-cards.rejectRequest', 'cards.manage'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $this->requester = bulkCardActor(['id-cards.viewAny', 'id-cards.submitRequest']);
});

function bulkCardOrganization(string $code = 'BULK-ORG'): Organization
{
    $type = OrganizationType::query()->firstOrCreate(['code' => 'BULK-T'], ['name_en' => 'Bulk type']);

    return Organization::query()->firstOrCreate(['code' => $code], ['organization_type_id' => $type->id, 'name_en' => $code, 'status' => 'active']);
}

/** A user holding exactly these permissions, serving the bulk organization only. */
function bulkCardActor(array $permissions): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    UserOrganizationScope::query()->create([
        'user_id' => $user->id,
        'organization_id' => bulkCardOrganization()->id,
        'scope_type' => OrganizationScopeType::Self,
        'is_active' => true,
    ]);

    return $user;
}

function bulkCardEmployee(string $name, string $orgCode = 'BULK-ORG'): Employee
{
    $version = HierarchyVersion::query()->firstOrCreate(['version_name' => 'bulk-v1'], ['status' => 'published']);
    $employee = Employee::query()->create([
        'employee_number' => 'BLK-'.uniqid(), 'first_name' => $name, 'last_name' => 'Person',
        'full_name' => $name.' Person', 'status' => EmployeeStatus::Active,
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => bulkCardOrganization($orgCode)->id, 'hierarchy_version_id' => $version->id,
        'assignment_status' => AssignmentStatus::Active, 'effective_from' => now()->toDateString(), 'is_current' => true,
    ]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee->fresh();
}

function bulkCardRequest(string $name, User $requester, bool $verified = false, string $orgCode = 'BULK-ORG'): CardRequest
{
    $request = app(SubmitCardRequestAction::class)->execute(bulkCardEmployee($name, $orgCode), $requester);

    return $verified ? app(VerifyCardRequestDataAction::class)->execute($request, $requester) : $request;
}

function bulkCardAuditCount(AuditEventType $event, CardRequest ...$requests): int
{
    return AuditLog::query()
        ->where('event_type', $event->value)
        ->whereIn('auditable_id', array_map(fn (CardRequest $request) => $request->id, $requests))
        ->count();
}

it('verifies every submitted request and leaves the others as they are', function (): void {
    $first = bulkCardRequest('Alpha', $this->requester);
    $second = bulkCardRequest('Beta', $this->requester);
    $already = bulkCardRequest('Gamma', $this->requester, verified: true);
    $verifier = bulkCardActor(['id-cards.viewAny', 'id-cards.verifyRequest']);
    $verifiedAt = $already->verified_at;

    $this->actingAs($verifier)
        ->post(route('card-requests.verify-all'))
        ->assertRedirect()
        ->assertSessionHas('success', __('id-cards.requests_verified_all', ['count' => 2]));

    expect($first->fresh()->status)->toBe(CardRequestStatus::Verified)
        ->and($first->fresh()->reviewed_by)->toBe($verifier->id)
        ->and($second->fresh()->status)->toBe(CardRequestStatus::Verified)
        ->and($already->fresh()->reviewed_by)->toBe($this->requester->id)
        ->and($already->fresh()->verified_at->equalTo($verifiedAt))->toBeTrue()
        ->and(bulkCardAuditCount(AuditEventType::CardVerified, $first, $second))->toBe(2);
});

it('acts only on the requests that match the filters applied to the list', function (): void {
    $alpha = bulkCardRequest('Alpha', $this->requester);
    $beta = bulkCardRequest('Beta', $this->requester);
    $verifier = bulkCardActor(['id-cards.viewAny', 'id-cards.verifyRequest']);

    $this->actingAs($verifier)
        ->post(route('card-requests.verify-all', ['search' => 'Alpha']))
        ->assertSessionHas('success', __('id-cards.requests_verified_all', ['count' => 1]));

    expect($alpha->fresh()->status)->toBe(CardRequestStatus::Verified)
        ->and($beta->fresh()->status)->toBe(CardRequestStatus::Submitted);

    // A status filter that excludes the step's statuses leaves nothing to do.
    $this->actingAs($verifier)
        ->post(route('card-requests.verify-all', ['status' => 'verified']))
        ->assertSessionHas('success', __('id-cards.requests_verified_all', ['count' => 0]));

    expect($beta->fresh()->status)->toBe(CardRequestStatus::Submitted);
});

it('does not reach requests outside the user\'s organizations', function (): void {
    $inside = bulkCardRequest('Alpha', $this->requester);
    $outside = bulkCardRequest('Beta', $this->requester, orgCode: 'BULK-OTHER');
    $verifier = bulkCardActor(['id-cards.viewAny', 'id-cards.verifyRequest']);

    $this->actingAs($verifier)->post(route('card-requests.verify-all'))->assertRedirect();

    expect($inside->fresh()->status)->toBe(CardRequestStatus::Verified)
        ->and($outside->fresh()->status)->toBe(CardRequestStatus::Submitted);
});

it('approves every open request, skips the approver\'s own, and says how many were skipped', function (): void {
    $approver = bulkCardActor(['id-cards.viewAny', 'id-cards.submitRequest', 'id-cards.approveRequest']);
    $submitted = bulkCardRequest('Alpha', $this->requester);
    $verified = bulkCardRequest('Beta', $this->requester, verified: true);
    $own = bulkCardRequest('Gamma', $approver);

    $this->actingAs($approver)
        ->post(route('card-requests.approve-all'))
        ->assertRedirect()
        ->assertSessionHas('warning', __('id-cards.requests_approved_all_with_skipped', ['count' => 2, 'skipped' => 1]));

    expect($submitted->fresh()->status)->toBe(CardRequestStatus::Approved)
        ->and($verified->fresh()->status)->toBe(CardRequestStatus::Approved)
        ->and($verified->fresh()->approved_by)->toBe($approver->id)
        ->and($own->fresh()->status)->toBe(CardRequestStatus::Submitted)
        ->and(IdCard::query()->whereIn('card_request_id', [$submitted->id, $verified->id])->count())->toBe(2)
        ->and(IdCard::query()->where('card_request_id', $own->id)->exists())->toBeFalse()
        ->and(bulkCardAuditCount(AuditEventType::CardApproved, $submitted, $verified, $own))->toBe(2);
});

it('approves only verified requests when the list is filtered to verified', function (): void {
    $approver = bulkCardActor(['id-cards.viewAny', 'id-cards.approveRequest']);
    $submitted = bulkCardRequest('Alpha', $this->requester);
    $verified = bulkCardRequest('Beta', $this->requester, verified: true);

    $this->actingAs($approver)
        ->post(route('card-requests.approve-all', ['status' => 'verified']))
        ->assertSessionHas('success', __('id-cards.requests_approved_all', ['count' => 1]));

    expect($verified->fresh()->status)->toBe(CardRequestStatus::Approved)
        ->and($submitted->fresh()->status)->toBe(CardRequestStatus::Submitted);
});

it('rejects every open request with the one reason and leaves closed requests alone', function (): void {
    $approver = bulkCardActor(['id-cards.viewAny', 'id-cards.approveRequest']);
    $rejecter = bulkCardActor(['id-cards.viewAny', 'id-cards.rejectRequest']);
    $submitted = bulkCardRequest('Alpha', $this->requester);
    $verified = bulkCardRequest('Beta', $this->requester, verified: true);
    $approved = bulkCardRequest('Gamma', $this->requester);
    $this->actingAs($approver)->post(route('card-requests.approve', $approved))->assertSessionHasNoErrors();

    // The single rejection needs a reason; so does this one.
    $this->actingAs($rejecter)
        ->post(route('card-requests.reject-all'), ['rejection_reason' => ''])
        ->assertSessionHasErrors('rejection_reason');
    expect($submitted->fresh()->status)->toBe(CardRequestStatus::Submitted);

    $this->actingAs($rejecter)
        ->post(route('card-requests.reject-all'), ['rejection_reason' => 'Photos are missing'])
        ->assertRedirect()
        ->assertSessionHas('success', __('id-cards.requests_rejected_all', ['count' => 2]));

    expect($submitted->fresh()->status)->toBe(CardRequestStatus::Rejected)
        ->and($submitted->fresh()->rejection_reason)->toBe('Photos are missing')
        ->and($submitted->fresh()->rejected_by)->toBe($rejecter->id)
        ->and($verified->fresh()->status)->toBe(CardRequestStatus::Rejected)
        ->and($verified->fresh()->rejection_reason)->toBe('Photos are missing')
        ->and($approved->fresh()->status)->toBe(CardRequestStatus::Approved)
        ->and(bulkCardAuditCount(AuditEventType::CardRejected, $submitted, $verified, $approved))->toBe(2);
});

it('refuses each bulk action to a user without the matching permission', function (): void {
    $request = bulkCardRequest('Alpha', $this->requester);
    $viewer = bulkCardActor(['id-cards.viewAny', 'id-cards.view']);

    $this->actingAs($viewer)->post(route('card-requests.verify-all'))->assertForbidden();
    $this->actingAs($viewer)->post(route('card-requests.approve-all'))->assertForbidden();
    $this->actingAs($viewer)->post(route('card-requests.reject-all'), ['rejection_reason' => 'Not allowed here'])->assertForbidden();

    // Holding one permission does not open the other two.
    $verifier = bulkCardActor(['id-cards.viewAny', 'id-cards.verifyRequest']);
    $this->actingAs($verifier)->post(route('card-requests.approve-all'))->assertForbidden();
    $this->actingAs($verifier)->post(route('card-requests.reject-all'), ['rejection_reason' => 'Not allowed here'])->assertForbidden();

    expect($request->fresh()->status)->toBe(CardRequestStatus::Submitted)
        ->and(AuditLog::query()->where('auditable_id', $request->id)->whereIn('event_type', [
            AuditEventType::CardVerified->value, AuditEventType::CardApproved->value, AuditEventType::CardRejected->value,
        ])->exists())->toBeFalse();
});

it('filters the list and tells the page what each option would reach', function (): void {
    bulkCardRequest('Alpha', $this->requester);
    bulkCardRequest('Beta', $this->requester);
    bulkCardRequest('Gamma', $this->requester, verified: true);
    $verifier = bulkCardActor(['id-cards.viewAny', 'id-cards.verifyRequest']);

    $this->actingAs($verifier)
        ->get(route('card-requests.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('CardRequests/Index')
            ->has('cardRequests.data', 3)
            ->where('bulk', ['verify' => 2, 'approve' => 0, 'reject' => 0])
            ->where('can.verifyAll', true)
            ->where('can.approveAll', false)
            ->where('can.rejectAll', false));

    $this->actingAs($verifier)
        ->get(route('card-requests.index', ['search' => 'Alpha', 'status' => 'submitted']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('cardRequests.data', 1)
            ->where('filters.search', 'Alpha')
            ->where('filters.status', 'submitted')
            ->where('bulk.verify', 1));

    $this->actingAs($verifier)
        ->get(route('card-requests.index', ['status' => 'verified']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('cardRequests.data', 1)
            ->where('bulk.verify', 0));
});
