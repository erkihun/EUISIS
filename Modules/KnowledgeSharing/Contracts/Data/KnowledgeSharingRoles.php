<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Contracts\Data;

/**
 * Permission sets for the default roles that carry knowledge-sharing duties
 * (ADR 0068). Shared by DefaultRoleMatrix so the two cannot drift apart.
 *
 * Reading and sharing belong to every employee. Deciding what is published
 * belongs to the central institution alone: the two central roles are global
 * and are given only to its staff.
 */
final class KnowledgeSharingRoles
{
    public const REVIEWER_ROLE = 'Knowledge Reviewer';

    public const ADMINISTRATOR_ROLE = 'Knowledge Administrator';

    /** Roles this module adds; its migration creates them where they are missing. */
    public const CENTRAL_ROLES = [self::REVIEWER_ROLE, self::ADMINISTRATOR_ROLE];

    /** Every employee: read what was published, and offer knowledge of their own for review. */
    public const EMPLOYEE_PERMISSIONS = [
        'knowledge_sharing.view',
        'knowledge_sharing.share',
    ];

    /** Heads and administrators of an institution: also offer knowledge in the institution's name. */
    public const ORGANIZATIONAL_ADMIN_PERMISSIONS = [
        'knowledge_sharing.view',
        'knowledge_sharing.share',
        'knowledge_sharing.share_for_institution',
    ];

    /** Central reviewer: approve, send back or refuse what was offered. */
    public const REVIEWER_PERMISSIONS = [
        'knowledge_sharing.view',
        'knowledge_sharing.share',
        'knowledge_sharing.review',
    ];

    /** Central administrator: review, take published knowledge down, answer reports, keep categories and settings. */
    public const ADMINISTRATOR_PERMISSIONS = [
        'knowledge_sharing.view',
        'knowledge_sharing.share',
        'knowledge_sharing.review',
        'knowledge_sharing.manage',
    ];
}
