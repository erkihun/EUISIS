<?php

declare(strict_types=1);

namespace Modules\Pay\Http\Controllers\Employee;

use App\Backbone\Contracts\FloatingStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pay\Application\Services\MonthlyPayCalculator;
use Modules\Pay\Application\Services\PayAccess;
use Modules\Pay\Application\Services\PayPresenter;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Http\Controllers\EmployeePayController;

/**
 * My Portal > My pay: the signed-in employee's own salary, allowances and
 * monthly estimate. No route here accepts an employee id.
 */
class MyPayController extends Controller
{
    public function __construct(private readonly PayAccess $access, private readonly PayPresenter $presenter, private readonly MonthlyPayCalculator $calculator) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('pay.view_own'), 403);
        $employee = $this->access->employeeOf($user);
        $today = EmployeePayController::today();

        $history = $employee === null ? collect() : EmployeePayRecord::query()->where('employee_id', $employee->id)
            ->with(['organization:id,name_en,name_am', 'scale:id,name'])->orderByDesc('effective_from')->get();
        $current = $history->first(fn (EmployeePayRecord $r) => $r->effective_from->toDateString() <= $today && ($r->effective_to === null || $r->effective_to->toDateString() >= $today));
        $allowances = $employee === null ? collect() : EmployeeAllowance::query()->where('employee_id', $employee->id)->with('type')->orderByDesc('effective_from')->get();
        $currentAllowances = $allowances->filter(fn (EmployeeAllowance $a) => $a->effective_from->toDateString() <= $today && ($a->effective_to === null || $a->effective_to->toDateString() >= $today));
        $basic = $current === null ? null : (float) $current->basic_salary;
        // A floating employee is paid the salary without allowances (ADR 0071).
        $isFloating = $employee !== null && app(FloatingStatus::class)->isFloatingOn((string) $employee->id, $today);

        return Inertia::render('modules/pay/MyPay', [
            'hasEmployee' => $employee !== null,
            'payEmployee' => $this->presenter->employee($employee),
            'payCurrent' => $current === null ? null : $this->presenter->record($current),
            'payEstimate' => $current === null ? null : $this->calculator->estimate($basic ?? 0.0, $isFloating ? collect() : $currentAllowances),
            'payAllowancesSuspended' => $isFloating,
            'payRecords' => $history->map(fn (EmployeePayRecord $r) => $this->presenter->record($r))->values()->all(),
            'payAllowances' => $allowances->map(fn (EmployeeAllowance $a) => $this->presenter->allowance($a, $basic))->values()->all(),
            'today' => $today,
        ]);
    }
}
