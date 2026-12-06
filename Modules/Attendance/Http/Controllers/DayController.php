<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Attendance\Application\Services\AttendanceAccess;
use Modules\Attendance\Application\Services\AttendanceClock;
use Modules\Attendance\Application\Services\AttendanceCorrections;
use Modules\Attendance\Application\Services\AttendancePresenter;
use Modules\Attendance\Application\Services\AttendanceSettings;
use Modules\Attendance\Contracts\Data\AttendanceStatus;
use Modules\Attendance\Domain\Models\AttendanceDay;
use Modules\Attendance\Http\Requests\CorrectionRequest;
use Modules\Attendance\Http\Support\AttendancePeriod;
use Modules\Attendance\Http\Support\EmployeeAttendanceView;

/** Attendance > Daily register, and one employee's days (ADR 0062). */
class DayController extends Controller
{
    public function __construct(
        private readonly AttendanceAccess $access,
        private readonly AttendanceClock $clock,
        private readonly AttendancePresenter $presenter,
        private readonly AttendanceSettings $settings,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->access->canSeeOthers($user), 403);

        $today = $this->clock->today();
        $date = AttendancePeriod::date($request->query('date')) ?? $today;
        $date = $date > $today ? $today : $date;
        $status = AttendanceStatus::tryFrom((string) $request->query('status', ''));
        $organization = is_string($request->query('organization')) && Str::isUuid($request->query('organization')) ? $request->query('organization') : '';
        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';

        $base = fn (): Builder => $this->access->constrain(AttendanceDay::query(), $user)
            ->whereDate('work_date', $date)
            ->when($organization !== '', fn (Builder $q) => $q->where('organization_id', $organization))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->whereHas('employee', fn (Builder $e) => $e->where(fn (Builder $w) => $w->whereLike('employee_number', $like, caseSensitive: false)->orWhereLike('full_name', $like, caseSensitive: false)->orWhereLike('name_en', $like, caseSensitive: false)));
            });

        $counts = $base()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->map(fn ($n): int => (int) $n);
        $days = $base()->with(['employee', 'organization:id,name_en,name_am', 'organizationUnit:id,name_en,name_am'])
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status->value))
            ->orderByRaw("case status when 'absent' then 0 when 'incomplete' then 1 when 'late' then 2 else 3 end")
            ->orderBy('employee_id')
            ->paginate(50)->withQueryString();

        return Inertia::render('modules/attendance/Days', [
            'attendanceRegister' => $days->through(fn (AttendanceDay $day): array => [
                ...$this->presenter->day($day),
                'employee' => $this->presenter->employee($day->employee),
                'organization' => $this->presenter->organization($day->organization),
                'unit' => $day->organizationUnit === null ? null : ['name_en' => $day->organizationUnit->name_en, 'name_am' => $day->organizationUnit->name_am],
            ]),
            'attendanceCounts' => (object) $counts->all(),
            'attendanceFilters' => ['date' => $date, 'status' => $status?->value ?? '', 'organization' => $organization, 'search' => $search],
            'attendanceOrganizations' => $this->organizationsFor($user),
            'attendanceToday' => $today,
        ]);
    }

    public function show(Request $request, Employee $employee, EmployeeAttendanceView $view, AttendanceCorrections $corrections): Response
    {
        $user = $request->user();
        $assignment = $employee->currentAssignment;
        abort_unless($this->access->canSee($user, $employee->id, $assignment?->organization_id, $assignment?->organization_unit_id), 403);

        $period = AttendancePeriod::from($request, $this->clock->today());
        $setting = $this->settings->for($assignment?->organization_id);
        $canRecord = $this->access->canRecordFor($user, $employee->id, $assignment?->organization_id) && $setting->enabled && $setting->starts_on !== null;

        return Inertia::render('modules/attendance/EmployeeDays', [
            ...$view->props($employee, $period, $user),
            'attendanceOrganization' => $this->presenter->organization($assignment?->organization),
            'attendanceTracked' => $setting->enabled && $setting->starts_on !== null,
            'attendanceCan' => [
                'record' => $canRecord,
                'earliest' => $canRecord ? $setting->starts_on?->toDateString() : null,
                'today' => $this->clock->today(),
            ],
        ]);
    }

    public function record(CorrectionRequest $request, Employee $employee, AttendanceCorrections $corrections): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canRecordFor($user, $employee->id, $employee->currentAssignment?->organization_id), 403);

        $corrections->record($employee, $request->correction(), $user, $request);

        return back()->with('success', __('attendance::messages.flash.correction_recorded'));
    }

    /** @return list<array{id: string, name_en: string|null, name_am: string|null}> */
    private function organizationsFor(User $user): array
    {
        if (! $user->can('attendance.view_org')) {
            return [];
        }
        $allowed = $this->access->organizationsFor($user, 'attendance.view_org');
        $tracked = $this->settings->trackedOrganizationIds();

        return Organization::query()->whereIn('id', $tracked)
            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('id', $allowed))
            ->orderBy('name_am')->get(['id', 'name_en', 'name_am'])
            ->map(fn (Organization $org): array => ['id' => (string) $org->id, 'name_en' => $org->name_en, 'name_am' => $org->name_am])->values()->all();
    }
}
