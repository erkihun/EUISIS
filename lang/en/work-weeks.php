<?php

declare(strict_types=1);

return [
    'schedule_saved' => 'The work week was saved.',
    'assigned' => 'The work week was assigned.',
    'ended' => 'The assignment was ended.',
    'subject_missing' => 'The institution, unit or employee was not found, or the employee has no current assignment.',
    'later_assignment_exists' => 'This one already has a work week starting on or after that date. End it first or choose a later date.',
    'end_out_of_range' => 'The last day must fall within the assignment.',
    'days_locked' => 'This work week is in use, so its days cannot change. Add a new work week and assign it from a date instead.',
    'default_required' => 'There must always be a default work week. Make another one the default instead.',
    'default_must_be_active' => 'The default work week cannot be taken out of use.',
    'needs_working_day' => 'A work week needs at least one working day.',
    'hours_missing_day' => 'Enter the working hours of this day, or clear the hours of every day.',
    'hours_half_day_one_period' => 'A half day has one working period.',
    'hours_end_after_start' => 'Each period needs a start and an end, and the end must be later than the start.',
    'hours_overlap' => 'The afternoon cannot start before the morning ends.',
];
