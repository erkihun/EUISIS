<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Modules\Cafeteria\Application\Services\CafeteriaQrScanService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaEntitlementDecision;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaEntitlementService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaPolicyResolver;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaTransactionPricingService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaTransactionService;
use Modules\Cafeteria\Application\Services\Policy\EntitlementAlreadyConsumed;
use Modules\Cafeteria\Domain\Enums\CafeteriaUsageMode;
use Modules\Cafeteria\Domain\Models\CafeteriaServicePolicy;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Modules\Cafeteria\Domain\Models\CafeteriaTransactionConsumedDay;
use Tests\Support\CafeteriaScenario;

beforeEach(function (): void {
    $this->s = CafeteriaScenario::make();
    $this->org = $this->s->organization('Organization 2');
    $this->s->enroll($this->org, '150.00', $this->s->branch, crossLocation: true);
    [$this->employee, $this->card] = $this->s->employee($this->org);
    $this->scan = fn ($cafeteria, string $at, string $mode = 'single_day') => app(CafeteriaQrScanService::class)
        ->process($this->card, $cafeteria, Carbon::parse($at), options: ['usage_mode' => $mode]);
});

test('26 advance entitlement used at one branch cannot be reused at another location', function (): void {
    $monday = ($this->scan)($this->s->branch, '2026-09-21 12:00', 'use_remaining_week');
    $tuesday = ($this->scan)($this->s->main, '2026-09-22 12:00');

    expect($monday['consumed_dates'])->toBe(['2026-09-21', '2026-09-22', '2026-09-23', '2026-09-24', '2026-09-25'])
        ->and($tuesday['allowed'])->toBeFalse()
        // The whole week is taken, so nothing is left (owner rule, 2026-12-10).
        ->and($tuesday['denial_reason'])->toBe('no_available_subsidy');
});

test('27 several entitlement dates are consumed by one transaction together', function (): void {
    $result = ($this->scan)($this->s->branch, '2026-09-23 12:00', 'use_remaining_week');

    $claims = CafeteriaTransactionConsumedDay::query()->get();
    expect($result['subsidy_applied'])->toBe(450.0)
        ->and($claims)->toHaveCount(3)
        ->and($claims->pluck('cafeteria_transaction_id')->unique())->toHaveCount(1)
        ->and($claims->pluck('usage_type')->all())->toEqualCanonicalizing(['service_day', 'advance', 'advance'])
        ->and($claims->pluck('organization_id')->unique()->all())->toBe([$this->org->id]);
});

test('28 a failed transaction consumes nothing, not even the dates that were free', function (): void {
    $at = Carbon::parse('2026-09-21 12:00');
    $resolution = app(CafeteriaPolicyResolver::class)->resolve($this->employee, $this->s->branch, $at);
    $decision = app(CafeteriaEntitlementService::class)->evaluate($this->employee, $this->s->branch, $at, $resolution, CafeteriaUsageMode::UseRemainingWeek);
    expect($decision->entitlements)->toHaveCount(5);

    // Another scanner claims Wednesday between this scan's check and its insert.
    ($this->scan)($this->s->main, '2026-09-23 12:00');
    expect(CafeteriaTransactionConsumedDay::query()->count())->toBe(1);

    $pricing = app(CafeteriaTransactionPricingService::class)->price($resolution->policy, 5);
    expect(fn () => app(CafeteriaTransactionService::class)->record(
        $this->employee, $this->card, $at, $at, $resolution, $decision, $pricing, CafeteriaUsageMode::UseRemainingWeek,
    ))->toThrow(EntitlementAlreadyConsumed::class);

    // Only the other scanner's Wednesday remains: no Monday/Tuesday/Thursday/Friday, no transaction.
    expect(CafeteriaTransactionConsumedDay::query()->count())->toBe(1)
        ->and(CafeteriaTransaction::query()->count())->toBe(1);
});

test('29 on friday the remaining week is friday only; next week is never borrowed', function (): void {
    $friday = ($this->scan)($this->s->branch, '2026-09-25 12:00', 'use_remaining_week');

    expect($friday['consumed_dates'])->toBe(['2026-09-25'])
        ->and($friday['subsidy_applied'])->toBe(150.0);

    // Monday of the next week is a fresh entitlement.
    expect(($this->scan)($this->s->main, '2026-09-28 12:00')['allowed'])->toBeTrue();
});

test('past unused days cannot be claimed and advance use respects the policy cap', function (): void {
    CafeteriaServicePolicy::query()->update(['advance_max_days' => 1]);

    $wednesday = ($this->scan)($this->s->branch, '2026-09-23 12:00', 'use_remaining_week');

    // Monday and Tuesday are gone; Wednesday plus one day ahead.
    expect($wednesday['consumed_dates'])->toBe(['2026-09-23', '2026-09-24']);
});

test('advance use needs the policy to allow it', function (): void {
    CafeteriaServicePolicy::query()->update(['allow_advance_usage' => false]);

    expect(($this->scan)($this->s->branch, '2026-09-21 12:00', 'use_remaining_week')['denial_reason'])->toBe('upfront_usage_disabled');
});

test('a second scan on the same day takes the next available day', function (): void {
    ($this->scan)($this->s->branch, '2026-09-21 08:00');
    $second = ($this->scan)($this->s->main, '2026-09-21 13:00');

    expect($second['allowed'])->toBeTrue()
        ->and($second['is_extra_scan'])->toBeTrue()
        ->and($second['consumed_dates'])->toBe(['2026-09-22']);
});

test('the rule holds whatever an older policy row says about extra scans or meals a day', function (): void {
    // Rows written before the owner's rule (2026-12-10) may say "employee pays" or five meals a day.
    CafeteriaServicePolicy::query()->update(['extra_scan_policy' => 'employee_paid', 'max_daily_uses' => 5]);

    ($this->scan)($this->s->branch, '2026-09-21 08:00');
    $second = ($this->scan)($this->s->main, '2026-09-21 13:00');

    expect($second['allowed'])->toBeTrue()
        ->and($second['subsidy_applied'])->toBe(150.0)
        ->and($second['employee_payable'])->toBe(0.0)
        ->and($second['consumed_dates'])->toBe(['2026-09-22'])
        ->and(CafeteriaTransaction::query()->latest('scanned_at')->first()->transaction_type)->not->toBe(CafeteriaEntitlementDecision::MODE_EMPLOYEE_PAID);
});
