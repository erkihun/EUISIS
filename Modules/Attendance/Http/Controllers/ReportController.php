<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Attendance\Application\Services\AttendanceAccess;
use Modules\Attendance\Application\Services\AttendanceClock;
use Modules\Attendance\Application\Services\AttendancePresenter;
use Modules\Attendance\Application\Services\AttendanceSettings;
use Modules\Attendance\Domain\Models\AttendanceDay;
use Modules\Attendance\Http\Support\AttendancePeriod;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Attendance > Report: per employee over a period, on screen and as a CSV file (ADR 0062). */
class ReportController extends Controller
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
        abort_unless($user->can('attendance.reports.view'), 403);
        $period = AttendancePeriod::from($request, $this->clock->today());
        $organization = is_string($request->query('organization')) && Str::isUuid($request->query('organization')) ? $request->query('organization') : '';

        /** @var LengthAwarePaginator<int, object> $rows */
        $rows = $this->aggregate($request, $period, $organization)->paginate(50)->withQueryString();
        $employees = Employee::query()->whereIn('id', collect($rows->items())->pluck('employee_id'))->get()->keyBy('id');

        return Inertia::render('modules/attendance/Report', [
            'attendanceReport' => $rows->through(fn (object $row): array => [
                'employee' => $this->presenter->employee($employees->get($row->employee_id)),
                ...$this->numbers($row),
            ]),
            'attendanceFilters' => [...$period->toArray(), 'organization' => $organization],
            'attendanceOrganizations' => $this->organizations($user),
        ]);
    }

    public function export(Request $request, WriteAuditLogAction $audit): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->can('attendance.reports.view'), 403);
        $period = AttendancePeriod::from($request, $this->clock->today());
        $organization = is_string($request->query('organization')) && Str::isUuid($request->query('organization')) ? $request->query('organization') : '';

        $audit->execute(AuditEventType::AttendanceReportExported, $user, null, $organization !== '' ? $organization : null,
            newValues: [...$period->toArray(), 'organization' => $organization], request: $request);

        $query = $this->aggregate($request, $period, $organization);
        $headers = array_map(fn (string $key): string => (string) __("attendance::messages.report.{$key}"), [
            'employee_number', 'employee', 'working_days', 'present', 'late', 'incomplete', 'absent', 'on_leave', 'late_minutes', 'early_leave_minutes', 'worked_hours',
        ]);

        return response()->streamDownload(function () use ($query, $headers): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the Amharic names as UTF-8.
            fputcsv($out, $headers);
            $query->chunk(500, function ($rows) use ($out): void {
                $employees = Employee::query()->whereIn('id', $rows->pluck('employee_id'))->get()->keyBy('id');
                foreach ($rows as $row) {
                    $employee = $employees->get($row->employee_id);
                    $numbers = $this->numbers($row);
                    fputcsv($out, array_map([self::class, 'cell'], [
                        $employee?->employee_number, $employee?->full_name ?: $employee?->name_en,
                        $numbers['working_days'], $numbers['present'], $numbers['late'], $numbers['incomplete'], $numbers['absent'],
                        $numbers['on_leave'], $numbers['late_minutes'], $numbers['early_leave_minutes'], round($numbers['worked_minutes'] / 60, 1),
                    ]));
                }
            });
            fclose($out);
        }, "attendance-{$period->from}-{$period->to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A spreadsheet never runs a cell the export wrote: formulas are kept as text. */
    public static function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text) ? "'".$text : $text;
    }

    private function aggregate(Request $request, AttendancePeriod $period, string $organization): Builder
    {
        $user = $request->user();

        return $this->access->constrain(AttendanceDay::query(), $user)
            ->whereDate('work_date', '>=', $period->from)->whereDate('work_date', '<=', $period->to)
            ->when($organization !== '', fn (Builder $q) => $q->where('organization_id', $organization))
            ->select('employee_id')
            ->selectRaw("sum(case when status not in ('day_off', 'in_progress') then 1 else 0 end) as working_days")
            ->selectRaw("sum(case when status = 'present' then 1 else 0 end) as present")
            ->selectRaw("sum(case when status = 'late' then 1 else 0 end) as late")
            ->selectRaw("sum(case when status = 'incomplete' then 1 else 0 end) as incomplete")
            ->selectRaw("sum(case when status = 'absent' then 1 else 0 end) as absent")
            ->selectRaw("sum(case when status = 'on_leave' then 1 else 0 end) as on_leave")
            ->selectRaw('sum(late_minutes) as late_minutes')
            ->selectRaw('sum(early_leave_minutes) as early_leave_minutes')
            ->selectRaw('sum(coalesce(worked_minutes, 0)) as worked_minutes')
            ->groupBy('employee_id')
            ->orderByDesc(DB::raw("sum(case when status = 'absent' then 1 else 0 end)"))
            ->orderBy('employee_id');
    }

    /** @return array<string, int> */
    private function numbers(object $row): array
    {
        $keys = ['working_days', 'present', 'late', 'incomplete', 'absent', 'on_leave', 'late_minutes', 'early_leave_minutes', 'worked_minutes'];

        return array_combine($keys, array_map(fn (string $key): int => (int) ($row->{$key} ?? 0), $keys));
    }

    /** @return list<array{id: string, name_en: string|null, name_am: string|null}> */
    private function organizations(User $user): array
    {
        $allowed = $this->access->organizationsFor($user, 'attendance.reports.view');

        return Organization::query()->whereIn('id', $this->settings->trackedOrganizationIds())
            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('id', $allowed))
            ->orderBy('name_am')->get(['id', 'name_en', 'name_am'])
            ->map(fn (Organization $org): array => ['id' => (string) $org->id, 'name_en' => $org->name_en, 'name_am' => $org->name_am])->values()->all();
    }
}
