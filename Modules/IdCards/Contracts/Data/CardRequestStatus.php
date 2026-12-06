<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\Data;

enum CardRequestStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Verified = 'verified';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
