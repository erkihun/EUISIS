<?php

declare(strict_types=1);

/*
 * Personnel file permissions (ADR 0059, Modules/PersonnelFiles/README.md).
 *
 *   view            files kept by, or of employees serving in, the institutions in the user's scope
 *   view_all        every file of the city, read only: the central records and archive unit
 *   manage          the institution's records work: open files, scan documents, send and close files
 *   archive.manage  the central unit: register archived files, receive closed files, shelve them
 *   settings.manage which institution is the central unit, and the document types
 * The sets each default role receives are published by the module in
 * Modules\PersonnelFiles\Contracts\Data\PersonnelFileRoles.
 */
$entry = static fn (string $name, int $sortOrder, string $labelEn, string $labelAm, string $descriptionEn, string $descriptionAm): array => [
    'name' => $name,
    'group' => 'personnel_files',
    'sort_order' => $sortOrder,
    'is_system' => false,
    'label_en' => $labelEn,
    'label_am' => $labelAm,
    'description_en' => $descriptionEn,
    'description_am' => $descriptionAm,
];

return [
    $entry('personnel_files.view', 10, 'View personnel files', 'የሠራተኛ ማህደሮችን ይመልከቱ',
        'See the personnel files and scanned documents kept by the institutions in your scope, or of employees serving there.',
        'በእርስዎ ወሰን ውስጥ ባሉ ተቋማት የተያዙትን ወይም እዚያ የሚያገለግሉ ሠራተኞችን ማህደሮችና የተቃኙ ሰነዶች ማየት።'),
    $entry('personnel_files.view_all', 20, 'View every personnel file of the city', 'የከተማውን ሁሉንም የሠራተኛ ማህደሮች ይመልከቱ',
        'See every personnel file of the city administration, active and closed, read only. For the central records and archive unit.',
        'የከተማ አስተዳደሩን ንቁና ዝግ የሠራተኛ ማህደሮች በሙሉ ያለማሻሻል ማየት። ለማዕከላዊው የሪከርድና ማህደር ክፍል የሚሰጥ ነው።'),
    $entry('personnel_files.manage', 30, 'Keep personnel files', 'የሠራተኛ ማህደሮችን ይያዙ',
        'Open files, scan, replace and remove documents, send files to another institution, close files and receive files sent to your institution.',
        'ማህደር መክፈት፣ ሰነዶችን መቃኘት፣ መተካትና ማስወገድ፣ ማህደርን ወደ ሌላ ተቋም መላክ፣ ማህደር መዝጋት እና ወደ ተቋምዎ የተላከ ማህደር መቀበል።'),
    $entry('personnel_files.archive.manage', 40, 'Keep the central archive', 'ማዕከላዊውን ማህደር ይያዙ',
        'Register the files of people who left before the system existed, receive closed files sent to the central unit and record where they are shelved.',
        'ሥርዓቱ ከመጀመሩ በፊት የለቀቁ ሰዎችን ማህደሮች መመዝገብ፣ ወደ ማዕከላዊው ክፍል የተላኩ ዝግ ማህደሮችን መቀበል እና የተቀመጡበትን ቦታ መመዝገብ።'),
    $entry('personnel_files.settings.manage', 50, 'Manage personnel file settings', 'የሠራተኛ ማህደር ቅንብሮችን ያስተዳድሩ',
        'Choose the institution that runs the central records and archive unit, and keep the list of document types.',
        'ማዕከላዊውን የሪከርድና ማህደር ክፍል የሚያስተዳድረውን ተቋም መምረጥ እና የሰነድ ዓይነቶችን ዝርዝር መያዝ።'),
];
