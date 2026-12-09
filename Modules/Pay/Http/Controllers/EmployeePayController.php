<?php

declare(strict_types=1);

namespace Modules\Pay\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Backbone\Contracts\FloatingStatus;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pay\Application\Services\MonthlyPayCalculator;
use Modules\Pay\Application\Services\PayAccess;
use Modules\Pay\Application\Services\PayPresenter;
use Modules\Pay\Application\Services\PayRecordService;
use Modules\Pay\Application\Services\PaySettings;
use Modules\Pay\Domain\Enums\PayRecordReason;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Domain\Models\PayAllowanceType;
use Modules\Pay\Domain\Models\PayScale;

/**
 * The pay of the employees in the officer's scope: the register, one
 * employee's lines and allowances, and the forms that open a new line or
 * allowance (ADR 0054). Every figure is shown only inside the officer's
 * organization scope; nobody records their own pay.
 */
class EmployeePayController extends Controller
{
    public function __construct(
        private readonly PayAccess $access,
        private readonly PayPresenter $presenter,
        private readonly PayRecordService $records,
        private readonly MonthlyPayCalculator $calculator,
        private readonly PaySettings $settings,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('pay.view_org'), 403);
        $today = self::today();
        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';
        $only = is_string($request->query('only')) ? $request->query('only') : '';

        $query = Employee::query()->where('status', EmployeeStatus::Active->value)
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->where('employee_number', ci_like_operator(), $like)->orWhere('full_name', ci_like_operator(), $like)->orWhere('name_en', ci_like_operator(), $like));
            });
        $this->access->constrainEmployees($query, $user);
        if ($only === 'without_pay') {
            $query->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('employee_pay_records')
                ->whereColumn('employee_pay_records.employee_id', 'employees.id')
                ->whereDate('effective_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today)));
        }
        $page = $query->orderBy('full_name')->paginate(20)->withQueryString();
        $ids = $page->getCollection()->pluck('id')->all();

        $current = EmployeePayRecord::query()->whereIn('employee_id', $ids)->covering($today)->orderByDesc('effective_from')->get()->unique('employee_id')->keyBy('employee_id');
        $allowances = EmployeeAllowance::query()->whereIn('employee_id', $ids)->covering($today)->with('type')->get()->groupBy('employee_id');
        // A floating employee is paid the salary without allowances (ADR 0071).
        $floating = array_flip(app(FloatingStatus::class)->floatingAmong($ids, $today));

        return Inertia::render('modules/pay/Employees', [
            'payEmployees' => $page->through(function (Employee $employee) use ($current, $allowances, $floating): array {
                $record = $current->get($employee->id);
                $estimate = $record === null ? null : $this->calculator->estimate((float) $record->basic_salary, isset($floating[$employee->id]) ? collect() : $allowances->get($employee->id, collect()));

                return [
                    ...(array) $this->presenter->employee($employee),
                    'current' => $record === null ? null : [
                        'grade' => $record->grade, 'step_no' => $record->step_no, 'basic_salary' => MonthlyPayCalculator::money((float) $record->basic_salary),
                        'effective_from' => $record->effective_from->toDateString(),
                        'allowances_total' => $estimate['allowances_total'], 'gross' => $estimate['gross'], 'net' => $estimate['net'],
                    ],
                ];
            }),
            'filters' => ['search' => $search, 'only' => $only],
            'payRatesSet' => $this->settings->ratesSet(),
            'today' => $today,
        ]);
    }

    public function show(Request $request, Employee $employee): Response
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $employee), 403);
        $today = self::today();
        $employee->loadMissing('currentAssignment.organization', 'currentAssignment.position');

        $history = EmployeePayRecord::query()->where('employee_id', $employee->id)->with(['organization:id,name_en,name_am', 'scale:id,name'])
            ->orderByDesc('effective_from')->get();
        $current = $history->first(fn (EmployeePayRecord $r) => $r->effective_from->toDateString() <= $today && ($r->effective_to === null || $r->effective_to->toDateString() >= $today));
        $allowances = EmployeeAllowance::query()->where('employee_id', $employee->id)->with('type')->orderByDesc('effective_from')->get();
        $currentAllowances = $allowances->filter(fn (EmployeeAllowance $a) => $a->effective_from->toDateString() <= $today && ($a->effective_to === null || $a->effective_to->toDateString() >= $today));
        $basic = $current === null ? null : (float) $current->basic_salary;
        // A floating employee is paid the salary without allowances (ADR 0071).
        $isFloating = app(FloatingStatus::class)->isFloatingOn((string) $employee->id, $today);

        $scale = PayScale::query()->inForceOn($today)->with('steps')->orderByDesc('effective_from')->first();

        return Inertia::render('modules/pay/Employee', [
            'payEmployee' => [
                ...(array) $this->presenter->employee($employee),
                'organization' => $employee->currentAssignment?->organization === null ? null : ['id' => $employee->currentAssignment->organization->id, 'name_en' => $employee->currentAssignment->organization->name_en, 'name_am' => $employee->currentAssignment->organization->name_am],
                'position' => $employee->currentAssignment?->position === null ? null : ['title_en' => $employee->currentAssignment->position->title_en, 'title_am' => $employee->currentAssignment->position->title_am, 'grade_level' => $employee->currentAssignment->position->grade_level],
            ],
            'payCurrent' => $current === null ? null : $this->presenter->record($current),
            'payEstimate' => $current === null ? null : $this->calculator->estimate($basic ?? 0.0, $isFloating ? collect() : $currentAllowances),
            'payAllowancesSuspended' => $isFloating,
            'payRecords' => $history->map(fn (EmployeePayRecord $r) => $this->presenter->record($r))->values()->all(),
            'payAllowances' => $allowances->map(fn (EmployeeAllowance $a) => $this->presenter->allowance($a, $basic))->values()->all(),
            'payScale' => $scale === null ? null : $this->presenter->scale($scale, withSteps: true),
            'payTypes' => PayAllowanceType::query()->active()->orderBy('sort_order')->get()->map(fn (PayAllowanceType $t) => $this->presenter->type($t))->all(),
            'payReasons' => array_map(static fn (PayRecordReason $r): string => $r->value, PayRecordReason::cases()),
            'can' => ['manage' => $this->access->canManage($user, $employee)],
            'today' => $today,
        ]);
    }

    public function storeRecord(Request $request, Employee $employee): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManage($user, $employee), 403);
        $data = $request->validate([
            'effective_from' => ['required', 'date'],
            'reason' => ['required', Rule::enum(PayRecordReason::class)],
            'pay_scale_step_id' => ['nullable', 'uuid'],
            'grade' => ['nullable', 'string', 'max:60'],
            'step_no' => ['nullable', 'integer', 'min:0', 'max:99'],
            'basic_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], __('pay::messages.fields'));

        $record = $this->records->openLine($employee, $data, $user);
        $this->audit->execute(AuditEventType::PayRecordOpened, $user, $record, $record->organization_id, null, [
            'employee_id' => $employee->id, 'basic_salary' => $record->basic_salary, 'grade' => $record->grade, 'step_no' => $record->step_no,
            'effective_from' => $record->effective_from->toDateString(), 'reason' => $record->reason->value,
        ]);

        return redirect()->route('pay.employees.show', $employee)->with('success', __('pay::messages.flash.record_opened'));
    }

    public function storeAllowance(Request $request, Employee $employee): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManage($user, $employee), 403);
        $data = $request->validate([
            'allowance_type_id' => ['required', 'uuid'],
            'effective_from' => ['required', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], __('pay::messages.fields'));

        $allowance = $this->records->addAllowance($employee, $data, $user);
        $this->audit->execute(AuditEventType::PayAllowanceChanged, $user, $allowance, $allowance->organization_id, null, [
            'employee_id' => $employee->id, 'allowance_type_id' => $allowance->allowance_type_id, 'amount' => $allowance->amount, 'percent' => $allowance->percent,
            'effective_from' => $allowance->effective_from->toDateString(), 'action' => 'opened',
        ]);

        return redirect()->route('pay.employees.show', $employee)->with('success', __('pay::messages.flash.allowance_saved'));
    }

    public function endAllowance(Request $request, Employee $employee, EmployeeAllowance $allowance): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canManage($user, $employee), 403);
        abort_unless($allowance->employee_id === $employee->id, 404);
        $data = $request->validate(['effective_to' => ['required', 'date']], [], __('pay::messages.fields'));

        $before = $allowance->effective_to?->toDateString();
        $allowance = $this->records->endAllowance($allowance, $data['effective_to']);
        $this->audit->execute(AuditEventType::PayAllowanceChanged, $user, $allowance, $allowance->organization_id, ['effective_to' => $before], [
            'employee_id' => $employee->id, 'effective_to' => $allowance->effective_to?->toDateString(), 'action' => 'ended',
        ]);

        return redirect()->route('pay.employees.show', $employee)->with('success', __('pay::messages.flash.allowance_ended'));
    }

    public static function today(): string
    {
        return Carbon::now('Africa/Addis_Ababa')->toDateString();
    }
}
