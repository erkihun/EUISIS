<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeSelfServiceResource;
use App\Models\Employee;
use App\Models\EmployeeCorrectionRequest;
use App\Models\User;
use App\Services\Calendar\WorkCalendarService;
use App\Services\Employees\EmployeeGradeResolver;
use App\Support\Features;
use App\Support\NotificationPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Cafeteria\Contracts\EmployeeCafeteriaActivity;
use Modules\DailyWork\Contracts\Data\DailyActivityRoles;
use Modules\DailyWork\Contracts\EmployeeDailyWork;
use Modules\Discipline\Contracts\DisciplineCases;
use Modules\Entitlements\Contracts\Data\EntitlementStatus;
use Modules\Entitlements\Contracts\ReadModels\ServiceTransactionRecord;
use Modules\Entitlements\Contracts\ReadModels\ServiceTypeRecord;
use Modules\Grievance\Contracts\CommitteeSeats;
use Modules\IdCards\Contracts\EmployeeCards;
use Modules\Leave\Contracts\EmployeeLeaveSummary;
use Modules\Pay\Contracts\EmployeePayLookup;
use Modules\Performance\Contracts\EmployeePerformance;
use Modules\Transfer\Contracts\EmployeeTransferActivity;
use Modules\Transport\Contracts\EmployeeTransportActivity;
use Throwable;

class EmployeePortalController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $employee = $user->employee;

        if ($employee === null) {
            return Inertia::render('Employee/Portal', [
                'employee' => null,
                'assignment' => null,
                'id_card' => null,
                'entitlements' => [],
                'transfer_apps' => [],
                'open_announcements' => [],
                'daily_activity' => null,
                'performance' => null,
                'notifications' => ['unread' => 0, 'latest' => []],
                'pending_requests' => 0,
                'holidays' => [],
                'requests' => [],
                'leave' => null,
                'pay' => null,
                'committee_work' => null,
                // Officer roles without dashboard access land here too. For them a
                // missing employee record is expected, so the page does not send
                // them to HR; any role besides Employee marks a staff account.
                'staff_account' => $user->getRoleNames()->contains(fn (string $role): bool => $role !== DailyActivityRoles::EMPLOYEE_ROLE),
            ]);
        }

        $employee->loadMissing([
            'currentAssignment.organization',
            'currentAssignment.position',
            'currentAssignment.organizationUnit',
        ]);

        $assignment = $employee->currentAssignment;

        // ── ID Card ───────────────────────────────────────────────────────────
        $idCard = app(EmployeeCards::class)->current((string) $employee->id);

        $idCardData = null;
        if ($idCard) {
            $idCardData = [
                'card_number' => $idCard->cardNumber,
                'status' => $idCard->status,
                'expires_at' => $idCard->expiresAt,
                'activated_at' => $idCard->activatedAt,
                'is_active' => $idCard->isActive,
                // A reprint flag never invalidates the card; it only asks for a new print.
                'reprint_required' => $idCard->reprintRequired,
                'issued_at' => $idCard->issuedAt,
            ];
        }

        // ── Entitlements ──────────────────────────────────────────────────────
        $entitlements = $employee->entitlements()
            ->with('serviceType:id,name_en,name_am,code')
            ->where('status', 'active')
            ->whereDate('effective_from', '<=', now())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()))
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'service' => $e->serviceType?->name_en,
                'service_am' => $e->serviceType?->name_am,
                'service_code' => $e->serviceType?->code,
                'quota_limit' => $e->quota_limit,
                'quota_used' => $e->quota_used,
                'effective_from' => $e->effective_from?->toDateString(),
                'effective_to' => $e->effective_to?->toDateString(),
            ])
            ->all();
        if (! collect($entitlements)->contains('service_code', 'cafeteria')
            && ($cafeteria = $this->cafeteriaServingEmployee($employee->id, Carbon::today())) !== null) {
            $entitlements[] = collect($cafeteria)->only(['id', 'service', 'service_am', 'service_code', 'effective_from', 'effective_to'])
                ->merge(['quota_limit' => null, 'quota_used' => null])->all();
        }

        // ── Transfer applications and open announcements ─────────────────────
        $transfers = app(EmployeeTransferActivity::class)->forEmployee($employee->id);

        return Inertia::render('Employee/Portal', [
            'portal_labels' => ['en' => trans('employee-portal', [], 'en'), 'am' => trans('employee-portal', [], 'am')],
            'employee' => (new EmployeeSelfServiceResource($employee))->resolve($request),
            'assignment' => $assignment ? [
                'organization' => $assignment->organization?->name_en,
                'organization_am' => $assignment->organization?->name_am,
                'organization_unit' => $assignment->organizationUnit?->name_en,
                'organization_unit_am' => $assignment->organizationUnit?->name_am,
                'position' => $assignment->position?->title_en,
                'position_am' => $assignment->position?->title_am,
                // The grade the employee is paid on when a pay line exists (ADR 0054, decision 11).
                'grade_level' => app(EmployeeGradeResolver::class)->resolve($employee)['grade'],
                'effective_from' => $assignment->effective_from?->toDateString(),
                'status' => $assignment->assignment_status?->value,
            ] : null,
            'id_card' => $idCardData,
            'entitlements' => $entitlements,
            'transfer_apps' => $transfers['applications'],
            'open_announcements' => $transfers['open_announcements'],
            'daily_activity' => $this->dailyActivitySummary($user, $employee),
            'performance' => app(EmployeePerformance::class)->portalSummary($user, $employee->id),
            'notifications' => [
                'unread' => $user->unreadNotifications()->count(),
                'latest' => $user->notifications()->latest()->limit(3)->get()
                    ->map(fn ($notification) => NotificationPresenter::present($notification, NotificationPresenter::locale($request)))
                    ->all(),
            ],
            'holidays' => $this->upcomingHolidays(),
            'requests' => EmployeeCorrectionRequest::query()
                ->where('employee_id', $employee->id)
                ->latest()
                ->limit(3)
                ->get()
                // Field key and status only: never the requested value.
                ->map(fn (EmployeeCorrectionRequest $request) => [
                    'id' => $request->id,
                    'field' => $request->field,
                    'status' => $request->status,
                    'created_at' => $request->created_at?->toDateString(),
                ])
                ->all(),
            'pending_requests' => EmployeeCorrectionRequest::query()
                ->where('employee_id', $employee->id)
                ->where('status', 'pending')
                ->count(),
            'leave' => $this->leaveSummary($user, $employee),
            'pay' => $this->paySummary($user, $employee),
            'committee_work' => $this->committeeWork($user, $employee),
        ]);
    }

    /**
     * Own leave at a glance (ADR 0039): balances, requests waiting for a
     * decision and the next approved leave. Null when the module is off or the
     * account may not see its own leave.
     *
     * @return array<string, mixed>|null
     */
    private function leaveSummary(User $user, Employee $employee): ?array
    {
        if (! Features::enabled('leave') || ! $user->can('leave.view_own')) {
            return null;
        }

        try {
            return app(EmployeeLeaveSummary::class)->forEmployee((string) $employee->id, app(EmployeeDailyWork::class)->today());
        } catch (Throwable $exception) {
            Log::warning('Employee dashboard leave panel unavailable', ['employee_id' => $employee->id, 'exception' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * Own basic salary today (ADR 0054). Null when the module is off, the
     * account may not see its own pay, or no pay line covers today.
     *
     * @return array{basic_salary: string, currency: string, grade: ?string, step_no: ?int}|null
     */
    private function paySummary(User $user, Employee $employee): ?array
    {
        if (! Features::enabled('pay') || ! $user->can('pay.view_own')) {
            return null;
        }

        try {
            $figure = app(EmployeePayLookup::class)->basicSalaryOn((string) $employee->id, app(EmployeeDailyWork::class)->today());
        } catch (Throwable $exception) {
            Log::warning('Employee dashboard pay panel unavailable', ['employee_id' => $employee->id, 'exception' => $exception->getMessage()]);

            return null;
        }

        return $figure === null ? null : [
            'basic_salary' => $figure->basicSalary,
            'currency' => $figure->currency,
            'grade' => $figure->grade,
            'step_no' => $figure->stepNo,
        ];
    }

    /**
     * Committee work (ADR 0043): the committees the employee serves on and
     * the cases now before them as a member. Null when they serve on none.
     *
     * @return array<string, mixed>|null
     */
    private function committeeWork(User $user, Employee $employee): ?array
    {
        try {
            $seats = app(CommitteeSeats::class);
            // Serving seats, and seats on a committee still awaiting approval (shown as such).
            $committees = array_values(array_filter($seats->membershipsOf((string) $employee->id), fn (array $m): bool => $m['serving'] || ($m['seat_active'] && $m['committee_status'] === 'pending_approval')));
            if ($committees === []) {
                return null;
            }
            $grievance = $seats->openGrievanceCasesOf($user);
            $discipline = app(DisciplineCases::class)->seatedOpenCasesOf((string) $employee->id);
        } catch (Throwable $exception) {
            Log::warning('Employee dashboard committee panel unavailable', ['employee_id' => $employee->id, 'exception' => $exception->getMessage()]);

            return null;
        }

        $cases = collect($grievance)
            ->map(fn (array $c): array => ['id' => $c['id'], 'kind' => 'grievance', 'number' => $c['reference_number'], 'committee_id' => $c['committee_id'] ?? null, 'role' => $c['role'], 'due_at' => $c['due_at']])
            ->concat(collect($discipline)->map(fn (array $c): array => ['id' => $c['id'], 'kind' => 'discipline', 'number' => $c['case_number'], 'committee_id' => $c['committee_id'], 'role' => $c['role'], 'due_at' => null]))
            ->sortBy(fn (array $c): string => $c['due_at'] ?? '9999');

        return [
            'committees' => collect($committees)->unique('committee_id')->map(fn (array $m): array => [
                'id' => $m['committee_id'],
                'name_en' => $m['committee_name_en'],
                'name_am' => $m['committee_name_am'],
                'type' => $m['committee_type'],
                'role' => $m['role'],
                'serving' => $m['serving'],
                'open_cases' => $cases->where('committee_id', $m['committee_id'])->count(),
            ])->values()->all(),
            'open_cases' => $cases->count(),
            'cases' => $cases->take(5)->values()->all(),
        ];
    }

    /**
     * The next public holidays from the shared holiday calendar (recurring
     * Gregorian and Ethiopian holidays included), for planning ahead.
     *
     * @return array<int, array{date: string, name_en: string, name_am: ?string}>
     */
    private function upcomingHolidays(): array
    {
        try {
            $today = Carbon::parse(app(EmployeeDailyWork::class)->today());
            $holidays = app(WorkCalendarService::class)->holidaysBetween($today, $today->copy()->addDays(120));

            return collect($holidays)
                ->map(fn (array $holiday, string $date): array => ['date' => $date, ...$holiday])
                ->values()
                ->take(4)
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Daily activity figures for the dashboard: today's state, this week's
     * days and the counts that call for action. Null when the account may not
     * use Daily Activity, so the dashboard simply leaves the panel out.
     *
     * @return array<string, mixed>|null
     */
    private function dailyActivitySummary(User $user, Employee $employee): ?array
    {
        if (! $user->can('daily_activities.view_own')) {
            return null;
        }

        try {
            return app(EmployeeDailyWork::class)->dashboard((string) $employee->id);
        } catch (Throwable $exception) {
            Log::warning('Employee dashboard daily activity panel unavailable', [
                'employee_id' => $employee->id,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    public function myEntitlements(Request $request): Response
    {
        $user = $request->user();
        $employee = $user->employee;

        if ($employee === null) {
            return Inertia::render('Employee/MyEntitlements', [
                'entitlements' => [],
                'has_employee' => false,
            ]);
        }

        $today = Carbon::today();

        $entitlements = $employee->entitlements()
            ->with(['serviceType:id,name_en,name_am,code', 'serviceProvider:id,name,code'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('effective_from')
            ->get()
            ->map(function ($e) use ($employee, $today) {
                $base = [
                    'id' => $e->id,
                    'status' => $e->status,
                    'service' => $e->serviceType?->name_en,
                    'service_am' => $e->serviceType?->name_am,
                    'service_code' => $e->serviceType?->code,
                    'provider' => $e->serviceProvider?->name,
                    'quota_limit' => $e->quota_limit,
                    'quota_used' => $e->quota_used,
                    'effective_from' => $e->effective_from?->toDateString(),
                    'effective_to' => $e->effective_to?->toDateString(),
                    'activity' => null,
                ];

                if ($e->status !== EntitlementStatus::Active) {
                    return $base;
                }

                $isCafeteria = $e->serviceType?->code === 'cafeteria';
                $isTransport = $e->serviceType?->code === 'transport';

                // Set a non-null empty shell matching the full structure so the
                // component never crashes even when the real build throws.
                $base['activity'] = $isCafeteria
                    ? [
                        'type' => 'cafeteria',
                        'daily' => ['date' => $today->toDateString(), 'consumed' => false, 'subsidy' => 0.0],
                        'weekly' => [
                            'week_start' => $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
                            'week_end' => $today->copy()->startOfWeek(Carbon::MONDAY)->addDays(4)->toDateString(),
                            'days_consumed' => 0,
                            'days_total' => 5,
                            'days_remaining' => 0,
                            'subsidy_used' => 0.0,
                            'subsidy_remaining' => null,
                            'daily_rate' => null,
                            'balance' => 0.0,
                            'pending' => 0.0,
                        ],
                        'monthly' => ['label' => $today->format('F Y'), 'month' => (int) $today->format('n'), 'year' => (int) $today->format('Y'), 'days_consumed' => 0, 'working_days' => 0, 'subsidy_used' => 0.0],
                        'yearly' => ['year' => (int) $today->format('Y'), 'days_consumed' => 0, 'subsidy_used' => 0.0],
                        'employee' => [
                            'id' => $employee->id,
                            'name' => $employee->full_name,
                            'number' => $employee->employee_number,
                        ],
                        'today' => $today->toDateString(),
                        'consumed' => (object) [],
                        'holidays' => [],
                        'window_start' => $today->copy()->subMonths(13)->startOfMonth()->toDateString(),
                        'window_end' => $today->copy()->addMonth()->endOfMonth()->toDateString(),
                        'transactions' => [],
                    ]
                    : ($isTransport
                        ? ['type' => 'transport', 'passes' => [], 'rides_this_month' => 0, 'transactions' => []]
                        : ['type' => 'service', 'transactions' => []]);

                try {
                    $base['activity'] = $isCafeteria
                        ? app(EmployeeCafeteriaActivity::class)->forEmployee($employee->id, $today)
                        : ($isTransport
                            ? app(EmployeeTransportActivity::class)->forEmployee($employee->id, $today)->toArray()
                            : $this->buildServiceActivity($employee->id, $e->service_type_id));
                } catch (Throwable $th) {
                    Log::warning('Employee entitlement activity failed', [
                        'entitlement_id' => $e->id,
                        'error' => $th->getMessage(),
                    ]);
                }

                return $base;
            })
            ->all();

        // The cafeteria serves by organization access + approved policy, not
        // by entitlement rows: show its card whenever it serves the employee.
        if (! collect($entitlements)->contains(fn (array $e): bool => $e['service_code'] === 'cafeteria' && $e['status'] === EntitlementStatus::Active)
            && ($cafeteria = $this->cafeteriaServingEmployee($employee->id, $today)) !== null) {
            $activity = null;
            try {
                $activity = app(EmployeeCafeteriaActivity::class)->forEmployee($employee->id, $today);
            } catch (Throwable $th) {
                Log::warning('Employee cafeteria activity failed', ['employee_id' => $employee->id, 'error' => $th->getMessage()]);
            }
            array_unshift($entitlements, [...$cafeteria, 'quota_limit' => null, 'quota_used' => null, 'activity' => $activity]);
        }

        return Inertia::render('Employee/MyEntitlements', [
            'entitlements' => $entitlements,
            'has_employee' => true,
        ]);
    }

    /**
     * The cafeteria card's head when the cafeteria module serves the employee
     * today, in the shape of an entitlement row; null otherwise.
     *
     * @return array<string, mixed>|null
     */
    private function cafeteriaServingEmployee(string $employeeId, Carbon $today): ?array
    {
        try {
            $serving = app(EmployeeCafeteriaActivity::class)->servingCafeteria($employeeId, $today);
        } catch (Throwable $th) {
            Log::warning('Employee cafeteria standing unavailable', ['employee_id' => $employeeId, 'error' => $th->getMessage()]);

            return null;
        }
        if ($serving === null) {
            return null;
        }

        $type = ServiceTypeRecord::query()->where('code', 'cafeteria')->first(['name_en', 'name_am']);

        return [
            'id' => 'cafeteria-policy',
            'status' => EntitlementStatus::Active,
            'service' => $type?->name_en ?? 'Cafeteria',
            'service_am' => $type?->name_am ?? 'ካፌቴሪያ',
            'service_code' => 'cafeteria',
            'provider' => app()->getLocale() === 'am' ? ($serving['cafeteria_am'] ?: $serving['cafeteria_en']) : ($serving['cafeteria_en'] ?: $serving['cafeteria_am']),
            'effective_from' => $serving['effective_from'],
            'effective_to' => $serving['effective_to'],
        ];
    }

    private function buildServiceActivity(string $employeeId, ?string $serviceTypeId): array
    {
        $txns = ServiceTransactionRecord::query()
            ->where('employee_id', $employeeId)
            ->when($serviceTypeId, fn ($q) => $q->where('service_type_id', $serviceTypeId))
            ->with('serviceType:id,name_en,name_am', 'serviceProvider:id,name')
            ->orderByDesc('occurred_at')
            ->limit(15)
            ->get()
            ->map(fn ($t) => [
                'date' => $this->formatNullableDate($t->occurred_at),
                'time' => $this->formatNullableTime($t->occurred_at),
                'service' => $t->serviceType?->name_en,
                'service_am' => $t->serviceType?->name_am,
                'provider' => $t->serviceProvider?->name,
                'amount' => $t->amount !== null ? (float) $t->amount : null,
                'status' => $t->status?->value ?? $t->status,
            ])
            ->all();

        return [
            'type' => 'service',
            'transactions' => $txns,
        ];
    }

    private function formatNullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->toDateString();
        }

        return Carbon::parse($value)->toDateString();
    }

    private function formatNullableTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->format('H:i');
        }

        if (is_string($value) && preg_match('/^\d{2}:\d{2}/', $value) === 1) {
            return substr($value, 0, 5);
        }

        return Carbon::parse($value)->format('H:i');
    }
}
