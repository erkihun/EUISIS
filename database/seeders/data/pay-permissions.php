<?php

declare(strict_types=1);

/*
 * Pay and benefits permissions (ADR 0054, Modules/Pay/README.md).
 *
 * Pay is the most sensitive data in the system, so the duties are separated:
 *   own         the employee reading their own pay
 *   institution reading and recording the pay of the employees in one's organization scope
 *   settings    the salary scale, the allowance types and the rates
 *   reports     aggregates per institution, never a person
 * The sets each default role receives are published by the module in
 * Modules\Pay\Contracts\Data\PayRoles.
 */
$entry = static fn (string $name, int $sortOrder, string $labelEn, string $labelAm, string $descriptionEn, string $descriptionAm): array => [
    'name' => $name,
    'group' => 'pay',
    'sort_order' => $sortOrder,
    'is_system' => false,
    'label_en' => $labelEn,
    'label_am' => $labelAm,
    'description_en' => $descriptionEn,
    'description_am' => $descriptionAm,
];

return [
    $entry('pay.view_own', 10, 'View own pay', 'የራስን ደመወዝ ይመልከቱ',
        'See your own salary, allowances and the monthly estimate.',
        'የራስዎን ደመወዝ፣ አበሎች እና የወር ግምት ይመልከቱ።'),
    $entry('pay.view_org', 20, 'View employees\' pay', 'የሠራተኞች ደመወዝ ይመልከቱ',
        'Read the salary and allowances of the employees in your organization scope.',
        'በእርስዎ የተቋም ወሰን ውስጥ ያሉ ሠራተኞችን ደመወዝና አበል ያንብቡ።'),
    $entry('pay.manage', 30, 'Record pay', 'ደመወዝ ይመዝግቡ',
        'Open salary lines and allowances for the employees in your organization scope.',
        'በእርስዎ የተቋም ወሰን ውስጥ ላሉ ሠራተኞች የደመወዝ መስመርና አበል ይመዝግቡ።'),
    $entry('pay.settings.manage', 40, 'Manage pay settings', 'የደመወዝ ቅንብሮችን ያስተዳድሩ',
        'Maintain the salary scale, the allowance types and the pension and tax rates.',
        'የደመወዝ ስኬል፣ የአበል ዓይነቶች እና የጡረታና የግብር መጠኖችን ያስተዳድሩ።'),
    $entry('pay.reports.view', 50, 'View pay reports', 'የደመወዝ ሪፖርቶችን ይመልከቱ',
        'See pay totals per institution. No individual figure is shown.',
        'በተቋም የተጠቃለለ የደመወዝ ድምር ይመልከቱ። የግለሰብ አኃዝ አይታይም።'),
];
