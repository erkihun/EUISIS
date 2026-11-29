<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\PublicHoliday;
use Illuminate\Support\Carbon;

/**
 * The shared Public Holidays list, with recurring holidays expanded for any
 * year.
 *
 * Recurring holidays are stored once with a recurrence_type:
 * - "gregorian" repeats on the same month/day;
 * - "ethiopian" repeats on the same Ethiopian month/day (so Meskel stays on
 *   Meskerem 17 whether that lands on 27 or 28 September);
 * - "computed" is worked out per year by MovableHolidays from its
 *   recurrence_rule (Genna, Siklet, Fasika, the two Eids, Mawlid).
 *
 * A one-off holiday that carries a recurrence_rule is the confirmed date of
 * that holiday (for example the announced Eid day): it replaces the computed
 * occurrence within a week of it.
 *
 * Every module that skips holidays (Daily Activity, statutory deadlines, the
 * grievance SLA clock, transport, the cafeteria, leave) reads this class, so
 * they all count the same days.
 */
class PublicHolidayCalendar
{
    /** Days either side of a computed date within which a confirmed date replaces it. */
    private const CONFIRMED_WINDOW_DAYS = 7;

    /** @var array<string, array<string, array{name_en: string, name_am: ?string}>> "from|to" => [Y-m-d => label] */
    private array $holidayCache = [];

    public function __construct(private readonly EthiopianCalendarService $ethiopian) {}

    public function isHoliday(Carbon $date): bool
    {
        // One lookup per calendar year, so day-by-day loops do not query per day.
        $year = Carbon::create($date->year, 1, 1);

        return isset($this->holidaysBetween($year, $year->copy()->endOfYear())[$date->toDateString()]);
    }

    /**
     * @return array<string, array{name_en: string, name_am: ?string}> keyed by Y-m-d
     */
    public function holidaysBetween(Carbon $from, Carbon $to): array
    {
        $key = $from->toDateString().'|'.$to->toDateString();

        if (isset($this->holidayCache[$key])) {
            return $this->holidayCache[$key];
        }

        $result = [];
        foreach ($this->entriesBetween($from, $to) as $entry) {
            $result[$entry['date']] ??= ['name_en' => (string) $entry['holiday']->name_en, 'name_am' => $entry['holiday']->name_am];
        }

        return $this->holidayCache[$key] = $result;
    }

    /**
     * Every occurrence in the range, one per holiday and date, sorted by date.
     * "estimated" marks a computed moon-sighting date with no confirmed date.
     *
     * @return list<array{date: string, holiday: PublicHoliday, estimated: bool}>
     */
    public function entriesBetween(Carbon $from, Carbon $to, bool $includeInactive = false): array
    {
        $start = $from->toDateString();
        $end = $to->toDateString();
        $windowStart = $from->copy()->subDays(self::CONFIRMED_WINDOW_DAYS)->toDateString();
        $windowEnd = $to->copy()->addDays(self::CONFIRMED_WINDOW_DAYS)->toDateString();

        $holidays = PublicHoliday::query()
            ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
            ->where(fn ($query) => $query
                // Upper bound at end of day: SQLite stores date casts with a
                // 00:00:00 time, which a bare Y-m-d bound would exclude.
                ->whereBetween('holiday_date', [$windowStart, $windowEnd.' 23:59:59'])
                ->orWhere('is_recurring', true))
            ->get();

        // Confirmed dates of computed holidays, by rule.
        $confirmed = [];
        foreach ($holidays as $holiday) {
            if (! $holiday->is_recurring && $holiday->is_active && $holiday->recurrence_rule !== null) {
                $confirmed[$holiday->recurrence_rule][] = Carbon::parse($holiday->holiday_date)->toDateString();
            }
        }

        $entries = [];
        foreach ($holidays as $holiday) {
            foreach ($this->occurrences($holiday, $from, $to) as $date) {
                $isComputed = $holiday->is_recurring && $holiday->recurrence_type === 'computed';

                if ($isComputed && $this->replacedByConfirmed($date, $confirmed[$holiday->recurrence_rule] ?? [])) {
                    continue;
                }

                if ($date < $start || $date > $end) {
                    continue;
                }

                $entries[] = [
                    'date' => $date,
                    'holiday' => $holiday,
                    'estimated' => $isComputed && MovableHolidays::isEstimated((string) $holiday->recurrence_rule),
                ];
            }
        }

        usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['holiday']->name_en] <=> [$b['date'], $b['holiday']->name_en]);

        return $entries;
    }

    public function clearCache(): void
    {
        $this->holidayCache = [];
    }

    /** @param  list<string>  $confirmedDates */
    private function replacedByConfirmed(string $date, array $confirmedDates): bool
    {
        foreach ($confirmedDates as $confirmed) {
            if (abs(Carbon::parse($confirmed)->diffInDays(Carbon::parse($date))) <= self::CONFIRMED_WINDOW_DAYS) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private function occurrences(PublicHoliday $holiday, Carbon $start, Carbon $end): array
    {
        // Compare calendar dates as strings: $start may carry the module
        // timezone while stored dates parse in UTC, and an instant comparison
        // would shift the day boundary by three hours.
        $base = Carbon::parse($holiday->holiday_date);
        $from = $start->toDateString();
        $to = $end->toDateString();
        $inRange = static fn (string $date): bool => $date >= $from && $date <= $to;

        if (! $holiday->is_recurring) {
            return $inRange($base->toDateString()) ? [$base->toDateString()] : [];
        }

        if ($holiday->recurrence_type === 'computed') {
            $rule = (string) $holiday->recurrence_rule;

            return in_array($rule, MovableHolidays::rules(), true) ? MovableHolidays::between($rule, $from, $to) : [];
        }

        $dates = [];

        if ($holiday->recurrence_type === 'ethiopian') {
            $eth = $this->ethiopian->gregorianToEthiopian($base->year, $base->month, $base->day);
            $firstYear = $this->ethiopian->gregorianToEthiopian($start->year, $start->month, $start->day)['year'];
            $lastYear = $this->ethiopian->gregorianToEthiopian($end->year, $end->month, $end->day)['year'];

            for ($year = $firstYear; $year <= $lastYear; $year++) {
                if (! $this->ethiopian->isValidEthiopianDate($year, $eth['month'], $eth['day'])) {
                    continue;
                }
                $date = $this->ethiopian->ethiopianToGregorian($year, $eth['month'], $eth['day'])->toDateString();
                if ($inRange($date)) {
                    $dates[] = $date;
                }
            }

            return $dates;
        }

        for ($year = $start->year; $year <= $end->year; $year++) {
            if (! checkdate($base->month, $base->day, $year)) {
                continue;
            }
            $date = sprintf('%04d-%02d-%02d', $year, $base->month, $base->day);
            if ($inRange($date)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }
}
