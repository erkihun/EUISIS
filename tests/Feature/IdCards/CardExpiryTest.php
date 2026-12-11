<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\User;
use App\Notifications\EmployeePortalNotification;
use App\Services\Calendar\EthiopianCalendarService;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\IdCards\Application\Actions\ApproveCardRequestAction;
use Modules\IdCards\Application\Actions\SubmitCardRequestAction;
use Modules\IdCards\Application\Services\CardRequestEligibility;
use Modules\IdCards\Application\Services\CardValidity;
use Modules\IdCards\Contracts\Data\CardRequestType;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * A card ends on the date printed on it (ADR 0074). Every check already
 * refuses a card past that date; `id-cards:expire` keeps the record in step
 * each night — the card becomes Expired, which is what lets a renewal start —
 * and tells the holder ahead of the date and on it.
 */

beforeEach(function (): void {
    Notification::fake();
    $type = OrganizationType::query()->create(['code' => 'EXP-T', 'name_en' => 'Expiry type']);
    $organization = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'EXP-ORG', 'name_en' => 'Expiry bureau', 'status' => 'active']);
    $this->employee = Employee::query()->create(['employee_number' => 'EXP-E1', 'first_name' => 'Sara', 'last_name' => 'Tesfaye', 'full_name' => 'Sara Tesfaye', 'status' => EmployeeStatus::Active->value]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $this->employee->id, 'organization_id' => $organization->id,
        'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value, 'effective_from' => '2025-01-01',
    ]);
    $this->employee->forceFill(['current_assignment_id' => $assignment->id])->save();
    $this->holder = User::factory()->create(['employee_id' => $this->employee->id]);
});

function cardEnding(Employee $employee, CarbonInterface $expiresAt, CardStatus $status = CardStatus::Active): IdCard
{
    return IdCard::query()->create([
        'employee_id' => $employee->id, 'card_number' => 'EXP-'.Str::upper(Str::random(8)), 'status' => $status->value,
        'is_current' => true, 'issued_at' => now()->subYears(2), 'expires_at' => $expiresAt,
        'public_card_uuid' => (string) Str::uuid(), 'qr_status' => 'active',
    ]);
}

it('marks a card expired once its valid-until date has passed', function (CardStatus $status): void {
    $card = cardEnding($this->employee, now()->subDay(), $status);

    $this->artisan('id-cards:expire')->assertSuccessful();

    $card->refresh();
    expect($card->status)->toBe(CardStatus::Expired)
        // Still the holder's card: the portal shows it as expired and a renewal starts from it.
        ->and($card->is_current)->toBeTrue();
    $audit = AuditLog::query()->where('event_type', 'card_expired')->where('auditable_id', $card->id)->firstOrFail();
    // Nobody did this: the date did.
    expect($audit->actor_user_id)->toBeNull();
})->with([
    'active' => [CardStatus::Active],
    'suspended' => [CardStatus::Suspended],
    'handed over' => [CardStatus::Issued],
    'printed' => [CardStatus::Printed],
    'waiting to be printed' => [CardStatus::PendingPrint],
]);

it('leaves a card alone while its date has not come', function (): void {
    $card = cardEnding($this->employee, now()->addDays(90));

    $this->artisan('id-cards:expire')->assertSuccessful();

    expect($card->refresh()->status)->toBe(CardStatus::Active);
    Notification::assertNothingSent();
});

it('leaves a card that already ended another way as it is', function (CardStatus $status): void {
    $card = cardEnding($this->employee, now()->subMonth(), $status);

    $this->artisan('id-cards:expire')->assertSuccessful();

    expect($card->refresh()->status)->toBe($status);
    Notification::assertNothingSent();
})->with([
    'lost' => [CardStatus::Lost],
    'revoked' => [CardStatus::Revoked],
    'replaced' => [CardStatus::Replaced],
    'damaged' => [CardStatus::Damaged],
]);

it('lets an expired card be renewed', function (): void {
    $card = cardEnding($this->employee, now()->subDay());
    $eligibility = new CardRequestEligibility;
    $renewable = fn (): bool => $eligibility->allows($this->employee->fresh(), CardRequestType::Renewal, IdCard::query()->whereKey($card->id)->get(), false);
    expect($renewable())->toBeFalse();

    $this->artisan('id-cards:expire')->assertSuccessful();

    expect($renewable())->toBeTrue();
});

it('tells the holder, once, that the card has expired', function (): void {
    cardEnding($this->employee, now()->subDay());

    $this->artisan('id-cards:expire')->assertSuccessful();
    $this->artisan('id-cards:expire')->assertSuccessful();

    Notification::assertSentToTimes($this->holder, EmployeePortalNotification::class, 1);
    Notification::assertSentTo($this->holder, EmployeePortalNotification::class, fn (EmployeePortalNotification $notice): bool => $notice->kind === 'card_expired');
});

it('reminds the holder once, ahead of the date', function (CardStatus $status): void {
    $card = cardEnding($this->employee, now()->addDays(10), $status);

    $this->artisan('id-cards:expire')->assertSuccessful();
    $this->artisan('id-cards:expire')->assertSuccessful();

    Notification::assertSentToTimes($this->holder, EmployeePortalNotification::class, 1);
    Notification::assertSentTo($this->holder, EmployeePortalNotification::class, fn (EmployeePortalNotification $notice): bool => $notice->kind === 'card_expiring'
        && $notice->params === ['date' => $card->expires_at->toDateString()]);
    expect($card->refresh()->status)->toBe($status)
        ->and($card->expiry_reminded_at)->not->toBeNull();
})->with([
    'active' => [CardStatus::Active],
    'handed over' => [CardStatus::Issued],
]);

it('does not remind for a card that is not in its holder\'s hands', function (CardStatus $status): void {
    cardEnding($this->employee, now()->addDays(10), $status);

    $this->artisan('id-cards:expire')->assertSuccessful();

    Notification::assertNothingSent();
})->with([
    'waiting to be printed' => [CardStatus::PendingPrint],
    'suspended' => [CardStatus::Suspended],
    'lost' => [CardStatus::Lost],
]);

it('reminds only inside the configured number of days', function (): void {
    config(['id_cards.renewal_reminder_days' => 5]);
    $card = cardEnding($this->employee, now()->addDays(10));

    $this->artisan('id-cards:expire')->assertSuccessful();
    Notification::assertNothingSent();

    Carbon::setTestNow(now()->addDays(6));
    $this->artisan('id-cards:expire')->assertSuccessful();
    Carbon::setTestNow();

    Notification::assertSentToTimes($this->holder, EmployeePortalNotification::class, 1);
    expect($card->refresh()->status)->toBe(CardStatus::Active);
});

it('gives a new card the configured number of years', function (): void {
    foreach (['cards.view', 'cards.manage', 'id-cards.approveRequest', 'id-cards.submitRequest'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    Role::findOrCreate('City Admin', 'web')->syncPermissions(Permission::all());
    $officer = User::factory()->create();
    $officer->assignRole('City Admin');
    $approver = User::factory()->create();
    $approver->assignRole('City Admin');
    config(['id_cards.validity_years' => 3]);

    $request = app(SubmitCardRequestAction::class)->execute($this->employee->fresh(), $officer);
    $card = app(ApproveCardRequestAction::class)->execute($request->fresh(), $approver)['card'];

    expect($card->expires_at->toDateString())->toBe(now()->addYears(3)->toDateString());
});

it('keeps two years and thirty days when the configuration makes no sense', function (mixed $years, mixed $days): void {
    config(['id_cards.validity_years' => $years, 'id_cards.renewal_reminder_days' => $days]);
    $validity = app(CardValidity::class);

    expect($validity->years())->toBe(2)
        ->and($validity->expiresAt(Carbon::parse('2026-12-10'))->toDateString())->toBe('2028-12-10')
        ->and($validity->reminderDays())->toBe(30);
})->with([
    'nothing set' => [null, null],
    'zero and negative' => [0, -4],
    'far too long' => [60, 4000],
    'not numbers' => ['two', 'soon'],
]);

it('words the notices in the reader\'s language, with the date in the reader\'s calendar', function (): void {
    $data = ['kind' => 'card_expiring', 'params' => ['date' => '2027-01-09']];
    $ethiopian = app(EthiopianCalendarService::class)->formatGregorianDateAsEthiopian(Carbon::parse('2027-01-09'), 'am', true);

    $english = EmployeePortalNotification::render($data, 'en');
    $amharic = EmployeePortalNotification::render($data, 'am');

    expect($english['title'])->toBe('ID Card expiring soon')
        ->and($english['message'])->toContain('09 Jan 2027')
        ->and($amharic['title'])->toBe('መታወቂያዎ ሊያበቃ ነው')
        ->and($amharic['message'])->toContain($ethiopian)
        ->and($amharic['message'])->not->toContain('09 Jan 2027')
        ->and(EmployeePortalNotification::render(['kind' => 'card_expired', 'params' => ['date' => '2027-01-09']], 'en')['title'])->toBe('ID Card expired')
        // The reprint notice keeps its own title.
        ->and(EmployeePortalNotification::render(['kind' => 'employee_notice'], 'en')['title'])->toBe('Reprint Required');
});

it('runs every night', function (): void {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);

    expect($commands->contains(fn (string $command): bool => str_contains($command, 'id-cards:expire')))->toBeTrue();
});
