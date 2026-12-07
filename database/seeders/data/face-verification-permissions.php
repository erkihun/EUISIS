<?php

declare(strict_types=1);

/*
 * Face verification permissions (ADR 0063, Modules/FaceVerification/README.md).
 *
 *   self              the signed-in employee's own consent, enrolment, test and withdrawal
 *   view              which employees in the user's scope are enrolled
 *   enroll            record a signed consent, enrol an employee at the officer's camera, remove a template
 *   attempts.view     the log of face checks in the user's scope
 *   settings.manage   the city-wide rules: on/off, threshold, lockout, retention (administrators only)
 * The sets each default role receives are published by the module in
 * Modules\FaceVerification\Contracts\Data\FaceVerificationRoles.
 */
$entry = static fn (string $name, int $sortOrder, string $labelEn, string $labelAm, string $descriptionEn, string $descriptionAm): array => [
    'name' => $name,
    'group' => 'face_verification',
    'sort_order' => $sortOrder,
    'is_system' => false,
    'label_en' => $labelEn,
    'label_am' => $labelAm,
    'description_en' => $descriptionEn,
    'description_am' => $descriptionAm,
];

return [
    $entry('face-verification.self', 10, 'Use face verification for yourself', 'የፊት ማረጋገጫን ለራስ መጠቀም',
        'Give or withdraw your own consent, enrol your own face and test it.',
        'የራስዎን ፈቃድ መስጠት ወይም መሰረዝ፣ የራስዎን ፊት መመዝገብና መሞከር።'),
    $entry('face-verification.view', 20, 'View face enrolments', 'የፊት ምዝገባዎችን ማየት',
        'See which employees of the institutions in your scope have enrolled their face.',
        'በእርስዎ ኃላፊነት ሥር ባሉ ተቋማት የትኞቹ ሠራተኞች ፊታቸውን እንዳስመዘገቡ ማየት።'),
    $entry('face-verification.enroll', 30, 'Enrol employee faces', 'የሠራተኞችን ፊት መመዝገብ',
        'Record an employee\'s signed consent, enrol their face at your camera and remove an enrolment.',
        'የሠራተኛን የተፈረመ ፈቃድ መመዝገብ፣ ፊቱን በእርስዎ ካሜራ መመዝገብና ምዝገባን መሰረዝ።'),
    $entry('face-verification.attempts.view', 40, 'View face check log', 'የፊት ማረጋገጫ መዝገብን ማየት',
        'See every face check in your scope: when, where, the result and the reason.',
        'በእርስዎ ኃላፊነት ሥር የተደረገውን እያንዳንዱን የፊት ማረጋገጫ፣ ጊዜውን፣ ቦታውን፣ ውጤቱንና ምክንያቱን ማየት።'),
    $entry('face-verification.settings.manage', 50, 'Manage face verification settings', 'የፊት ማረጋገጫ ቅንብሮችን ማስተዳደር',
        'Switch face verification on or off for the city and set the match threshold, the lockout and how long the log is kept.',
        'የፊት ማረጋገጫን ለከተማው ማብራት ወይም ማጥፋት፣ የማዛመጃ ደረጃውን፣ የእገዳውን ሕግና መዝገቡ የሚቆይበትን ጊዜ መወሰን።'),
];
