<?php

declare(strict_types=1);

namespace Modules\Grievance\Domain\Enums;

/**
 * Why a Team/Directorate/Bureau Head member's term ended (owner decisions
 * 2026-11-07 and 2026-12-01). The term ends by itself when the employee leaves
 * the work unit, the job position or the service (ADR 0047).
 */
enum GrievanceUnitEndReason: string
{
    case TransferredOrganization = 'transferred_organization';
    case TransferredUnit = 'transferred_unit';
    case ChangedPosition = 'changed_position';
    case LeftService = 'left_service';
    case Retired = 'retired';
    case Dismissed = 'dismissed';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
