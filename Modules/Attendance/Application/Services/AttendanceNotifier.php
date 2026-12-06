<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Backbone\Contracts\AccessScopeReader;
use App\Models\User;
use App\Services\Employees\EmployeeUserResolver;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Facades\Log;
use Modules\Attendance\Application\Notifications\AttendanceNotification;
use Modules\Attendance\Domain\Models\AttendanceCorrection;
use Throwable;

/** Sends the attendance correction notices. Channels follow the platform's notification settings. */
class AttendanceNotifier
{
    public function __construct(
        private readonly SystemSettingsService $settings,
        private readonly EmployeeUserResolver $users,
        private readonly AccessScopeReader $holders,
    ) {}

    /** To whoever decides: the supervisor, or the HR officers of the institution. */
    public function submitted(AttendanceCorrection $correction): void
    {
        if ($correction->route === AttendanceCorrection::ROUTE_SUPERVISOR && $correction->supervisor_user_id !== null) {
            $this->send(User::query()->find($correction->supervisor_user_id), 'submitted', $correction);

            return;
        }
        if ($correction->organization_id === null) {
            return;
        }
        $ids = array_map(static fn ($holder): int => $holder->userId, $this->holders->holdersFor('attendance.manage', $correction->organization_id, 25));
        foreach (User::query()->whereIn('id', $ids)->where('status', 'active')->get() as $user) {
            if ((int) $user->getKey() !== (int) $correction->requested_by && $user->employee_id !== $correction->employee_id) {
                $this->send($user, 'submitted', $correction);
            }
        }
    }

    /** To the employee: approved, rejected, or recorded by HR. */
    public function decided(AttendanceCorrection $correction): void
    {
        $correction->loadMissing('employee');
        if ($correction->employee === null) {
            return;
        }
        $kind = $correction->route === AttendanceCorrection::ROUTE_HR_ENTRY ? 'recorded' : $correction->status;
        $this->send($this->users->userFor($correction->employee), $kind, $correction);
    }

    private function send(?User $user, string $kind, AttendanceCorrection $correction): void
    {
        $channels = $this->channelsFor($user);
        if ($user === null || $channels === []) {
            return;
        }
        try {
            $user->notify(new AttendanceNotification($kind, $correction->id, $correction->work_date->toDateString(), $channels));
        } catch (Throwable $exception) {
            Log::warning('Attendance notification failed', ['attendance_correction_id' => $correction->id, 'kind' => $kind, 'exception' => $exception->getMessage()]);
        }
    }

    /** @return array<int, string> */
    private function channelsFor(?User $user): array
    {
        if ($user === null || $user->status !== 'active') {
            return [];
        }
        $group = SystemSettingsRegistry::GROUP_NOTIFICATIONS;
        $channels = [];
        if (filter_var($this->settings->get($group, 'database_notifications_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            $channels[] = 'database';
        }
        if (filter_var($this->settings->get($group, 'email_notifications_enabled', false), FILTER_VALIDATE_BOOLEAN) && $user->email) {
            $channels[] = 'mail';
        }

        return $channels;
    }
}
