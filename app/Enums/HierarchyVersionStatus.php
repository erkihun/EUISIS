<?php

declare(strict_types=1);

namespace App\Enums;

enum HierarchyVersionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    /**
     * A draft and the published version can be edited (ADR 0053); an archived
     * version is history and stays as it was recorded.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Published;
    }
}
