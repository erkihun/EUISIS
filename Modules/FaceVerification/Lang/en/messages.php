<?php

declare(strict_types=1);

return [
    'flash' => [
        'consent_given' => 'Your consent is recorded. You can now enrol your face.',
        'consent_recorded' => 'The employee\'s signed consent is recorded.',
        'consent_withdrawn' => 'Your consent is withdrawn and your face template has been deleted.',
        'nothing_to_withdraw' => 'There is no consent to withdraw.',
        'enrollment_removed' => 'The face enrolment has been deleted.',
        'not_enrolled' => 'This employee has no face enrolment.',
        'settings_saved' => 'Face verification settings saved.',
    ],

    'errors' => [
        'no_employee' => 'Your account is not linked to an employee record.',
        'employee_not_active' => 'Only active employees can be enrolled.',
        'template_key_missing' => 'Face verification cannot be switched on: the template encryption key (FACE_TEMPLATE_KEY) is not set on the server.',
    ],
];
