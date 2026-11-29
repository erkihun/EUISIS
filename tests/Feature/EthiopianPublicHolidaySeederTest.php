<?php

declare(strict_types=1);

use App\Models\PublicHoliday;
use App\Services\Calendar\MovableHolidays;
use App\Services\Calendar\PublicHolidayCalendar;
use Database\Seeders\EthiopianPublicHolidaySeeder;
use Illuminate\Support\Carbon;
use Modules\Cafeteria\Application\Services\WorkingDayCalendarService;

function holidayNamesIn(int $year): array
{
    $calendar = app(PublicHolidayCalendar::class);
    $calendar->clearCache();

    return collect($calendar->holidaysBetween(Carbon::create($year, 1, 1), Carbon::create($year, 12, 31)))
        ->map(fn (array $label): string => $label['name_en'])
        ->all();
}

it('seeds every national holiday once, valid for any year', function (): void {
    (new EthiopianPublicHolidaySeeder)->run();
    (new EthiopianPublicHolidaySeeder)->run();

    // 6 fixed Ethiopian dates, Labour Day and 6 computed holidays.
    expect(PublicHoliday::query()->count())->toBe(13);

    $calendar = app(PublicHolidayCalendar::class);
    expect($calendar->isHoliday(Carbon::parse('2026-09-11')))->toBeTrue() // Enkutatash 2019 E.C.
        ->and($calendar->isHoliday(Carbon::parse('2026-09-27')))->toBeTrue() // Meskel
        ->and($calendar->isHoliday(Carbon::parse('2027-05-01')))->toBeTrue() // Labour Day
        ->and($calendar->isHoliday(Carbon::parse('2026-10-05')))->toBeFalse();
});

it('lists the official holidays of years far ahead without anyone entering them', function (): void {
    (new EthiopianPublicHolidaySeeder)->run();

    expect(holidayNamesIn(2024))->toBe([
        '2024-01-07' => 'Ethiopian Christmas (Genna)', // Tahsas 28 after the leap year
        '2024-01-20' => 'Epiphany (Timket)',
        '2024-03-02' => 'Adwa Victory Day',
        '2024-04-10' => 'Eid al-Fitr',
        '2024-05-01' => 'International Labour Day',
        '2024-05-03' => 'Good Friday (Siklet)',
        '2024-05-05' => 'Ethiopian Easter (Fasika)', // also Patriots' Victory Day: one day off
        '2024-05-28' => 'Downfall of the Derg',
        '2024-06-16' => 'Eid al-Adha (Arafa)',
        '2024-09-11' => 'Ethiopian New Year (Enkutatash)',
        '2024-09-15' => 'Birth of the Prophet (Mawlid)',
        '2024-09-27' => 'Finding of the True Cross (Meskel)',
    ]);

    $in2045 = holidayNamesIn(2045);
    expect($in2045)->toHaveCount(13)
        ->and($in2045['2045-01-07'])->toBe('Ethiopian Christmas (Genna)')
        ->and($in2045['2045-04-09'])->toBe('Ethiopian Easter (Fasika)')
        ->and($in2045['2045-04-07'])->toBe('Good Friday (Siklet)')
        ->and(array_search('Eid al-Fitr', $in2045, true))->toBe('2045-08-14');

    // 2033 has two Eid al-Fitr days (Hijri 1454 and 1455).
    expect(collect(app(PublicHolidayCalendar::class)->entriesBetween(Carbon::create(2033, 1, 1), Carbon::create(2033, 12, 31)))
        ->filter(fn (array $entry): bool => $entry['holiday']->recurrence_rule === MovableHolidays::EID_AL_FITR)
        ->pluck('date')->all())->toBe(['2033-01-03', '2033-12-23']);
});

it('moves an old Tahsas 29 Genna entry to the computed rule', function (): void {
    PublicHoliday::query()->create([
        'name_en' => 'Ethiopian Christmas (Genna)', 'name_am' => 'የገና በዓል',
        'holiday_date' => '2026-01-07', 'is_recurring' => true, 'recurrence_type' => 'ethiopian', 'is_active' => true,
    ]);

    (new EthiopianPublicHolidaySeeder)->run();

    $genna = PublicHoliday::query()->where('name_en', 'Ethiopian Christmas (Genna)')->sole();
    expect($genna->recurrence_type)->toBe('computed')
        ->and($genna->recurrence_rule)->toBe(MovableHolidays::GENNA)
        ->and(holidayNamesIn(2024))->toHaveKey('2024-01-07')
        ->and(holidayNamesIn(2024))->not->toHaveKey('2024-01-08');
});

it('lets an announced Eid date replace the estimate', function (): void {
    (new EthiopianPublicHolidaySeeder)->run();

    expect(holidayNamesIn(2027))->toHaveKey('2027-03-09'); // estimated Eid al-Fitr 1448

    PublicHoliday::query()->create([
        'name_en' => 'Eid al-Fitr', 'name_am' => 'ዒድ አል ፈጥር',
        'holiday_date' => '2027-03-10', 'is_recurring' => false, 'recurrence_rule' => MovableHolidays::EID_AL_FITR, 'is_active' => true,
    ]);

    $names = holidayNamesIn(2027);
    expect($names)->toHaveKey('2027-03-10')
        ->and($names)->not->toHaveKey('2027-03-09');

    $entries = collect(app(PublicHolidayCalendar::class)->entriesBetween(Carbon::create(2027, 3, 1), Carbon::create(2027, 3, 31)));
    expect($entries->where('date', '2027-03-10')->first()['estimated'])->toBeFalse();
});

it('counts recurring and computed holidays in the cafeteria for every year', function (): void {
    (new EthiopianPublicHolidaySeeder)->run();

    $cafeteria = app(WorkingDayCalendarService::class);

    expect($cafeteria->isHoliday(Carbon::parse('2031-09-28')))->toBeTrue() // Meskel 2024 E.C. after a leap year
        ->and($cafeteria->isHoliday(Carbon::parse('2031-04-11')))->toBeTrue() // Siklet 2031
        ->and($cafeteria->getHolidayForDate(Carbon::parse('2031-04-13'))?->name_en)->toBe('Ethiopian Easter (Fasika)')
        ->and($cafeteria->holidaysBetween(Carbon::parse('2031-04-01'), Carbon::parse('2031-04-30'))->map(fn (PublicHoliday $h): string => $h->holiday_date->toDateString())->all())
        ->toBe(['2031-04-02', '2031-04-11', '2031-04-13']); // Eid al-Adha, Siklet, Fasika
});
