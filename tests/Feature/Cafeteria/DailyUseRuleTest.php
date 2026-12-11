<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Cafeteria\Application\Services\CafeteriaQrScanService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaPolicyWorkflowService;
use Modules\Cafeteria\Domain\Models\CafeteriaServicePolicy;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Tests\Support\CafeteriaScenario;

/*
 * Owner rule (2026-12-10), in the owner's own examples: an employee chooses
 * one day or the rest of the week per scan, but eats once a day. A second
 * scan on Monday takes Tuesday; a second scan on Friday finds nothing left
 * and is refused with a message saying so.
 */
beforeEach(function (): void {
    $this->s = CafeteriaScenario::make();
    $this->org = $this->s->organization('Organization 1');
    $this->policy = $this->s->enroll($this->org, '40.00', $this->s->main);
    [, $this->card] = $this->s->employee($this->org);
    $this->scan = fn (string $at, string $mode = 'single_day') => app(CafeteriaQrScanService::class)
        ->process($this->card, $this->s->main, Carbon::parse($at), options: ['usage_mode' => $mode]);
});

test('Monday: the first scan uses Monday, a second scan the same day takes Tuesday', function (): void {
    $first = ($this->scan)('2026-12-07 12:00');  // Monday
    $second = ($this->scan)('2026-12-07 12:05');

    expect($first['consumed_dates'])->toBe(['2026-12-07'])->and($first['subsidy_applied'])->toBe(40.0)
        ->and($second['allowed'])->toBeTrue()
        ->and($second['consumed_dates'])->toBe(['2026-12-08'])
        ->and($second['subsidy_applied'])->toBe(40.0);

    // On Tuesday itself the day is already taken, so a scan takes Wednesday.
    expect(($this->scan)('2026-12-08 12:00')['consumed_dates'])->toBe(['2026-12-09']);
});

test('Friday: a second scan finds no day left and is refused with a message', function (): void {
    expect(($this->scan)('2026-12-11 12:00')['consumed_dates'])->toBe(['2026-12-11']); // Friday

    $second = ($this->scan)('2026-12-11 12:05');

    expect($second['allowed'])->toBeFalse()
        ->and($second['denial_reason'])->toBe('no_available_subsidy')
        ->and($second['denial_message'])->toBe(__('cafeteria-policy.denial.no_available_subsidy'))
        ->and(CafeteriaTransaction::query()->count())->toBe(1);
});

test('one scan may take the rest of the week; a scan after that is refused', function (): void {
    $week = ($this->scan)('2026-12-09 12:00', 'use_remaining_week'); // Wednesday

    expect($week['consumed_dates'])->toBe(['2026-12-09', '2026-12-10', '2026-12-11'])
        ->and($week['subsidy_applied'])->toBe(120.0);

    $again = ($this->scan)('2026-12-09 12:01', 'use_remaining_week');
    expect($again['allowed'])->toBeFalse()->and($again['denial_reason'])->toBe('no_available_subsidy');
});

test('a policy saved from the form always gets one meal a day and next-day deduction', function (): void {
    $draft = app(CafeteriaPolicyWorkflowService::class)->createNewVersion($this->policy, User::factory()->create());
    app(CafeteriaPolicyWorkflowService::class)->updateDraft($draft, [
        ...$draft->only(CafeteriaServicePolicy::TERMS), 'extra_scan_policy' => 'employee_paid', 'max_daily_uses' => 5,
        'effective_from' => '2026-12-14',
    ], User::factory()->create());

    expect($draft->fresh()->max_daily_uses)->toBe(1)
        ->and($draft->fresh()->extra_scan_policy->value)->toBe('deduct_next_available');
});

test('the migration brings stored policies in line', function (): void {
    CafeteriaServicePolicy::query()->update(['max_daily_uses' => 5, 'extra_scan_policy' => 'block']);

    (require database_path('migrations/2026_12_10_140000_one_meal_a_day_for_cafeteria_policies.php'))->up();

    $policy = CafeteriaServicePolicy::query()->sole();
    expect($policy->max_daily_uses)->toBe(1)
        ->and($policy->extra_scan_policy->value)->toBe('deduct_next_available')
        ->and((string) $policy->daily_subsidy_amount)->toBe('40.00');
});

test('the most scans a day is the number of days left in the week, and the week never exceeds five daily amounts', function (string $day, int $most): void {
    // Owner's table (2026-12-10): Monday 5, Tuesday 4, Wednesday 3, Thursday 2, Friday 1.
    $allowed = 0;
    for ($i = 0; $i < 7; $i++) {
        $result = ($this->scan)($day.' 12:'.str_pad((string) ($i * 2), 2, '0', STR_PAD_LEFT));
        $allowed += $result['allowed'] ? 1 : 0;
    }

    expect($allowed)->toBe($most)
        ->and((float) CafeteriaTransaction::query()->sum('subsidy_amount_applied'))->toBe(40.0 * $most)
        ->and((float) CafeteriaTransaction::query()->sum('subsidy_amount_applied'))->toBeLessThanOrEqual(40.0 * 5);
})->with([
    'Monday' => ['2026-12-07', 5],
    'Tuesday' => ['2026-12-08', 4],
    'Wednesday' => ['2026-12-09', 3],
    'Thursday' => ['2026-12-10', 2],
    'Friday' => ['2026-12-11', 1],
]);

test('a card read again within a minute of a meal is ignored, at any cafeteria, and charges nothing', function (): void {
    $first = ($this->scan)('2026-12-07 12:00:00');
    $reread = ($this->scan)('2026-12-07 12:00:03');                        // the camera restarted
    $elsewhere = app(CafeteriaQrScanService::class)->process($this->card, $this->s->branch, Carbon::parse('2026-12-07 12:00:40'));

    expect($first['allowed'])->toBeTrue()
        ->and($reread['allowed'])->toBeFalse()
        ->and($reread['denial_reason'])->toBe('repeat_scan_too_soon')
        ->and($reread['denial_message'])->toBe(__('cafeteria-policy.denial.repeat_scan_too_soon'))
        ->and($elsewhere['denial_reason'])->toBe('repeat_scan_too_soon')
        ->and(CafeteriaTransaction::query()->count())->toBe(1);

    // After the minute the normal rule applies: a second scan takes Tuesday.
    expect(($this->scan)('2026-12-07 12:01:05')['consumed_dates'])->toBe(['2026-12-08']);
});

test('a resent scan request still gets its original answer', function (): void {
    $nonce = (string) Str::uuid();
    $first = app(CafeteriaQrScanService::class)->process($this->card, $this->s->main, Carbon::parse('2026-12-07 12:00:00'), options: ['scan_nonce' => $nonce]);
    $again = app(CafeteriaQrScanService::class)->process($this->card, $this->s->main, Carbon::parse('2026-12-07 12:00:02'), options: ['scan_nonce' => $nonce]);

    expect($again['allowed'])->toBeTrue()->and($again['duplicate'])->toBeTrue()
        ->and($again['transaction']->id)->toBe($first['transaction']->id);
});
