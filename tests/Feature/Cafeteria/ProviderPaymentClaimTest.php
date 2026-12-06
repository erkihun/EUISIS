<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\Cafeteria\Application\Actions\ReverseCafeteriaTransactionAction;
use Modules\Cafeteria\Application\Services\CafeteriaQrScanService;
use Modules\Cafeteria\Application\Services\ProviderPaymentClaimService;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Tests\Support\CafeteriaScenario;

it('takes a reversed meal out of the payment claim once, not twice', function (): void {
    $s = CafeteriaScenario::make();
    $organization = $s->organization('Organization 1');
    $s->enroll($organization, '120.00', $s->main);
    [, $a] = $s->employee($organization);
    [, $b] = $s->employee($organization);

    $scans = app(CafeteriaQrScanService::class);
    $first = $scans->process($a, $s->main, Carbon::parse('2026-09-21 12:00'));
    $scans->process($b, $s->main, Carbon::parse('2026-09-21 12:05'));

    app(ReverseCafeteriaTransactionAction::class)->execute(
        $first['transaction'],
        User::factory()->create(),
        'Wrong person scanned',
    );

    $summary = app(ProviderPaymentClaimService::class)->summary(
        $s->main,
        CafeteriaTransaction::query()->where('cafeteria_provider_id', $s->main->id),
        ['start_date' => '2026-09-01', 'end_date' => '2026-09-30'],
    );

    expect($summary['accepted_transactions'])->toBe(1)
        ->and($summary['total_subsidy_payable'])->toEqual(120.0)
        ->and($summary['reversal_amount'])->toEqual(120.0)
        ->and($summary['net_payable_amount'])->toEqual(120.0);
});
