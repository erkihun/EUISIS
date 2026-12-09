<?php

declare(strict_types=1);

namespace Modules\Training\Contracts\Data;

/**
 * Permission sets for the default roles that carry training duties
 * (ADR 0069). Shared by DefaultRoleMatrix so the two cannot drift apart.
 */
final class TrainingRoles
{
    /** The city's training unit: the only body that plans and gives training. */
    public const COORDINATOR_ROLE = 'Training Coordinator';

    /** @var array<int, string> */
    public const EMPLOYEE_PERMISSIONS = [
        'training.view_own',
    ];

    /** HR officers of an institution: its needs, its nominees, its figures. */
    public const HR_PERMISSIONS = [
        'training.needs.manage',
        'training.reports.view',
    ];

    /** The training unit. training.manage is city-wide by nature: it reads every institution's needs. */
    public const COORDINATOR_PERMISSIONS = [
        'dashboard.view',
        'organizations.viewAny', 'organizations.view',
        'employees.viewAny', 'employees.view',
        'training.manage',
        'training.reports.view',
    ];
}
