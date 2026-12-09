<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Contracts\Data;

/** The state of one version of a shared item (ADR 0068). */
enum KnowledgeStatus: string
{
    /** Being written; only the author sees it. */
    case Draft = 'draft';
    /** Waiting for the central reviewer. */
    case Submitted = 'submitted';
    /** Sent back to the author to correct, with the reason. */
    case Returned = 'returned';
    /** Refused, with the reason. */
    case Rejected = 'rejected';
    /** Approved: the version readers see. */
    case Published = 'published';
    /** Was published; a newer approved version replaced it. */
    case Superseded = 'superseded';

    /** The author may still change the text. */
    public function editable(): bool
    {
        return $this === self::Draft || $this === self::Returned;
    }
}
