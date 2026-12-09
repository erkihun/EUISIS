<?php

declare(strict_types=1);

namespace Modules\Training\Application\Services;

use App\Services\Calendar\EthiopianCalendarService;
use Illuminate\Support\Carbon;

/**
 * Dates as training reads them (ADR 0069): today's civil date in Addis Ababa
 * and the Ethiopian budget year, which runs from Hamle 1 to Sene 30.
 */
class TrainingCalendar
{
    private const BUSINESS_TIMEZONE = 'Africa/Addis_Ababa';

    private const HAMLE = 11;

    public function __construct(private readonly EthiopianCalendarService $ethiopian) {}

    public function today(): string
    {
        return Carbon::now(self::BUSINESS_TIMEZONE)->toDateString();
    }

    /** Budget year N runs from Hamle 1 of N-1 to Sene 30 of N. */
    public function budgetYearOf(string $date): int
    {
        $day = Carbon::parse($date);
        $ethiopian = $this->ethiopian->gregorianToEthiopian($day->year, $day->month, $day->day);

        return $ethiopian['month'] >= self::HAMLE ? $ethiopian['year'] + 1 : $ethiopian['year'];
    }

    public function currentBudgetYear(): int
    {
        return $this->budgetYearOf($this->today());
    }
}
