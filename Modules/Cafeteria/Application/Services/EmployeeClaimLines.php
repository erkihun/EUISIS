<?php

declare(strict_types=1);

namespace Modules\Cafeteria\Application\Services;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Modules\Cafeteria\Domain\Enums\CafeteriaTransactionStatus;
use Modules\Cafeteria\Domain\Models\CafeteriaProvider;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;

/**
 * The billing view of a period: one line per employee per cafeteria, summing that
 * employee's accepted scans. A payment claim lists these lines; every scan keeps its own
 * transaction number and stays listed in the system (the Transactions page and the
 * transaction export). Rejected and reversed scans are not billed, so they are left out.
 */
final class EmployeeClaimLines
{
    /**
     * @param  Builder<CafeteriaTransaction>  $query  the filtered transactions of the period
     * @return list<array{employee_id: ?string, employee_number: string, employee_name: string, institution: ?string, organization_unit: ?string, position: ?string, provider_id: string, provider: ?CafeteriaProvider, scans: int, consumed_days: int, first_date: ?string, last_date: ?string, meal_amount: float, subsidy_amount: float, employee_payable_amount: float, deduction_amount: float}>
     */
    public function lines(Builder $query): array
    {
        $groups = (clone $query)->withoutEagerLoads()->reorder()->toBase()
            ->where('status', CafeteriaTransactionStatus::Accepted->value)
            ->select('employee_id', 'cafeteria_provider_id')
            ->selectRaw('COUNT(*) AS scans')
            ->selectRaw('COALESCE(SUM(consumed_days_count), 0) AS consumed_days')
            ->selectRaw('MIN(transaction_date) AS first_date')
            ->selectRaw('MAX(transaction_date) AS last_date')
            ->selectRaw('COALESCE(SUM(meal_amount), 0) AS meal_amount')
            ->selectRaw('COALESCE(SUM(subsidy_amount_applied), 0) AS subsidy_amount')
            ->selectRaw('COALESCE(SUM(employee_payable_amount), 0) AS employee_payable_amount')
            ->selectRaw('COALESCE(SUM(deduction_amount), 0) AS deduction_amount')
            ->groupBy('employee_id', 'cafeteria_provider_id')
            ->get();

        $employees = Employee::query()
            ->with(['currentAssignment.organization', 'currentAssignment.organizationUnit', 'currentAssignment.position'])
            ->whereIn('id', $groups->pluck('employee_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');
        $providers = CafeteriaProvider::query()->whereIn('id', $groups->pluck('cafeteria_provider_id')->unique()->all())->get()->keyBy('id');

        return $groups
            ->map(function (object $g) use ($employees, $providers): array {
                $employee = $employees->get($g->employee_id);
                $assignment = $employee?->currentAssignment;

                return [
                    'employee_id' => $g->employee_id,
                    'employee_number' => (string) ($employee?->employee_number ?? ''),
                    'employee_name' => (string) ($employee?->full_name ?? ''),
                    'institution' => $assignment?->organization?->name_en,
                    'organization_unit' => $assignment?->organizationUnit?->name_en,
                    'position' => $assignment?->position?->title_en,
                    'provider_id' => (string) $g->cafeteria_provider_id,
                    'provider' => $providers->get($g->cafeteria_provider_id),
                    'scans' => (int) $g->scans,
                    'consumed_days' => (int) $g->consumed_days,
                    'first_date' => $g->first_date ? substr((string) $g->first_date, 0, 10) : null,
                    'last_date' => $g->last_date ? substr((string) $g->last_date, 0, 10) : null,
                    'meal_amount' => round((float) $g->meal_amount, 2),
                    'subsidy_amount' => round((float) $g->subsidy_amount, 2),
                    'employee_payable_amount' => round((float) $g->employee_payable_amount, 2),
                    'deduction_amount' => round((float) $g->deduction_amount, 2),
                ];
            })
            ->sortBy(fn (array $line): string => $line['employee_name'].'|'.$line['employee_number'].'|'.$line['provider_id'])
            ->values()
            ->all();
    }
}
