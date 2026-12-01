<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\CalendarSystem;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\Calendar\CalendarService;
use App\Services\Calendar\EthiopianCalendarService;
use App\Services\Calendar\WorkingYearCalculator;
use App\Services\Calendar\WorkWeekResolver;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\SystemSettings\SystemSettingsPageNav;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Working Days → Year Calendar (ADR 0048): one institution's year in one
 * view. Every day is a full working day, a half day, a rest day or a public
 * holiday, taken from the work week in force on that day and the shared
 * holiday list; the totals are what leave, daily work and workforce planning
 * count from.
 */
class WorkingDaysController extends Controller
{
    private const TIMEZONE = 'Africa/Addis_Ababa';

    public function __construct(
        private readonly OrganizationScopeService $scope,
        private readonly WorkWeekResolver $resolver,
        private readonly WorkingYearCalculator $calculator,
        private readonly EthiopianCalendarService $ethiopian,
    ) {
        // Drawn inside the System Settings frame (ADR 0048): the frame's list of tabs, resolved when the page is sent.
        Inertia::share('settingsShell', fn (): array => app(SystemSettingsPageNav::class)->shellProps(request()->user()));
    }

    public function calendar(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('work_weeks.view') || $user->can('viewAny', PublicHoliday::class), 403);

        $system = $this->calendarSystem();
        $today = now(self::TIMEZONE);
        $thisYear = $system === CalendarSystem::Ethiopian
            ? $this->ethiopian->gregorianToEthiopian($today->year, $today->month, $today->day)['year']
            : $today->year;
        $year = $request->integer('year') ?: $thisYear;
        $year = min($thisYear + 20, max($thisYear - 20, $year));

        $organizations = $this->organizationOptions($user);
        $organizationId = $request->string('organization_id')->toString() ?: null;
        if ($organizationId !== null && ! collect($organizations)->contains('id', $organizationId)) {
            $organizationId = null;
        }

        $months = [];
        $all = [];
        foreach ($this->monthRanges($system, $year) as $month) {
            $days = $this->calculator->days($month['from'], $month['to'], $organizationId);
            $all = [...$all, ...$days];
            $months[] = [
                'number' => $month['number'],
                'name_en' => $month['name_en'],
                'name_am' => $month['name_am'],
                'totals' => $this->calculator->totals($days),
                'days' => array_map(static fn (array $day, int $index): array => [
                    'date' => $day['date'],
                    'day' => $index + 1,
                    'weekday' => $day['weekday'],
                    'kind' => $day['kind'],
                    'minutes' => $day['minutes'],
                    'holiday_en' => $day['holiday_en'],
                    'holiday_am' => $day['holiday_am'],
                    'holiday_estimated' => $day['holiday_estimated'],
                ], $days, array_keys($days)),
            ];
        }

        $current = $this->resolver->resolve($today->toDateString(), organizationId: $organizationId);

        return Inertia::render('WorkingDays/Calendar', [
            'workingDaysYear' => $year,
            'workingDaysThisYear' => $thisYear,
            'workingDaysCalendarSystem' => $system->value,
            'workingDaysToday' => $today->toDateString(),
            'workingDaysMonths' => $months,
            'workingDaysTotals' => $this->calculator->totals($all),
            'workingDaysHolidays' => array_values(array_map(static fn (array $day): array => [
                'date' => $day['date'], 'name_en' => $day['holiday_en'], 'name_am' => $day['holiday_am'],
                'estimated' => $day['holiday_estimated'], 'on_working_day' => $day['week_kind'] !== 'rest',
            ], array_filter($all, static fn (array $day): bool => $day['kind'] === WorkingYearCalculator::KIND_HOLIDAY))),
            'workingDaysSchedule' => [
                'name_en' => (string) $current['schedule']->name_en,
                'name_am' => $current['schedule']->name_am,
                'source' => $current['source'],
                'has_hours' => $current['schedule']->hasHours(),
                'weekly_minutes' => $current['schedule']->weeklyMinutes(),
            ],
            'workingDaysOrganizations' => $organizations,
            'workingDaysOrganizationId' => $organizationId,
            'workingDaysCan' => [
                'work_weeks' => $user->can('work_weeks.view'),
                'holidays' => $user->can('viewAny', PublicHoliday::class),
            ],
        ]);
    }

    /**
     * The months of the year in the calendar the user reads dates in.
     *
     * @return list<array{number: int, name_en: string, name_am: string, from: Carbon, to: Carbon}>
     */
    private function monthRanges(CalendarSystem $system, int $year): array
    {
        $months = [];
        if ($system === CalendarSystem::Ethiopian) {
            $en = $this->ethiopian->ethiopianMonthNames('en');
            $am = $this->ethiopian->ethiopianMonthNames('am');
            foreach (range(1, 13) as $month) {
                $length = $month < 13 ? 30 : ($this->ethiopian->isEthiopianLeapYear($year) ? 6 : 5);
                $months[] = [
                    'number' => $month, 'name_en' => (string) $en[$month], 'name_am' => (string) $am[$month],
                    // The calendar service returns a Carbon\Carbon at the current time of day; the calculators take civil dates.
                    'from' => Carbon::parse($this->ethiopian->ethiopianToGregorian($year, $month, 1)->toDateString()),
                    'to' => Carbon::parse($this->ethiopian->ethiopianToGregorian($year, $month, $length)->toDateString()),
                ];
            }

            return $months;
        }

        foreach (range(1, 12) as $month) {
            $from = Carbon::create($year, $month, 1)->startOfDay();
            $months[] = [
                'number' => $month, 'name_en' => $from->locale('en')->monthName, 'name_am' => $from->locale('am')->monthName,
                'from' => $from, 'to' => $from->copy()->endOfMonth()->startOfDay(),
            ];
        }

        return $months;
    }

    /** The calendar dates are shown in, decided the way the layout decides it. */
    private function calendarSystem(): CalendarSystem
    {
        try {
            $settings = app(SystemSettingsService::class)->getPublicSettings();
        } catch (Throwable) {
            $settings = [];
        }
        $locale = (string) session('locale', (string) ($settings['localization.default_locale'] ?? config('app.locale', 'en')));

        return match ((string) ($settings['localization.calendar_system_mode'] ?? 'locale_based')) {
            'gregorian_only' => CalendarSystem::Gregorian,
            'ethiopian_only' => CalendarSystem::Ethiopian,
            default => app(CalendarService::class)->calendarSystemForLocale($locale),
        };
    }

    /** @return list<array{id: string, name_en: string, name_am: ?string}> */
    private function organizationOptions(User $user): array
    {
        $query = Organization::query()->orderBy('sort_order')->orderBy('name_en');
        $this->scope->applyOrganizationScope($query, $user, 'id');

        return $query->limit(2000)->get(['id', 'name_en', 'name_am'])
            ->map(static fn (Organization $o): array => ['id' => (string) $o->id, 'name_en' => (string) $o->name_en, 'name_am' => $o->name_am])
            ->all();
    }
}
