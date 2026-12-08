<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Contracts\Data\AttendanceStatus;
use Modules\Leave\Contracts\Data\LeaveStatus;

/**
 * The Working days tab of the dashboard: leave and attendance.
 *
 * Counts only, in the viewer's organization scope. Nothing here names an
 * employee, a leave reason or a medical ground, so the figures are safe in the
 * shared dashboard cache and on a wall display.
 */
class DashboardWorkDaysService
{
    /** A request nobody has decided for this many days is waiting too long. */
    public const WAITING_LONG_DAYS = 7;

    /** The working day is the civil date in Addis Ababa (ADR 0062), not the UTC date. */
    private const TIMEZONE = 'Africa/Addis_Ababa';

    /** Days that say nothing about attendance: a rest day, and a day still open. */
    private const NOT_A_VERDICT = [AttendanceStatus::DayOff, AttendanceStatus::InProgress];

    /** @var array<string, array<string, int>> one grouped scan serves the tiles and the chart */
    private array $attendancePeriodCounts = [];

    /** @return array<string, array<string, int>> */
    public function cards(array $scope, array $can): array
    {
        $cards = [];

        if ($can['leave'] ?? false) {
            $cards['leave'] = $this->leaveCard($scope);
        }

        if ($can['attendance'] ?? false) {
            $cards['attendance'] = $this->attendanceCard($scope);
        }

        return $cards;
    }

    /** @return array<string, list<array<string, int|string>>> */
    public function charts(array $scope, array $can): array
    {
        $leave = $can['leave'] ?? false;

        return [
            'leaveRequestsByStatus' => $leave ? $this->leaveRequestsByStatus($scope) : [],
            'leaveRequestsByType' => $leave ? $this->leaveRequestsByType($scope) : [],
            'attendanceByStatus' => ($can['attendance'] ?? false) ? $this->attendanceByStatus($scope) : [],
        ];
    }

    /** @return array<string, int> */
    private function leaveCard(array $scope): array
    {
        $today = $this->today();
        $pending = LeaveStatus::values(LeaveStatus::PENDING);

        return [
            'onLeaveToday' => (int) $this->leaveRequests($scope)
                ->where('lr.status', LeaveStatus::Approved->value)
                ->where('lr.starts_on', '<', $this->dayAfter($today))
                ->whereRaw('COALESCE(lr.ended_early_on, lr.ends_on) >= ?', [$today])
                ->distinct()
                ->count('lr.employee_id'),
            'awaitingDecision' => $this->leaveRequests($scope)->whereIn('lr.status', $pending)->count(),
            'waitingLong' => $this->leaveRequests($scope)
                ->whereIn('lr.status', $pending)
                ->where('lr.created_at', '<', now()->subDays(self::WAITING_LONG_DAYS)->toDateTimeString())
                ->count(),
            'requestsInPeriod' => $this->leaveRequestsInPeriod($scope)->count(),
        ];
    }

    /** @return array<string, int> */
    private function attendanceCard(array $scope): array
    {
        $today = $this->today();
        $todayCounts = $this->attendanceDays($scope)
            ->where('ad.work_date', '>=', $today)
            ->where('ad.work_date', '<', $this->dayAfter($today))
            ->selectRaw('ad.status AS bucket, COUNT(*) AS aggregate')
            ->groupBy('ad.status')
            ->pluck('aggregate', 'bucket');
        $periodCounts = $this->attendanceCountsInPeriod($scope);

        return [
            'attendedToday' => (int) ($todayCounts[AttendanceStatus::Present->value] ?? 0)
                + (int) ($todayCounts[AttendanceStatus::Late->value] ?? 0)
                + (int) ($todayCounts[AttendanceStatus::Incomplete->value] ?? 0),
            'lateToday' => (int) ($todayCounts[AttendanceStatus::Late->value] ?? 0),
            'absentDays' => $periodCounts[AttendanceStatus::Absent->value] ?? 0,
            'incompleteDays' => $periodCounts[AttendanceStatus::Incomplete->value] ?? 0,
        ];
    }

    /** Requests made in the period, by where they stand now, in the order of the procedure. */
    private function leaveRequestsByStatus(array $scope): array
    {
        $counts = $this->leaveRequestsInPeriod($scope)
            ->selectRaw('lr.status AS bucket, COUNT(*) AS aggregate')
            ->groupBy('lr.status')
            ->pluck('aggregate', 'bucket');

        $bars = [];

        foreach (LeaveStatus::cases() as $status) {
            if ((int) ($counts[$status->value] ?? 0) > 0) {
                $bars[] = ['key' => $status->value, 'value' => (int) $counts[$status->value]];
            }
        }

        return $bars;
    }

    /** Requests made in the period by leave type, named in both languages (see DashboardChartService::row()). */
    private function leaveRequestsByType(array $scope): array
    {
        return $this->leaveRequestsInPeriod($scope)
            ->join('leave_types as lt', 'lt.id', '=', 'lr.leave_type_id')
            ->selectRaw('lt.name_en AS "key", lt.name_am AS "key_am", COUNT(*) AS "value"')
            ->groupBy('lt.id', 'lt.name_en', 'lt.name_am')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map(static function (object $row): array {
                $bar = ['key' => (string) ($row->key ?: $row->key_am), 'value' => (int) $row->value];

                if (trim((string) $row->key_am) !== '') {
                    $bar['key_am'] = (string) $row->key_am;
                }

                return $bar;
            })
            ->all();
    }

    /** The calculated working days of the period by their verdict. */
    private function attendanceByStatus(array $scope): array
    {
        $counts = $this->attendanceCountsInPeriod($scope);
        $bars = [];

        foreach (AttendanceStatus::cases() as $status) {
            if (! in_array($status, self::NOT_A_VERDICT, true) && ($counts[$status->value] ?? 0) > 0) {
                $bars[] = ['key' => $status->value, 'value' => $counts[$status->value]];
            }
        }

        return $bars;
    }

    /** @return array<string, int> */
    private function attendanceCountsInPeriod(array $scope): array
    {
        $key = md5(json_encode([
            $scope['global_access'], $scope['provider_only'] ?? false, $scope['organization_ids'],
            $scope['date_from']->toDateString(), $scope['date_to']->toDateString(),
        ], JSON_THROW_ON_ERROR));

        return $this->attendancePeriodCounts[$key] ??= $this->attendanceDays($scope)
            ->where('ad.work_date', '>=', $scope['date_from']->toDateString())
            ->where('ad.work_date', '<', $this->dayAfter($scope['date_to']->toDateString()))
            ->selectRaw('ad.status AS bucket, COUNT(*) AS aggregate')
            ->groupBy('ad.status')
            ->pluck('aggregate', 'bucket')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function leaveRequests(array $scope): Builder
    {
        return $this->scoped(DB::table('leave_requests as lr'), 'lr.organization_id', $scope);
    }

    private function leaveRequestsInPeriod(array $scope): Builder
    {
        return $this->leaveRequests($scope)->whereBetween('lr.created_at', [$scope['date_from'], $scope['date_to']]);
    }

    private function attendanceDays(array $scope): Builder
    {
        return $this->scoped(DB::table('attendance_days as ad'), 'ad.organization_id', $scope);
    }

    /**
     * Confines a query to the viewer's institutions, the same rule as every
     * other dashboard figure: a viewer with no institution sees nothing, and a
     * service provider's account never sees personnel figures.
     */
    private function scoped(Builder $query, string $organizationColumn, array $scope): Builder
    {
        if ($scope['provider_only'] ?? false) {
            return $query->whereRaw('1 = 0');
        }

        if ($scope['global_access']) {
            return $query;
        }

        return $scope['organization_ids'] === []
            ? $query->whereRaw('1 = 0')
            : $query->whereIn($organizationColumn, $scope['organization_ids']);
    }

    /**
     * The upper bound of a day. A date is compared as a half-open range, never
     * with DATE(): the range reads the same on every driver (one of them keeps
     * a time beside the date) and still uses the index on the column.
     */
    private function dayAfter(string $date): string
    {
        return CarbonImmutable::parse($date)->addDay()->toDateString();
    }

    private function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }
}
