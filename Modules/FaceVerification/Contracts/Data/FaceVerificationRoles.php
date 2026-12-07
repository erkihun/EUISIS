<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Contracts\Data;

/**
 * Permission sets for the default roles that carry face verification duties
 * (ADR 0063), shared by DefaultRoleMatrix so the two cannot drift apart. A
 * permission is never enough on its own: an employee acts only on their own
 * record, an officer only inside their organization scope.
 */
final class FaceVerificationRoles
{
    /** @var array<int, string> */
    public const EMPLOYEE_PERMISSIONS = [
        'face-verification.self',
    ];

    /** HR officers of an institution: consent on paper, enrolment at their camera, the log. */
    public const HR_PERMISSIONS = [
        'face-verification.view',
        'face-verification.enroll',
        'face-verification.attempts.view',
    ];

    /** Organizational administrators: who is enrolled and the log, next to the attendance devices. */
    public const ORGANIZATIONAL_ADMIN_PERMISSIONS = [
        'face-verification.view',
        'face-verification.attempts.view',
    ];
}
