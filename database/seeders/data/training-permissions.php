<?php

declare(strict_types=1);

/*
 * Training permissions (ADR 0069, Modules/Training/README.md).
 *
 *   view_own       the signed-in employee's own trainings, and their evaluation of a finished one
 *   needs.manage   enter and send the training needs of the institutions in scope, and put their employees forward
 *   manage         the training unit: rounds, the consolidated needs, the yearly plan, sessions, participants, results
 *   reports.view   the training figures: every institution for the training unit, the institutions in scope for others
 * The sets each default role receives are published by the module in
 * Modules\Training\Contracts\Data\TrainingRoles.
 */
$entry = static fn (string $name, int $sortOrder, string $labelEn, string $labelAm, string $descriptionEn, string $descriptionAm): array => [
    'name' => $name,
    'group' => 'training',
    'sort_order' => $sortOrder,
    'is_system' => false,
    'label_en' => $labelEn,
    'label_am' => $labelAm,
    'description_en' => $descriptionEn,
    'description_am' => $descriptionAm,
];

return [
    $entry('training.view_own', 10, 'View own trainings', 'የራስን ሥልጠናዎች ይመልከቱ',
        'See the trainings you are invited to and have taken, and give your opinion on a finished one.',
        'የተጠሩባቸውንና የወሰዷቸውን ሥልጠናዎች ማየት፣ ስለተጠናቀቀ ሥልጠና አስተያየት መስጠት።'),
    $entry('training.needs.manage', 20, 'Send training needs', 'የሥልጠና ፍላጎት ያቅርቡ',
        'Enter and send the training needs of your institution, and put its employees forward for a training.',
        'የተቋምዎን የሥልጠና ፍላጎት መመዝገብና መላክ፣ ሠራተኞቹን ለሥልጠና ማቅረብ።'),
    $entry('training.manage', 30, 'Run training', 'ሥልጠናን ያስተዳድሩ',
        'Open the needs collection, decide on the needs of every institution, keep the yearly plan, schedule trainings, confirm participants and record results.',
        'የፍላጎት መሰብሰቢያ ዙር መክፈት፣ በሁሉም ተቋማት ፍላጎት ላይ መወሰን፣ ዓመታዊ ዕቅዱን መያዝ፣ ሥልጠና ማውጣት፣ ተሳታፊዎችን ማረጋገጥና ውጤት መመዝገብ።'),
    $entry('training.reports.view', 40, 'View training figures', 'የሥልጠና ሪፖርት ይመልከቱ',
        'See how many employees were trained, by institution and by field of training.',
        'በተቋምና በሥልጠና ዘርፍ ምን ያህል ሠራተኞች እንደሰለጠኑ ማየት።'),
];
