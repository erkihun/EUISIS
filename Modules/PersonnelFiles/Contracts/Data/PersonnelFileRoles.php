<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Contracts\Data;

/**
 * Permission sets for the default roles that keep personnel files (ADR 0059).
 * Shared by DefaultRoleMatrix so the two cannot drift apart. A permission is
 * never enough on its own: an institution works on the files it holds, inside
 * its organization scope; only view_all reads beyond it.
 */
final class PersonnelFileRoles
{
    /** The records unit of an institution. */
    public const RECORDS_ROLE = 'Personnel Records Officer';

    /** The central records and archive unit of the city. */
    public const CENTRAL_ROLE = 'Central Records Officer';

    /** @var array<int, string> */
    public const RECORDS_PERMISSIONS = [
        'personnel_files.view',
        'personnel_files.manage',
    ];

    /** @var array<int, string> */
    public const CENTRAL_PERMISSIONS = [
        'personnel_files.view',
        'personnel_files.view_all',
        'personnel_files.manage',
        'personnel_files.archive.manage',
        'personnel_files.settings.manage',
    ];

    /** HR officers keep the files of their institution when it has no separate records unit. */
    public const HR_PERMISSIONS = [
        'personnel_files.view',
        'personnel_files.manage',
    ];

    /** Organizational administrators and heads of institutions read the files of their institution. */
    public const ORGANIZATIONAL_ADMIN_PERMISSIONS = [
        'personnel_files.view',
    ];
}
