<?php

declare(strict_types=1);

namespace Modules\Pay\Http\Controllers;

use App\Backbone\Contracts\FloatingStatus;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pay\Application\Services\MonthlyPayCalculator;
use Modules\Pay\Application\Services\PayAccess;
use Modules\Pay\Application\Services\PaySettings;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;

/**
 * Pay totals per institution in the reader's scope (ADR 0054, decision 8):
 * how many employees have a pay line today, the basic salaries, the
 * allowances, the gross and, once the rates are entered, the net. No
 * individual figure leaves this page.
 */
class ReportController extends Controller
{
    public function __construct(private readonly PayAccess $access, private readonly MonthlyPayCalculator $calculator, private readonly PaySettings $settings) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('pay.reports.view'), 403);
        $today = EmployeePayController::today();

        $records = $this->access->constrainRecords(EmployeePayRecord::query()->covering($today), $user, 'employee_pay_records.organization_id')
            ->orderByDesc('effective_from')->get()->unique('employee_id');
        $allowances = EmployeeAllowance::query()->whereIn('employee_id', $records->pluck('employee_id'))->covering($today)->with('type')->get()->groupBy('employee_id');
        // Floating employees are paid the salary without allowances (ADR 0071).
        $floating = array_flip(app(FloatingStatus::class)->floatingAmong($records->pluck('employee_id')->map(fn ($id): string => (string) $id)->all(), $today));

        $totals = [];
        foreach ($records as $record) {
            $estimate = $this->calculator->estimate((float) $record->basic_salary, isset($floating[$record->employee_id]) ? collect() : $allowances->get($record->employee_id, collect()));
            $row = &$totals[$record->organization_id];
            $row ??= ['organization_id' => $record->organization_id, 'employees' => 0, 'basic' => 0.0, 'allowances' => 0.0, 'gross' => 0.0, 'net' => 0.0];
            $row['employees']++;
            $row['basic'] += (float) $estimate['basic'];
            $row['allowances'] += (float) $estimate['allowances_total'];
            $row['gross'] += (float) $estimate['gross'];
            $row['net'] += $estimate['net'] === null ? 0.0 : (float) $estimate['net'];
            unset($row);
        }
        $names = Organization::query()->whereIn('id', array_keys($totals))->get(['id', 'name_en', 'name_am'])->keyBy('id');
        $ratesSet = $this->settings->ratesSet();

        $rows = collect($totals)->map(fn (array $row): array => [
            'organization' => $names->has($row['organization_id'])
                ? ['id' => $row['organization_id'], 'name_en' => $names[$row['organization_id']]->name_en, 'name_am' => $names[$row['organization_id']]->name_am]
                : ['id' => $row['organization_id'], 'name_en' => null, 'name_am' => null],
            'employees' => $row['employees'],
            'basic' => MonthlyPayCalculator::money($row['basic']),
            'allowances' => MonthlyPayCalculator::money($row['allowances']),
            'gross' => MonthlyPayCalculator::money($row['gross']),
            'net' => $ratesSet ? MonthlyPayCalculator::money($row['net']) : null,
        ])->sortBy(fn (array $row) => $row['organization']['name_en'] ?? '')->values()->all();

        return Inertia::render('modules/pay/Reports', [
            'payTotals' => $rows,
            'payGrand' => [
                'employees' => array_sum(array_column($totals, 'employees')),
                'basic' => MonthlyPayCalculator::money((float) array_sum(array_column($totals, 'basic'))),
                'allowances' => MonthlyPayCalculator::money((float) array_sum(array_column($totals, 'allowances'))),
                'gross' => MonthlyPayCalculator::money((float) array_sum(array_column($totals, 'gross'))),
                'net' => $ratesSet ? MonthlyPayCalculator::money((float) array_sum(array_column($totals, 'net'))) : null,
            ],
            'payRatesSet' => $ratesSet,
            'today' => $today,
        ]);
    }
}
