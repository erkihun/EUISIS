<?php

declare(strict_types=1);

return [
    // Floating employees (ADR 0071).
    'already_floating' => ':name is already floating.',
    'no_position_to_leave' => ':name holds no position, so there is nothing to take the employee off.',
    'date_in_future' => 'The date cannot be in the future.',
    'period_closed' => 'This employee is no longer floating.',
    'position_other_institution' => 'The position belongs to another institution. A move to another institution goes through a transfer.',
    'position_out_of_scope' => 'You do not have the permission to place a floating employee in the institution of this position.',
    'placement_reference_required' => 'A placement in another institution needs the number of the letter that decided it.',
    'host_unit_other_institution' => 'The work unit does not belong to the employee\'s institution. A floating employee stays in a work unit of their own institution meanwhile.',
    'placement_after_start' => 'The placement date must be after :date, the day the employee became floating.',
    'made_floating' => '{1} :count employee was made floating.|[2,*] :count employees were made floating.',
    'placed' => [
        'raised' => 'The employee was placed. The position is on a higher grade, so a new pay line was opened at the higher salary.',
        'kept' => 'The employee was placed. The salary is kept as it was.',
        'not_checked' => 'The employee was placed. No pay line was changed; check the pay record.',
    ],
    'correction' => [
        'no_position' => 'This employee holds no position to correct. A floating employee is placed from the floating employees page.',
        'same_position' => 'The employee is already on this position.',
        'done' => 'The position was corrected. The pay line was not changed.',
        'done_grade_differs' => 'The position was corrected. The new position is on another grade (:grade); check the pay record.',
    ],
];
