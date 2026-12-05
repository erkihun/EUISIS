<?php

declare(strict_types=1);

namespace App\Services\SystemSettings;

use App\Models\PublicHoliday;
use App\Models\SystemSetting;
use App\Models\User;

/**
 * What the System Settings page lists on its left for one user: the setting
 * sections they may open and the pages that open inside the same frame.
 *
 * Working Days (ADR 0048) lives inside System Settings as tabs of its own:
 * the Year Calendar, Work Weeks and Hours, and Public Holidays are pages
 * with their own controllers, drawn inside the System Settings frame. Those
 * pages share this list so the frame around them is the same one.
 */
class SystemSettingsPageNav
{
    /**
     * Groups edited on their own pages (Public Site Management, Daily
     * Activities > Settings, …): showing them here too would give one value
     * two editors.
     */
    public const GROUPS_EDITED_ELSEWHERE = [
        SystemSettingsRegistry::GROUP_PUBLIC_SITE,
        SystemSettingsRegistry::GROUP_DAILY_ACTIVITY,
        SystemSettingsRegistry::GROUP_PERFORMANCE,
        SystemSettingsRegistry::GROUP_GRIEVANCES,
        SystemSettingsRegistry::GROUP_SERVICE_FEEDBACK,
        // ID Cards > Settings (ADR 0056).
        SystemSettingsRegistry::GROUP_ID_CARDS,
    ];

    /** Tab ids of the Working Days pages and the route each one opens. */
    public const WORKING_DAYS_TABS = [
        'working_days_calendar' => 'working-days.calendar',
        'work_weeks' => 'work-weeks.index',
        'public_holidays' => 'cafeteria.holidays.index',
    ];

    private const CHANNEL_SWITCHES = [
        'email' => 'email_notifications_enabled',
        'sms' => 'sms_notifications_enabled',
        'telegram' => 'telegram_notifications_enabled',
    ];

    public function __construct(private readonly SystemSettingsService $settings) {}

    public function canViewSettings(?User $user): bool
    {
        return $user?->can('view', SystemSetting::class) ?? false;
    }

    public function canViewWorkWeeks(?User $user): bool
    {
        return $user?->can('work_weeks.view') ?? false;
    }

    public function canViewHolidays(?User $user): bool
    {
        return $user?->can('viewAny', PublicHoliday::class) ?? false;
    }

    /** May the user open any Working Days tab? */
    public function canViewWorkingDays(?User $user): bool
    {
        return $this->canViewWorkWeeks($user) || $this->canViewHolidays($user);
    }

    /**
     * The setting groups listed on the page; none for someone who keeps the
     * work weeks or the holidays but not the settings.
     *
     * @return list<string>
     */
    public function sectionsFor(?User $user): array
    {
        if (! $this->canViewSettings($user)) {
            return [];
        }

        return array_values(array_diff(SystemSettingsRegistry::groups(), self::GROUPS_EDITED_ELSEWHERE));
    }

    /**
     * The frame the Working Days pages are drawn in: names of sections and
     * switches only, never a setting value.
     *
     * @return array{sections: list<string>, channelsOff: list<string>, can: array<string, bool>}
     */
    public function shellProps(?User $user): array
    {
        $sections = $this->sectionsFor($user);
        $channelsOff = [];
        if ($sections !== []) {
            foreach (self::CHANNEL_SWITCHES as $channel => $key) {
                if ($this->settings->get(SystemSettingsRegistry::GROUP_NOTIFICATIONS, $key, true) === false) {
                    $channelsOff[] = $channel;
                }
            }
        }

        return [
            'sections' => $sections,
            'channelsOff' => $channelsOff,
            'can' => [
                'apiManagement' => $user?->can('api_management.view') ?? false,
                'integrations' => $user?->can('integrations.view') ?? false,
                'workWeeks' => $this->canViewWorkWeeks($user),
                'publicHolidays' => $this->canViewHolidays($user),
            ],
        ];
    }
}
