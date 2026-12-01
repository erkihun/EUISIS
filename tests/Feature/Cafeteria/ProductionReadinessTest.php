<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\UserOrganizationScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Cafeteria\Application\Actions\ReverseCafeteriaTransactionAction;
use Modules\Cafeteria\Application\Services\CafeteriaQrScanService;
use Modules\Cafeteria\Application\Services\CafeteriaReportService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaConfigurationHealthService;
use Modules\Cafeteria\Application\Services\Settlement\CafeteriaSettlementService;
use Modules\Cafeteria\Domain\Models\CafeteriaProviderAssignment;
use Modules\Cafeteria\Domain\Models\CafeteriaProviderLedgerEntry;
use Modules\Cafeteria\Domain\Models\CafeteriaSettlement;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Spatie\Permission\Models\Permission;
use Tests\Support\CafeteriaScenario;

/*
 * Production readiness review of the cafeteria module (2026-12-01): each test
 * pins one defect found before go-live.
 */
beforeEach(function (): void {
    config(['security.mfa_enforce' => false]);
    Carbon::setTestNow('2026-09-21 12:00:00'); // a Monday
    $this->s = CafeteriaScenario::make();
    $this->org1 = $this->s->organization('Organization 1');
    $this->org2 = $this->s->organization('Organization 2');
    $this->s->enroll($this->org1, '120.00', $this->s->main);
    $this->s->enroll($this->org2, '150.00', $this->s->main);
    [$this->employee1, $this->card1] = $this->s->employee($this->org1);
    [$this->employee2, $this->card2] = $this->s->employee($this->org2);

    $this->userWith = function (array $permissions, ?string $scopedTo = null): User {
        $user = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $user->givePermissionTo($permissions);
        if ($scopedTo !== null) {
            UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $scopedTo, 'scope_type' => 'self', 'is_active' => true]);
        }

        return $user->fresh();
    };
    $this->scan = fn ($card, $cafeteria = null, string $at = '2026-09-21 12:00') => app(CafeteriaQrScanService::class)
        ->process($card, $cafeteria ?? $this->s->main, Carbon::parse($at));
    $this->period = ['provider_id' => $this->s->provider->id, 'period_start' => '2026-09-01', 'period_end' => '2026-09-30'];
});

afterEach(fn () => Carbon::setTestNow());

test('settlement totals are cast to an integer type each production database accepts', function (): void {
    // MySQL has no CAST(... AS INTEGER): the settlement preview and draft failed there with a syntax error.
    expect(CafeteriaSettlementService::centsSum('subsidy_amount_applied', 'mysql'))->toContain('AS SIGNED')->not->toContain('INTEGER')
        ->and(CafeteriaSettlementService::centsSum('subsidy_amount_applied', 'mariadb'))->toContain('AS SIGNED')
        ->and(CafeteriaSettlementService::centsSum('subsidy_amount_applied', 'pgsql'))->toContain('AS INTEGER')
        ->and(CafeteriaSettlementService::centsSum('subsidy_amount_applied', 'sqlite'))->toContain('AS INTEGER');

    // And the totals themselves stay exact on the database under test.
    ($this->scan)($this->card1);
    ($this->scan)($this->card2);
    $preview = app(CafeteriaSettlementService::class)->preview($this->s->provider->id, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'));

    expect($preview['totals']['total_subsidy_amount'])->toBe('270.00')
        ->and($preview['totals']['transaction_count'])->toBe(2);
});

test('a scoped settlement manager settles and sees only the meals billed to their own organizations', function (): void {
    ($this->scan)($this->card1);
    ($this->scan)($this->card2);
    $manager = ($this->userWith)(['cafeteria_settlements.view', 'cafeteria_settlements.manage'], $this->org1->id);
    $cityWide = ($this->userWith)(['cafeteria_settlements.view', 'cafeteria_settlements.manage']);

    // The preview and the draft cover Organization 1 only.
    $this->actingAs($manager)->get(route('cafeteria.settlements.create', $this->period))->assertOk()
        ->assertInertia(fn ($page) => $page->has('preview.lines', 1)
            ->where('preview.lines.0.employee_organization_id', $this->org1->id)
            ->where('preview.totals.total_subsidy_amount', '120.00'));
    $this->actingAs($manager)->post(route('cafeteria.settlements.store'), $this->period)->assertRedirect();

    $own = CafeteriaSettlement::query()->sole();
    expect($own->transaction_count)->toBe(1)
        ->and((string) $own->total_provider_amount)->toBe('120.00')
        ->and(CafeteriaTransaction::query()->where('employee_organization_id', $this->org2->id)->value('cafeteria_settlement_id'))->toBeNull();

    // Organization 2's meal is settled by city-wide oversight; the scoped manager cannot open or act on it.
    $other = app(CafeteriaSettlementService::class)->createDraft($this->s->provider->id, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'), $cityWide);
    $this->actingAs($manager)->get(route('cafeteria.settlements.show', $other))->assertForbidden();
    $this->actingAs($manager)->post(route('cafeteria.settlements.finalize', $other))->assertForbidden();
    $this->actingAs($manager)->post(route('cafeteria.settlements.cancel', $other))->assertForbidden();
    expect($other->fresh()->status->value)->toBe('draft');

    $this->actingAs($manager)->get(route('cafeteria.settlements.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.id', $own->id));
    $this->actingAs($manager)->get(route('cafeteria.settlements.show', $own))->assertOk();

    // City-wide oversight still sees and settles everything.
    $this->actingAs($cityWide)->get(route('cafeteria.settlements.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('rows', 2));
    $this->actingAs($cityWide)->get(route('cafeteria.settlements.show', $own))->assertOk();
});

test('a meal scanned at the back-office scanner reaches the cafeteria ledger and leaves it when reversed', function (): void {
    $operator = ($this->userWith)(['cafeteria_transactions.scan', 'cafeteria_transactions.reverse', 'cafeteria_providers.viewAll']);

    $this->actingAs($operator)->post(route('cafeteria.scan.process'), [
        'provider_id' => $this->s->main->id, 'qr_token' => $this->card2->public_card_uuid,
        'scan_nonce' => (string) Str::uuid(), 'usage_mode' => 'single_day',
    ])->assertRedirect();

    $transaction = CafeteriaTransaction::query()->sole();
    $credit = CafeteriaProviderLedgerEntry::query()->sole();
    expect($credit->cafeteria_transaction_id)->toBe($transaction->id)
        ->and((string) $credit->credit)->toBe('150.00')
        ->and((string) $this->s->main->fresh()->ledger_balance)->toBe('150.00');

    app(ReverseCafeteriaTransactionAction::class)->execute($transaction, $operator);

    expect(CafeteriaProviderLedgerEntry::query()->count())->toBe(2)
        ->and((string) $this->s->main->fresh()->ledger_balance)->toBe('0.00');
});

test('the transaction list answers who may reverse without a gate check for every row', function (): void {
    ($this->scan)($this->card1);
    ($this->scan)($this->card2);
    ($this->scan)($this->card1, $this->s->branch, '2026-09-22 12:00');

    $rowChecks = 0;
    Gate::after(function ($user, string $ability) use (&$rowChecks): void {
        $rowChecks += $ability === 'reverse' ? 1 : 0;
    });

    // City-wide oversight with the permission: every row can be reversed.
    $supervisor = ($this->userWith)(['cafeteria_transactions.view', 'cafeteria_transactions.reverse', 'cafeteria_providers.viewAll']);
    $this->actingAs($supervisor)->get(route('cafeteria.transactions.index', ['period' => 'all']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('transactions', 3)
            ->where('transactions.0.can.reverse', true)->where('transactions.2.can.reverse', true));

    // An operator assigned to the main cafeteria only: its rows, and only with the permission.
    $assigned = ($this->userWith)(['cafeteria_transactions.view', 'cafeteria_transactions.reverse']);
    CafeteriaProviderAssignment::query()->create(['user_id' => $assigned->id, 'cafeteria_provider_id' => $this->s->main->id, 'is_active' => true]);
    $this->actingAs($assigned)->get(route('cafeteria.transactions.index', ['period' => 'all']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('transactions', 2)
            ->where('transactions.0.can.reverse', true)->where('transactions.1.can.reverse', true));

    $viewer = ($this->userWith)(['cafeteria_transactions.view', 'cafeteria_providers.viewAll']);
    $this->actingAs($viewer)->get(route('cafeteria.transactions.index', ['period' => 'all']))->assertOk()
        ->assertInertia(fn ($page) => $page->where('transactions.0.can.reverse', false));

    expect($rowChecks)->toBe(0);
});

test('an organization report counts the meals billed to it, not where the employee works today', function (): void {
    ($this->scan)($this->card2);
    // The employee moves to Organization 1 after the meal.
    $this->s->assignEmployee($this->employee2, $this->org1, '2026-09-25');

    $reports = app(CafeteriaReportService::class);
    $from = Carbon::parse('2026-09-01');
    $to = Carbon::parse('2026-09-30');

    expect($reports->getPeriodSummary($from, $to, $this->org2->id)['total_transactions'])->toBe(1)
        ->and($reports->getPeriodSummary($from, $to, $this->org1->id)['total_transactions'])->toBe(0)
        ->and($reports->getEmployeePayrollSummary($from, $to, $this->org2->id))->toHaveCount(1)
        ->and($reports->getEmployeePayrollSummary($from, $to, $this->org1->id))->toHaveCount(0);
});

test('the cafeteria list and the provider dashboard show an assigned operator their own cafeterias only', function (): void {
    ($this->scan)($this->card1);                                              // main
    ($this->scan)($this->card2, $this->s->branch, '2026-09-21 12:05');        // branch
    $operator = ($this->userWith)(['cafeteria_providers.viewAny', 'cafeteria_providers.view']);
    CafeteriaProviderAssignment::query()->create(['user_id' => $operator->id, 'cafeteria_provider_id' => $this->s->main->id, 'is_active' => true]);

    $this->actingAs($operator)->get(route('cafeteria.providers.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('providers', 1)->where('providers.0.id', $this->s->main->id));
    $this->actingAs($operator)->get(route('cafeteria.providers.dashboard'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('providers', 1)
            ->where('providers.0.id', $this->s->main->id)
            ->where('providers.0.today_tx', 1)
            ->where('stats.total_providers', 1));

    $oversight = ($this->userWith)(['cafeteria_providers.viewAny', 'cafeteria_providers.view', 'cafeteria_providers.viewAll']);
    $this->actingAs($oversight)->get(route('cafeteria.providers.dashboard'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('providers', 2)->where('stats.total_providers', 2));
});

test('an approved policy that starts tomorrow is shown with its start date, not as a missing policy', function (): void {
    // Organization 3 has access and an assignment; its only policy is approved for tomorrow.
    $org3 = $this->s->organization('Organization 3');
    $this->s->enroll($org3, '40.00', $this->s->main, policy: ['effective_from' => '2026-09-22']);
    // Organization 4 has access and an assignment and no policy at all.
    $org4 = $this->s->organization('Organization 4');
    $this->s->grantAccess($org4, $this->s->main);
    $this->s->assign($org4);

    $health = app(CafeteriaConfigurationHealthService::class)->summary();

    expect(collect($health['missing_policy'])->pluck('organization.id')->all())->toBe([$org4->id])
        ->and(collect($health['access_without_policy'])->pluck('organization.id')->all())->toBe([$org4->id])
        ->and($health['starting_later'])->toHaveCount(1)
        ->and($health['starting_later'][0]['organization']['id'])->toBe($org3->id)
        ->and($health['starting_later'][0]['effective_from'])->toBe('2026-09-22');

    // On its first day the policy applies and the notice is gone.
    $onTheDay = app(CafeteriaConfigurationHealthService::class)->summary(null, Carbon::parse('2026-09-22'));
    expect($onTheDay['starting_later'])->toBe([])
        ->and(collect($onTheDay['missing_policy'])->pluck('organization.id')->all())->toBe([$org4->id]);

    // A next version waiting behind a policy in force needs no notice.
    $this->s->policy($this->org1, '130.00', ['effective_from' => '2026-10-01', 'version_no' => 2]);
    expect(app(CafeteriaConfigurationHealthService::class)->summary()['starting_later'])->toHaveCount(1);
});
