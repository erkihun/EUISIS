<?php

declare(strict_types=1);

namespace App\Services\Calendar;

/**
 * Dates of the Ethiopian holidays that do not keep a fixed Ethiopian or
 * Gregorian day, worked out for any year so nobody has to type them in.
 *
 * - Genna follows the Julian 25 December, which is why it falls on Tahsas 28
 *   in the year after an Ethiopian leap year (7 January 2024) and on Tahsas 29
 *   otherwise.
 * - Siklet (Good Friday) and Fasika (Easter) follow the Julian Easter
 *   reckoning the Ethiopian Orthodox Church uses.
 * - Eid al-Fitr (1 Shawwal), Eid al-Adha (10 Dhu al-Hijjah) and Mawlid
 *   (12 Rabi al-Awwal) use the Umm al-Qura calendar table in
 *   data/umm-al-qura.php (Hijri 1400–1560, about 1980–2136). Outside that
 *   table the arithmetic Hijri calendar is used. Both are estimates: the
 *   actual day follows the moon sighting announced each year, and a confirmed
 *   date entered on the Public Holidays page replaces the estimate.
 *
 * Pure date arithmetic with no extension or database dependency.
 */
final class MovableHolidays
{
    public const GENNA = 'genna';

    public const SIKLET = 'siklet';

    public const FASIKA = 'fasika';

    public const EID_AL_FITR = 'eid_al_fitr';

    public const EID_AL_ADHA = 'eid_al_adha';

    public const MAWLID = 'mawlid';

    /** @var array<int, array{0: string, 1: string, 2: string}>|null */
    private static ?array $ummAlQura = null;

    /** @return list<string> */
    public static function rules(): array
    {
        return [self::GENNA, self::SIKLET, self::FASIKA, self::EID_AL_FITR, self::EID_AL_ADHA, self::MAWLID];
    }

    /** Rules whose date depends on a moon sighting announced each year. */
    public static function isEstimated(string $rule): bool
    {
        return in_array($rule, [self::EID_AL_FITR, self::EID_AL_ADHA, self::MAWLID], true);
    }

    /**
     * Every occurrence of the rule between two Gregorian dates (inclusive).
     *
     * @return list<string> Y-m-d, ascending
     */
    public static function between(string $rule, string $from, string $to): array
    {
        $firstYear = (int) substr($from, 0, 4);
        $lastYear = (int) substr($to, 0, 4);
        $dates = [];

        if (self::isEstimated($rule)) {
            // A Hijri year is about 11 days shorter, so look one year either side.
            $firstHijri = (int) floor(($firstYear - 622) * 33 / 32) - 1;
            $lastHijri = (int) ceil(($lastYear - 622) * 33 / 32) + 2;
            for ($year = $firstHijri; $year <= $lastHijri; $year++) {
                $dates[] = self::islamic($rule, $year);
            }
        } else {
            for ($year = $firstYear; $year <= $lastYear; $year++) {
                $dates[] = self::forGregorianYear($rule, $year);
            }
        }

        $dates = array_values(array_filter($dates, static fn (string $date): bool => $date >= $from && $date <= $to));
        sort($dates);

        return $dates;
    }

    public static function forGregorianYear(string $rule, int $year): string
    {
        return match ($rule) {
            self::GENNA => self::jdnToGregorian(self::julianToJdn($year - 1, 12, 25)),
            self::FASIKA => self::jdnToGregorian(self::orthodoxEasterJdn($year)),
            self::SIKLET => self::jdnToGregorian(self::orthodoxEasterJdn($year) - 2),
            default => throw new \InvalidArgumentException("Unknown or Hijri-based holiday rule [{$rule}]."),
        };
    }

    private static function islamic(string $rule, int $hijriYear): string
    {
        [$month, $day, $column] = match ($rule) {
            self::MAWLID => [3, 12, 0],
            self::EID_AL_FITR => [10, 1, 1],
            self::EID_AL_ADHA => [12, 10, 2],
        };

        self::$ummAlQura ??= require __DIR__.'/data/umm-al-qura.php';
        $start = self::$ummAlQura[$hijriYear][$column] ?? null;

        if ($start !== null) {
            return self::jdnToGregorian(self::gregorianToJdn(...array_map('intval', explode('-', $start))) + $day - 1);
        }

        return self::jdnToGregorian(self::tabularHijriToJdn($hijriYear, $month, $day));
    }

    /** Julian Easter Sunday (Meeus), as a day number. */
    private static function orthodoxEasterJdn(int $year): int
    {
        $a = $year % 4;
        $b = $year % 7;
        $c = $year % 19;
        $d = (19 * $c + 15) % 30;
        $e = (2 * $a + 4 * $b - $d + 34) % 7;
        $month = intdiv($d + $e + 114, 31);
        $day = (($d + $e + 114) % 31) + 1;

        return self::julianToJdn($year, $month, $day);
    }

    private static function julianToJdn(int $year, int $month, int $day): int
    {
        $a = intdiv(14 - $month, 12);
        $y = $year + 4800 - $a;
        $m = $month + 12 * $a - 3;

        return $day + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - 32083;
    }

    private static function gregorianToJdn(int $year, int $month, int $day): int
    {
        $a = intdiv(14 - $month, 12);
        $y = $year + 4800 - $a;
        $m = $month + 12 * $a - 3;

        return $day + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;
    }

    /** Arithmetic (civil) Hijri calendar, epoch 16 July 622. */
    private static function tabularHijriToJdn(int $year, int $month, int $day): int
    {
        return $day + (int) ceil(29.5 * ($month - 1)) + ($year - 1) * 354 + intdiv(3 + 11 * $year, 30) + 1948439;
    }

    private static function jdnToGregorian(int $jdn): string
    {
        $a = $jdn + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);

        $day = $e - intdiv(153 * $m + 2, 5) + 1;
        $month = $m + 3 - 12 * intdiv($m, 10);
        $year = 100 * $b + $d - 4800 + intdiv($m, 10);

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
