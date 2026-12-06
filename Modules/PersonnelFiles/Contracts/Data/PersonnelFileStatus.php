<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Contracts\Data;

/** The published values of a personnel file's status, closure reason and movements (ADR 0059). */
final class PersonnelFileStatus
{
    public const ACTIVE = 'active';

    public const CLOSED = 'closed';

    /** @var array<int, string> */
    public const CLOSURE_REASONS = ['retired', 'resigned', 'transferred_out', 'terminated', 'deceased', 'other'];

    public const MOVEMENT_TRANSFER = 'transfer';

    public const MOVEMENT_ARCHIVE = 'archive';

    public const IN_TRANSIT = 'in_transit';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';
}
