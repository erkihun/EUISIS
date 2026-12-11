<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\Cafeteria\Application\Actions\ReverseCafeteriaTransactionAction;
use Modules\Cafeteria\Application\Services\CafeteriaLedgerService;
use Modules\Cafeteria\Application\Services\CafeteriaQrScanService;
use Modules\Cafeteria\Domain\Models\CafeteriaSubsidyLedger;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Tests\Support\CafeteriaScenario;

/*
 * The live ledger on 2026-12-10 read -40, -80, -80, -120 for four 40 ETB
 * lines that should end at -160: lines written in the same second could not
 * be told apart, and a new line continued from the wrong one. Here three
 * scans in the same second write three lines (Wednesday, then Thursday and
 * Friday taken by the second and third scans).
 */
beforeEach(function (): void {
    // One instant for every row: all entries share a created_at, as rows written in the same second do.
    Carbon::setTestNow('2026-12-09 12:30:00'); // Wednesday
    $this->s = CafeteriaScenario::make();
    $this->org = $this->s->organization('Organization 1');
    $this->s->enroll($this->org, '40.00', $this->s->main);
    [$this->employee, $this->card] = $this->s->employee($this->org);

    $scans = app(CafeteriaQrScanService::class);
    // Scan times two minutes apart (a read within a minute of a meal is a mistaken re-read);
    // the rows still share one created_at, since the clock is frozen.
    foreach (['single_day', 'single_day', 'use_remaining_week'] as $second => $mode) {
        $result = $scans->process($this->card, $this->s->main, now()->addMinutes($second * 2), options: ['usage_mode' => $mode]);
        expect($result['allowed'])->toBeTrue()->and($result['subsidy_applied'])->toBe(40.0);
    }
    $this->balances = fn (): array => CafeteriaSubsidyLedger::query()->where('employee_id', $this->employee->id)
        ->pluck('balance_after')->map(fn ($value): string => (string) $value)->sort()->values()->all();
});

afterEach(fn () => Carbon::setTestNow());

test('each ledger line continues from the true balance, also when lines are written in the same second', function (): void {
    expect(CafeteriaSubsidyLedger::query()->count())->toBe(3)
        ->and(($this->balances)())->toBe(['-120.00', '-80.00', '-40.00'])
        ->and(app(CafeteriaLedgerService::class)->getBalance($this->employee))->toBe(-120.0);

    // A reversal gives the subsidy of that scan back.
    app(ReverseCafeteriaTransactionAction::class)->execute(CafeteriaTransaction::query()->firstOrFail(), User::factory()->create());

    expect(app(CafeteriaLedgerService::class)->getBalance($this->employee))->toBe(-80.0)
        ->and((string) CafeteriaSubsidyLedger::query()->where('entry_type', 'reversal')->sole()->balance_after)->toBe('-80.00');
});

test('the correction migration rewrites wrong stored balances and leaves the amounts alone', function (): void {
    // The balances as the old code could store them.
    $rows = CafeteriaSubsidyLedger::query()->orderBy('ledger_date')->orderBy('created_at')->orderBy('id')->get();
    foreach (['-40.00', '-40.00', '-80.00'] as $index => $wrong) {
        CafeteriaSubsidyLedger::query()->whereKey($rows[$index]->id)->update(['balance_after' => $wrong]);
    }
    $migration = require database_path('migrations/2026_12_10_130000_recompute_cafeteria_ledger_balances.php');

    $migration->up();

    $after = CafeteriaSubsidyLedger::query()->orderBy('ledger_date')->orderBy('created_at')->orderBy('id')->get();
    expect($after->map(fn ($row): string => (string) $row->balance_after)->all())->toBe(['-40.00', '-80.00', '-120.00'])
        ->and($after->map(fn ($row): string => (string) $row->amount)->unique()->values()->all())->toBe(['-40.00']);

    // Running it again changes nothing.
    $migration->up();
    expect(($this->balances)())->toBe(['-120.00', '-80.00', '-40.00']);
});
