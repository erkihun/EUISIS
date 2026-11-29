<?php

declare(strict_types=1);

use App\Services\Calendar\MovableHolidays;

it('works out Genna, Siklet and Fasika for any year', function (int $year, string $genna, string $siklet, string $fasika): void {
    expect(MovableHolidays::forGregorianYear(MovableHolidays::GENNA, $year))->toBe($genna)
        ->and(MovableHolidays::forGregorianYear(MovableHolidays::SIKLET, $year))->toBe($siklet)
        ->and(MovableHolidays::forGregorianYear(MovableHolidays::FASIKA, $year))->toBe($fasika);
})->with([
    [2023, '2023-01-07', '2023-04-14', '2023-04-16'],
    [2024, '2024-01-07', '2024-05-03', '2024-05-05'],
    [2025, '2025-01-07', '2025-04-18', '2025-04-20'],
    [2026, '2026-01-07', '2026-04-10', '2026-04-12'],
    [2027, '2027-01-07', '2027-04-30', '2027-05-02'],
    [2031, '2031-01-07', '2031-04-11', '2031-04-13'],
    [2045, '2045-01-07', '2045-04-07', '2045-04-09'],
    // From 2101 the Julian calendar is 14 days behind, so Genna moves to 8 January.
    [2101, '2101-01-08', '2101-04-22', '2101-04-24'],
]);

it('estimates Eid al-Fitr, Eid al-Adha and Mawlid from the Umm al-Qura calendar', function (string $rule, int $year, array $dates): void {
    expect(MovableHolidays::between($rule, "{$year}-01-01", "{$year}-12-31"))->toBe($dates);
})->with([
    [MovableHolidays::EID_AL_FITR, 2023, ['2023-04-21']],
    [MovableHolidays::EID_AL_FITR, 2024, ['2024-04-10']],
    [MovableHolidays::EID_AL_FITR, 2025, ['2025-03-30']],
    [MovableHolidays::EID_AL_FITR, 2033, ['2033-01-03', '2033-12-23']],
    [MovableHolidays::EID_AL_ADHA, 2023, ['2023-06-28']],
    [MovableHolidays::EID_AL_ADHA, 2024, ['2024-06-16']],
    [MovableHolidays::EID_AL_ADHA, 2025, ['2025-06-06']],
    [MovableHolidays::MAWLID, 2023, ['2023-09-27']],
    [MovableHolidays::MAWLID, 2024, ['2024-09-15']],
]);

it('keeps estimating past the end of the Umm al-Qura table', function (): void {
    $dates = MovableHolidays::between(MovableHolidays::EID_AL_FITR, '2140-01-01', '2160-12-31');

    expect($dates)->not->toBeEmpty();
    foreach (array_slice($dates, 1) as $i => $date) {
        $gap = (strtotime($date) - strtotime($dates[$i])) / 86400;
        expect($gap)->toBeGreaterThanOrEqual(353)->toBeLessThanOrEqual(356);
    }
});

it('has a consistent Umm al-Qura table', function (): void {
    $table = require dirname(__DIR__, 3).'/app/Services/Calendar/data/umm-al-qura.php';
    $previous = null;

    foreach ($table as $year => [$rabi, $shawwal, $dhulHijja]) {
        // Rabi al-Awwal 1 → Shawwal 1 is 7 months, Shawwal 1 → Dhu al-Hijjah 1 is 2 months.
        expect((strtotime($shawwal) - strtotime($rabi)) / 86400)->toBeGreaterThanOrEqual(204)->toBeLessThanOrEqual(209)
            ->and((strtotime($dhulHijja) - strtotime($shawwal)) / 86400)->toBeGreaterThanOrEqual(58)->toBeLessThanOrEqual(60);
        if ($previous !== null) {
            expect((strtotime($shawwal) - strtotime($previous)) / 86400)->toBeGreaterThanOrEqual(353)->toBeLessThanOrEqual(356);
        }
        $previous = $shawwal;
    }
});
