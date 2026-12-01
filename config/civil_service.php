<?php

declare(strict_types=1);

return [
    /*
     * Working weekdays (ISO, 1 = Monday) used for statutory working-day
     * deadlines under Regulation 201/2018. Public holidays always come from
     * the shared PublicHolidayCalendar. NEEDS_DECISION: confirm the official
     * civil-service work week with the Public Service and HR Development
     * Bureau; Monday–Friday is the starting value.
     */
    'work_week_days' => array_values(array_map('intval', array_filter(
        explode(',', (string) env('CIVIL_SERVICE_WORK_WEEK_DAYS', '1,2,3,4,5')),
        static fn (string $day): bool => $day !== '',
    ))),

    /*
     * Working hours the work week form offers when a schedule has none yet
     * (ADR 0048), "HH:MM" in the business timezone. They are a starting
     * point the person saving the schedule sees and can change; nothing is
     * calculated from them until a schedule is saved with hours.
     * NEEDS_DECISION: confirm the official civil-service hours, Friday's
     * midday break and Saturday-morning hours with the Public Service and
     * HR Development Bureau.
     */
    'suggested_hours' => [
        'full' => [['08:30', '12:30'], ['13:30', '17:30']],
        'friday' => [['08:30', '11:30'], ['13:30', '17:30']],
        'half' => [['08:30', '12:30']],
    ],
];
