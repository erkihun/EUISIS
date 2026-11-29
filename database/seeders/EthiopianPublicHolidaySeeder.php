<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PublicHoliday;
use App\Services\Calendar\EthiopianCalendarService;
use App\Services\Calendar\MovableHolidays;
use Illuminate\Database\Seeder;

/**
 * The national public holidays of Ethiopia as recurring entries in the shared
 * Public Holidays list, valid for every year. Statutory "working day" periods
 * (Regulation 201/2018), the grievance SLA clock, Daily Activity, transport
 * and the cafeteria all skip them through PublicHolidayCalendar.
 *
 * - Fixed Ethiopian-date holidays recur on their Ethiopian month/day.
 * - Labour Day recurs on 1 May.
 * - Genna, Siklet, Fasika, Eid al-Fitr, Eid al-Adha and Mawlid are
 *   "computed": MovableHolidays works out their date in each year. The Eid
 *   and Mawlid dates are estimates until the announced date is entered on the
 *   Public Holidays page as a confirmed date.
 *
 * Idempotent: a holiday already listed by the same English name (or the same
 * computed rule, or a recurring one on the same date) is left alone, so a
 * re-run never duplicates or overwrites an edit. The one change it makes is
 * moving an old "Tahsas 29" Genna entry to the computed rule.
 */
class EthiopianPublicHolidaySeeder extends Seeder
{
    /** Reference Ethiopian year used to store each recurring date. */
    private const BASE_YEAR = 2018;

    /** Gregorian year whose occurrence is stored as a computed holiday's reference date: one nobody enters holidays for, so a confirmed date never clashes with it (dates are unique). */
    private const COMPUTED_BASE_YEAR = 2000;

    public function run(): void
    {
        $ethiopian = app(EthiopianCalendarService::class);

        $fixed = [
            // [name_en, name_am, ethiopian month, ethiopian day]
            ['Ethiopian New Year (Enkutatash)', 'እንቁጣጣሽ (የዘመን መለወጫ)', 1, 1],
            ['Finding of the True Cross (Meskel)', 'የመስቀል በዓል', 1, 17],
            ['Epiphany (Timket)', 'የጥምቀት በዓል', 5, 11],
            ['Adwa Victory Day', 'የዓድዋ ድል በዓል', 6, 23],
            ["Patriots' Victory Day", 'የአርበኞች የድል በዓል', 8, 27],
            ['Downfall of the Derg', 'ግንቦት 20', 9, 20],
        ];

        foreach ($fixed as [$en, $am, $month, $day]) {
            $this->ensureRecurring($en, $am, $ethiopian->ethiopianToGregorian(self::BASE_YEAR, $month, $day)->toDateString(), 'ethiopian');
        }

        // Gregorian-calendar national holiday.
        $this->ensureRecurring('International Labour Day', 'የዓለም የሠራተኞች ቀን', '2026-05-01', 'gregorian');

        $computed = [
            // [rule, name_en, name_am]
            [MovableHolidays::GENNA, 'Ethiopian Christmas (Genna)', 'የገና በዓል'],
            [MovableHolidays::SIKLET, 'Good Friday (Siklet)', 'የስቅለት በዓል'],
            [MovableHolidays::FASIKA, 'Ethiopian Easter (Fasika)', 'የትንሣኤ (የፋሲካ) በዓል'],
            [MovableHolidays::EID_AL_FITR, 'Eid al-Fitr', 'ዒድ አል ፈጥር'],
            [MovableHolidays::EID_AL_ADHA, 'Eid al-Adha (Arafa)', 'ዒድ አል አድሐ (አረፋ)'],
            [MovableHolidays::MAWLID, 'Birth of the Prophet (Mawlid)', 'የነቢዩ መሐመድ ልደት (መውሊድ)'],
        ];

        foreach ($computed as [$rule, $en, $am]) {
            $this->ensureComputed($rule, $en, $am);
        }
    }

    private function ensureRecurring(string $nameEn, string $nameAm, string $date, string $recurrence): void
    {
        $exists = PublicHoliday::query()->where('name_en', $nameEn)->exists()
            || PublicHoliday::query()->where('is_recurring', true)->where('recurrence_type', $recurrence)->whereDate('holiday_date', $date)->exists();
        if ($exists) {
            return;
        }

        PublicHoliday::query()->create([
            'name_en' => $nameEn,
            'name_am' => $nameAm,
            'holiday_date' => $date,
            'is_recurring' => true,
            'recurrence_type' => $recurrence,
            'country_code' => 'ET',
            'is_active' => true,
            'description' => 'National public holiday (fixed date).',
        ]);
    }

    private function ensureComputed(string $rule, string $nameEn, string $nameAm): void
    {
        $existing = PublicHoliday::query()->where('name_en', $nameEn)->first();

        // Genna used to be stored as "Tahsas 29 every year", a day late in the
        // year after an Ethiopian leap year; move it to its rule.
        if ($existing !== null && $rule === MovableHolidays::GENNA && $existing->recurrence_type === 'ethiopian') {
            $existing->forceFill(['recurrence_type' => 'computed', 'recurrence_rule' => $rule, 'is_recurring' => true, 'holiday_date' => $this->freeReferenceDate($rule)])->save();

            return;
        }

        if ($existing !== null || PublicHoliday::query()->where('recurrence_type', 'computed')->where('recurrence_rule', $rule)->exists()) {
            return;
        }

        PublicHoliday::query()->create([
            'name_en' => $nameEn,
            'name_am' => $nameAm,
            'holiday_date' => $this->freeReferenceDate($rule),
            'is_recurring' => true,
            'recurrence_type' => 'computed',
            'recurrence_rule' => $rule,
            'country_code' => 'ET',
            'is_active' => true,
            'description' => MovableHolidays::isEstimated($rule)
                ? 'National public holiday. The date is estimated each year; enter the announced date as a confirmed date when it differs.'
                : 'National public holiday. The date is worked out each year.',
        ]);
    }

    /** The rule's date in a reference year, skipping a date another entry already holds (dates are unique). */
    private function freeReferenceDate(string $rule): string
    {
        for ($year = self::COMPUTED_BASE_YEAR; $year < self::COMPUTED_BASE_YEAR + 20; $year++) {
            $dates = MovableHolidays::between($rule, "{$year}-01-01", "{$year}-12-31");
            foreach ($dates as $date) {
                if (! PublicHoliday::withTrashed()->whereDate('holiday_date', $date)->exists()) {
                    return $date;
                }
            }
        }

        throw new \RuntimeException("No free reference date for holiday rule [{$rule}].");
    }
}
