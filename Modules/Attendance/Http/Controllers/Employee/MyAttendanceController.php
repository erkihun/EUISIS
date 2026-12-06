<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Attendance\Application\Services\AttendanceAccess;
use Modules\Attendance\Application\Services\AttendanceClock;
use Modules\Attendance\Application\Services\AttendanceCorrections;
use Modules\Attendance\Application\Services\AttendanceSettings;
use Modules\Attendance\Domain\Models\AttendanceCorrection;
use Modules\Attendance\Http\Requests\CorrectionRequest;
use Modules\Attendance\Http\Support\AttendancePeriod;
use Modules\Attendance\Http\Support\EmployeeAttendanceView;

/** My Portal > My attendance: the signed-in employee's own days, check-ins and corrections. */
class MyAttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceAccess $access,
        private readonly AttendanceClock $clock,
        private readonly AttendanceCorrections $corrections,
        private readonly AttendanceSettings $settings,
        private readonly EmployeeAttendanceView $view,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('attendance.view_own'), 403);
        $employee = $this->access->employeeOf($user);
        abort_if($employee === null, 403, __('attendance::messages.no_employee'));

        $period = AttendancePeriod::from($request, $this->clock->today());
        $setting = $this->settings->for($employee->currentAssignment?->organization_id);
        $canRequest = $user->can('attendance.request_correction') && $setting->enabled && $setting->starts_on !== null;

        return Inertia::render('modules/attendance/MyAttendance', [
            ...$this->view->props($employee, $period, $user),
            'attendanceTracked' => $setting->enabled && $setting->starts_on !== null,
            'attendanceCan' => [
                'request' => $canRequest,
                'earliest' => $canRequest ? $this->corrections->earliestAskableDate($employee) : null,
                'today' => $this->clock->today(),
            ],
        ]);
    }

    public function store(CorrectionRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('attendance.request_correction'), 403);
        $employee = $this->access->employeeOf($user);
        abort_if($employee === null, 403, __('attendance::messages.no_employee'));

        $this->corrections->request($employee->loadMissing('currentAssignment'), $request->correction(), $user, $request);

        return back()->with('success', __('attendance::messages.flash.correction_sent'));
    }

    public function cancel(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->isSelf($user, $correction->employee_id) && (int) $correction->requested_by === (int) $user->getKey(), 403);

        $this->corrections->cancel($correction, $user, $request);

        return back()->with('success', __('attendance::messages.flash.correction_cancelled'));
    }
}
