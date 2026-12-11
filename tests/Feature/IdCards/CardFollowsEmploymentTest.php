<?php

declare(strict_types=1);

use App\Actions\Employees\UpdateEmployeeAction;
use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\IdCards\Application\Adapters\IdCardCredentialStatus;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

/*
 * A card is a credential of someone who works in the administration (ADR 0074).
 * It is valid only while its holder is active, and it is revoked the day the
 * holder's employment ends — on every path that checks a card, not only at the
 * service counters.
 */

beforeEach(function (): void {
    $type = OrganizationType::query()->create(['code' => 'CFE-T', 'name_en' => 'Employment type']);
    $organization = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'CFE-ORG', 'name_en' => 'Employment bureau', 'status' => 'active']);
    $this->employee = Employee::query()->create(['employee_number' => 'CFE-E1', 'first_name' => 'Hana', 'last_name' => 'Girma', 'full_name' => 'Hana Girma', 'status' => EmployeeStatus::Active->value, 'phone' => '0911000000']);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $this->employee->id, 'organization_id' => $organization->id,
        'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value, 'effective_from' => '2025-01-01',
    ]);
    $this->employee->forceFill(['current_assignment_id' => $assignment->id])->save();
    $this->card = IdCard::query()->create([
        'employee_id' => $this->employee->id, 'card_number' => 'CFE-CARD-1', 'status' => CardStatus::Active->value,
        'is_current' => true, 'issued_at' => now()->subMonth(), 'activated_at' => now()->subMonth(), 'expires_at' => now()->addYear(),
        'public_card_uuid' => (string) Str::uuid(), 'qr_status' => 'active',
    ]);
    $this->officer = User::factory()->create();
});

it('does not count a card as valid while its holder is not active', function (EmployeeStatus $status): void {
    $rule = app(IdCardCredentialStatus::class);
    expect($rule->evaluate($this->card->fresh())->valid)->toBeTrue();

    // Written past the model, as an import or a database edit would: nothing
    // revokes the card, so the rule alone has to refuse it.
    Employee::query()->whereKey($this->employee->id)->update(['status' => $status->value]);

    $credential = $rule->evaluate($this->card->fresh());
    expect($credential->valid)->toBeFalse()
        ->and($credential->status)->toBe('employee_inactive');
})->with([
    'suspended' => [EmployeeStatus::Suspended],
    'terminated' => [EmployeeStatus::Terminated],
    'retired' => [EmployeeStatus::Retired],
]);

it('counts the card as valid again when a suspended holder returns to work', function (): void {
    app(UpdateEmployeeAction::class)->execute($this->employee, ['status' => EmployeeStatus::Suspended->value], $this->officer);
    expect(app(IdCardCredentialStatus::class)->evaluate($this->card->fresh())->valid)->toBeFalse();

    app(UpdateEmployeeAction::class)->execute($this->employee->fresh(), ['status' => EmployeeStatus::Active->value], $this->officer);

    $credential = app(IdCardCredentialStatus::class)->evaluate($this->card->fresh());

    expect($credential->valid)->toBeTrue()->and($credential->status)->toBe('active');
});

it('does not let the public checker confirm the card of someone who is no longer active', function (): void {
    // Status written past the model: the card itself is untouched, the rule refuses it.
    Employee::query()->whereKey($this->employee->id)->update(['status' => EmployeeStatus::Terminated->value]);

    $this->get(route('id-checker.show', $this->card->public_card_uuid))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('card.checkable', false)
            ->where('card.status_code', 'inactive'));

    $this->postJson(route('id-checker.send-otp', $this->card->public_card_uuid))->assertStatus(422);
});

it('revokes the live card the day employment ends', function (CardStatus $before): void {
    $this->card->update(['status' => $before->value]);

    // The officer who ends the employment is the one the audit names.
    $this->actingAs($this->officer);
    app(UpdateEmployeeAction::class)->execute($this->employee, ['status' => EmployeeStatus::Terminated->value], $this->officer);

    $card = $this->card->fresh();
    expect($card->status)->toBe(CardStatus::Revoked)
        ->and($card->is_current)->toBeFalse()
        ->and($card->revoked_at)->not->toBeNull()
        ->and($card->revoke_reason)->toContain('terminated');

    $audit = AuditLog::query()->where('event_type', 'card_revoked')->where('auditable_id', $card->id)->firstOrFail();
    expect((string) $audit->actor_user_id)->toBe((string) $this->officer->id);
})->with([
    'active' => [CardStatus::Active],
    'suspended' => [CardStatus::Suspended],
    'waiting to be printed' => [CardStatus::PendingPrint],
]);

it('leaves a card that was already lost as it is when employment ends', function (): void {
    $this->card->update(['status' => CardStatus::Lost->value]);

    app(UpdateEmployeeAction::class)->execute($this->employee, ['status' => EmployeeStatus::Retired->value], $this->officer);

    expect($this->card->fresh()->status)->toBe(CardStatus::Lost);
});

it('keeps the card, unrevoked, while the holder is only suspended', function (): void {
    app(UpdateEmployeeAction::class)->execute($this->employee, ['status' => EmployeeStatus::Suspended->value], $this->officer);

    $card = $this->card->fresh();
    expect($card->status)->toBe(CardStatus::Active)->and($card->revoked_at)->toBeNull();
});
