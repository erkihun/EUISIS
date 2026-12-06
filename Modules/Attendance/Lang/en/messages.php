<?php

declare(strict_types=1);

return [
    'no_employee' => 'Your account is not linked to an employee record.',

    'fields' => [
        'work_date' => 'day',
        'check_in' => 'check-in time',
        'check_out' => 'check-out time',
        'reason' => 'reason',
        'decision_note' => 'reason for the decision',
        'device_name' => 'device name',
        'location' => 'location',
        'methods' => 'how it identifies employees',
        'organization' => 'institution',
        'starts_on' => 'start date',
        'late_grace_minutes' => 'tolerance for lateness',
        'early_grace_minutes' => 'tolerance for leaving early',
        'correction_window_days' => 'correction window',
        'check_in_pattern' => 'check-ins expected each day',
        'duplicate_window_minutes' => 'presses counted as one',
        'correction_route' => 'who decides corrections',
        'settings_reason' => 'reason for the institution\'s own settings',
    ],

    'correction' => [
        'already_pending' => 'A correction of this day is already waiting for a decision.',
        'not_pending' => 'This correction has already been decided.',
        'not_tracked' => 'Attendance is not taken for this day in the institution.',
        'future' => 'A time that has not come yet cannot be entered.',
        'too_old' => 'A correction can be asked for only within :days days.',
        'time_required' => 'Enter the check-in time, the check-out time, or both.',
        'out_before_in' => 'The check-out time must be after the check-in time.',
    ],

    'flash' => [
        'correction_sent' => 'Your correction was sent for a decision.',
        'correction_cancelled' => 'The correction was withdrawn.',
        'correction_recorded' => 'The correction was recorded and the day recalculated.',
        'correction_approved' => 'The correction was approved and the day recalculated.',
        'correction_rejected' => 'The correction was rejected.',
        'device_registered' => 'The device was registered. Copy its key now: it is shown only once.',
        'device_saved' => 'The device was saved.',
        'device_key_renewed' => 'A new key was made. The old key no longer works. Copy the new one now.',
        'device_suspended' => 'The device was suspended. Its check-ins are refused until it is resumed.',
        'device_resumed' => 'The device was resumed.',
        'device_revoked' => 'The device was revoked. Its key no longer works.',
        'settings_saved' => 'The attendance settings were saved.',
        'settings_follow_city' => 'The institution follows the city-wide settings again.',
    ],

    'report' => [
        'employee_number' => 'Employee number',
        'employee' => 'Employee',
        'working_days' => 'Working days',
        'present' => 'On time',
        'late' => 'Late',
        'incomplete' => 'Incomplete',
        'absent' => 'Absent',
        'on_leave' => 'On leave',
        'late_minutes' => 'Minutes late',
        'early_leave_minutes' => 'Minutes left early',
        'worked_hours' => 'Hours worked',
    ],

    'notifications' => [
        'action' => 'Open',
        'submitted_subject' => 'Attendance correction to decide',
        'submitted_body' => 'An employee asked for a correction of their attendance on :date.',
        'approved_subject' => 'Attendance correction approved',
        'approved_body' => 'Your attendance correction for :date was approved.',
        'rejected_subject' => 'Attendance correction rejected',
        'rejected_body' => 'Your attendance correction for :date was rejected. Open it to read the reason.',
        'recorded_subject' => 'Attendance corrected by HR',
        'recorded_body' => 'HR recorded a correction of your attendance on :date.',
    ],
];
