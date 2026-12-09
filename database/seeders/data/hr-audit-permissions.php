<?php

declare(strict_types=1);

/*
 * Human resource audit permissions (ADR 0070, Modules/HrAudit/README.md).
 *
 *   view              the audit unit: plans, audits, working papers, findings and observations of the city
 *   conduct           the audit unit: do the audits one is assigned to, write findings, follow them up
 *   manage            the audit unit's head: plans, opening and assigning audits, issuing reports, closing
 *   settings.manage   which work unit is the audit unit, the rules, the checklist
 *   findings.view     an institution: the findings issued to the institutions in scope
 *   findings.respond  an institution: answer those findings and report the correction
 * The sets each default role receives are published by the module in
 * Modules\HrAudit\Contracts\Data\HrAuditRoles.
 */
$entry = static fn (string $name, int $sortOrder, string $labelEn, string $labelAm, string $descriptionEn, string $descriptionAm): array => [
    'name' => $name,
    'group' => 'hr_audit',
    'sort_order' => $sortOrder,
    'is_system' => false,
    'label_en' => $labelEn,
    'label_am' => $labelAm,
    'description_en' => $descriptionEn,
    'description_am' => $descriptionAm,
];

return [
    $entry('hr_audit.view', 10, 'View the human resource audit', 'የሰው ሀብት ኦዲትን ይመልከቱ',
        'See the audit plans, audits, working papers, findings and observations of every institution. Works only for staff placed in the audit work unit.',
        'የሁሉንም ተቋማት የኦዲት ዕቅዶች፣ ኦዲቶች፣ የሥራ ወረቀቶች፣ ግኝቶች እና ምልከታዎች ማየት። የሚሠራው በኦዲት የሥራ ክፍል ለተመደቡ ሠራተኞች ብቻ ነው።'),
    $entry('hr_audit.conduct', 20, 'Conduct human resource audits', 'የሰው ሀብት ኦዲት ያካሂዱ',
        'Work on the audits you are assigned to: fill the checklist, review the sample, write findings, review answers and confirm corrections. Works only for staff placed in the audit work unit.',
        'በተመደቡበት ኦዲት ላይ መሥራት፤ የፍተሻ ዝርዝሩን መሙላት፣ ናሙናውን መመርመር፣ ግኝት መጻፍ፣ ምላሾችን መገምገም እና እርምቶችን ማረጋገጥ። የሚሠራው በኦዲት የሥራ ክፍል ለተመደቡ ሠራተኞች ብቻ ነው።'),
    $entry('hr_audit.manage', 30, 'Lead the human resource audit', 'የሰው ሀብት ኦዲትን ይምሩ',
        'Prepare and approve the yearly plan, open audits and assign their teams, issue the findings to the institution, close or cancel audits. Works only for staff placed in the audit work unit.',
        'ዓመታዊ ዕቅድ ማዘጋጀትና ማጽደቅ፣ ኦዲት መክፈትና ቡድን መመደብ፣ ግኝቶችን ለተቋሙ ማሳወቅ፣ ኦዲት መዝጋት ወይም መሰረዝ። የሚሠራው በኦዲት የሥራ ክፍል ለተመደቡ ሠራተኞች ብቻ ነው።'),
    $entry('hr_audit.settings.manage', 40, 'Manage human resource audit settings', 'የሰው ሀብት ኦዲት ቅንብሮችን ያስተዳድሩ',
        'Choose the work unit that is the audit unit, set the time limits and the automatic checks, and keep the checklist.',
        'የኦዲት የሥራ ክፍሉን መምረጥ፣ የጊዜ ገደቦችንና አውቶማቲክ ፍተሻዎችን መወሰን እና የፍተሻ ዝርዝሩን መያዝ።'),
    $entry('hr_audit.findings.view', 50, 'View audit findings of the institution', 'የተቋሙን የኦዲት ግኝቶች ይመልከቱ',
        'See the audit findings issued to the institutions in your scope, with their answers and corrections. Drafts and the auditors\' working papers are never shown.',
        'በእርስዎ ወሰን ውስጥ ላሉ ተቋማት የተላለፉ የኦዲት ግኝቶችን ከምላሻቸውና ከእርምታቸው ጋር ማየት። ረቂቆች እና የኦዲተሮች የሥራ ወረቀቶች ፈጽሞ አይታዩም።'),
    $entry('hr_audit.findings.respond', 60, 'Answer audit findings', 'ለኦዲት ግኝቶች ምላሽ ይስጡ',
        'Answer the findings issued to the institutions in your scope, give the correction plan and report when the correction is done.',
        'በእርስዎ ወሰን ውስጥ ላሉ ተቋማት ለተላለፉ ግኝቶች ምላሽ መስጠት፣ የእርምት ዕቅድ ማቅረብ እና እርምቱ ሲጠናቀቅ ማሳወቅ።'),
];
