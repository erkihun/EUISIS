<?php

declare(strict_types=1);

/*
 * Knowledge sharing permissions (ADR 0068, Modules/KnowledgeSharing/README.md).
 *
 *   view     read the knowledge the central institution approved
 *   share    offer knowledge of one's own for review
 *   share_for_institution  offer knowledge in the name of one's institution
 *   review   the central institution: approve, send back or refuse
 *   manage   the central institution: take down, answer reports, categories and settings
 * The sets each default role receives are published by the module in
 * Modules\KnowledgeSharing\Contracts\Data\KnowledgeSharingRoles.
 */
$entry = static fn (string $name, int $sortOrder, string $labelEn, string $labelAm, string $descriptionEn, string $descriptionAm): array => [
    'name' => $name,
    'group' => 'knowledge_sharing',
    'sort_order' => $sortOrder,
    'is_system' => false,
    'label_en' => $labelEn,
    'label_am' => $labelAm,
    'description_en' => $descriptionEn,
    'description_am' => $descriptionAm,
];

return [
    $entry('knowledge_sharing.view', 10, 'Read shared knowledge', 'የተጋራ እውቀት ያንብቡ',
        'Read the knowledge that employees and institutions shared and the central institution approved.',
        'ሠራተኞችና ተቋማት ያጋሩትን እና ማዕከላዊው ተቋም ያጸደቀውን እውቀት ማንበብ።'),
    $entry('knowledge_sharing.share', 20, 'Share own knowledge', 'የራስን እውቀት ያጋሩ',
        'Write knowledge in your own name and send it to the central institution for review. Nothing is shown to others before it is approved.',
        'በራስዎ ስም እውቀት መጻፍ እና ለግምገማ ወደ ማዕከላዊው ተቋም መላክ። ከመጽደቁ በፊት ለሌሎች አይታይም።'),
    $entry('knowledge_sharing.share_for_institution', 30, 'Share knowledge for the institution', 'በተቋም ስም እውቀት ያጋሩ',
        'Write knowledge in the name of your institution and send it to the central institution for review.',
        'በተቋምዎ ስም እውቀት መጻፍ እና ለግምገማ ወደ ማዕከላዊው ተቋም መላክ።'),
    $entry('knowledge_sharing.review', 40, 'Review shared knowledge', 'የተጋራ እውቀት ይገምግሙ',
        'For the central institution: read what was sent for review and approve it, send it back or refuse it. Nobody reviews their own.',
        'ለማዕከላዊው ተቋም፦ ለግምገማ የተላከውን ማንበብ እና ማጽደቅ፣ እንዲስተካከል መመለስ ወይም ውድቅ ማድረግ። ማንም የራሱን አይገመግምም።'),
    $entry('knowledge_sharing.manage', 50, 'Manage knowledge sharing', 'የእውቀት ማጋሪያን ያስተዳድሩ',
        'For the central institution: take published knowledge down or put it back, answer reports from readers, and keep the categories and the review time limit.',
        'ለማዕከላዊው ተቋም፦ የወጣ እውቀትን ማንሳት ወይም መመለስ፣ የአንባቢዎችን ጥቆማ መመለስ፣ ምድቦችን እና የግምገማ ቀነ ገደብን ማስተካከል።'),
];
