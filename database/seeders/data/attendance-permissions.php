<?php

declare(strict_types=1);

/*
 * Attendance permissions (ADR 0062, Modules/Attendance/README.md).
 *
 *   view_own            the signed-in employee's own days and check-ins
 *   request_correction  ask for a missing check-in or check-out of an own day
 *   view_team           the days of the people the user supervises
 *   approve_correction  decide the corrections routed to the user as supervisor
 *   view_org            the days of the institutions in the user's scope
 *   manage              decide corrections routed to HR, record corrections for employees
 *   reports.view        the monthly report and its export
 *   devices.manage      register, suspend, revoke the institution's devices
 *   settings.manage     switch attendance on, its start date, tolerance and correction window
 * The sets each default role receives are published by the module in
 * Modules\Attendance\Contracts\Data\AttendanceRoles.
 */
$entry = static fn (string $name, int $sortOrder, string $labelEn, string $labelAm, string $descriptionEn, string $descriptionAm): array => [
    'name' => $name,
    'group' => 'attendance',
    'sort_order' => $sortOrder,
    'is_system' => false,
    'label_en' => $labelEn,
    'label_am' => $labelAm,
    'description_en' => $descriptionEn,
    'description_am' => $descriptionAm,
];

return [
    $entry('attendance.view_own', 10, 'View own attendance', 'የራስን የሥራ ሰዓት ይመልከቱ',
        'See your own working days, check-ins and check-outs.',
        'የራስዎን የሥራ ቀናት፣ የመግቢያና የመውጫ ሰዓቶች ማየት።'),
    $entry('attendance.request_correction', 20, 'Ask for an attendance correction', 'የሰዓት እርማት ይጠይቁ',
        'Ask for a missing check-in or check-out of one of your own days to be added.',
        'ከራስዎ ቀናት በአንዱ የጎደለ የመግቢያ ወይም የመውጫ ሰዓት እንዲጨመር መጠየቅ።'),
    $entry('attendance.view_team', 30, 'View the attendance of your team', 'የቡድንዎን የሥራ ሰዓት ይመልከቱ',
        'See the working days and check-ins of the employees you supervise.',
        'በእርስዎ ሥር ያሉ ሠራተኞችን የሥራ ቀናትና የመግቢያ ሰዓቶች ማየት።'),
    $entry('attendance.approve_correction', 40, 'Decide attendance corrections of your team', 'የቡድንዎን የሰዓት እርማት ይወስኑ',
        'Approve or reject the attendance corrections your team members send to you.',
        'የቡድንዎ አባላት የላኩልዎትን የሰዓት እርማት ጥያቄዎች ማጽደቅ ወይም አለመቀበል።'),
    $entry('attendance.view_org', 50, 'View the attendance of the institution', 'የተቋሙን የሥራ ሰዓት ይመልከቱ',
        'See the working days and check-ins of the employees of the institutions in your scope.',
        'በእርስዎ ወሰን ውስጥ ያሉ ተቋማትን ሠራተኞች የሥራ ቀናትና የመግቢያ ሰዓቶች ማየት።'),
    $entry('attendance.manage', 60, 'Manage attendance corrections', 'የሰዓት እርማቶችን ያስተዳድሩ',
        'Decide the corrections sent to HR and record a correction for an employee, with a reason. Never for yourself.',
        'ወደ ሰው ሀብት የተላኩ የእርማት ጥያቄዎችን መወሰን እና ለሠራተኛ ምክንያት ጠቅሶ እርማት መመዝገብ። ለራስዎ አይፈቀድም።'),
    $entry('attendance.reports.view', 70, 'View attendance reports', 'የሥራ ሰዓት ሪፖርቶችን ይመልከቱ',
        'See the monthly attendance report of the institutions in your scope and download it.',
        'በእርስዎ ወሰን ውስጥ ያሉ ተቋማትን ወርሃዊ የሥራ ሰዓት ሪፖርት ማየትና ማውረድ።'),
    $entry('attendance.devices.manage', 80, 'Manage attendance devices', 'የሰዓት መቆጣጠሪያ መሣሪያዎችን ያስተዳድሩ',
        'Register fingerprint, face and card readers of the institutions in your scope, renew their keys, suspend and revoke them.',
        'በእርስዎ ወሰን ውስጥ ላሉ ተቋማት የአሻራ፣ የፊትና የካርድ መሣሪያዎችን መመዝገብ፣ ቁልፋቸውን ማደስ፣ ማቆምና መሰረዝ።'),
    $entry('attendance.settings.manage', 90, 'Manage attendance settings', 'የሥራ ሰዓት ቅንብሮችን ያስተዳድሩ',
        'Switch attendance on for an institution, set the day it starts, the tolerance for lateness and the correction window.',
        'ለተቋም የሰዓት መቆጣጠሪያን ማስጀመር፣ የሚጀምርበትን ቀን፣ የማርፈድ መታገሻ ደቂቃና የእርማት ጊዜ ገደብ መወሰን።'),
];
