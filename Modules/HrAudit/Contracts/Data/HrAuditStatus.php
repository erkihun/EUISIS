<?php

declare(strict_types=1);

namespace Modules\HrAudit\Contracts\Data;

/**
 * The fixed words of the human resource audit (ADR 0070): states, kinds,
 * results, severities and the areas of human resource work an audit covers.
 */
final class HrAuditStatus
{
    public const PLAN_DRAFT = 'draft';

    public const PLAN_APPROVED = 'approved';

    public const ENGAGEMENT_PLANNED = 'planned';

    public const ENGAGEMENT_FIELDWORK = 'fieldwork';

    public const ENGAGEMENT_REPORTED = 'reported';

    public const ENGAGEMENT_CLOSED = 'closed';

    public const ENGAGEMENT_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const ENGAGEMENT_STATUSES = [
        self::ENGAGEMENT_PLANNED, self::ENGAGEMENT_FIELDWORK, self::ENGAGEMENT_REPORTED,
        self::ENGAGEMENT_CLOSED, self::ENGAGEMENT_CANCELLED,
    ];

    public const TYPE_REGULAR = 'regular';

    public const TYPE_SPECIAL = 'special';

    public const TYPE_FOLLOW_UP = 'follow_up';

    /** @var array<int, string> */
    public const ENGAGEMENT_TYPES = [self::TYPE_REGULAR, self::TYPE_SPECIAL, self::TYPE_FOLLOW_UP];

    public const CHECK_PENDING = 'pending';

    public const CHECK_COMPLIANT = 'compliant';

    public const CHECK_NON_COMPLIANT = 'non_compliant';

    public const CHECK_NOT_APPLICABLE = 'not_applicable';

    /** @var array<int, string> the results an auditor records (pending is the start) */
    public const CHECK_RESULTS = [self::CHECK_COMPLIANT, self::CHECK_NON_COMPLIANT, self::CHECK_NOT_APPLICABLE];

    public const SAMPLE_PENDING = 'pending';

    public const SAMPLE_CLEAR = 'clear';

    public const SAMPLE_EXCEPTION = 'exception';

    /** @var array<int, string> */
    public const SAMPLE_OUTCOMES = [self::SAMPLE_CLEAR, self::SAMPLE_EXCEPTION];

    public const FINDING_DRAFT = 'draft';

    public const FINDING_ISSUED = 'issued';

    public const FINDING_RESPONDED = 'responded';

    public const FINDING_ACTION = 'action';

    public const FINDING_IMPLEMENTED = 'implemented';

    public const FINDING_CLOSED = 'closed';

    public const FINDING_WITHDRAWN = 'withdrawn';

    /** @var array<int, string> */
    public const FINDING_STATUSES = [
        self::FINDING_DRAFT, self::FINDING_ISSUED, self::FINDING_RESPONDED, self::FINDING_ACTION,
        self::FINDING_IMPLEMENTED, self::FINDING_CLOSED, self::FINDING_WITHDRAWN,
    ];

    /** @var array<int, string> findings that still ask something of somebody */
    public const FINDING_OPEN = [self::FINDING_ISSUED, self::FINDING_RESPONDED, self::FINDING_ACTION, self::FINDING_IMPLEMENTED];

    /** @var array<int, string> what the audited institution may read (never a draft) */
    public const FINDING_VISIBLE_TO_INSTITUTION = [
        self::FINDING_ISSUED, self::FINDING_RESPONDED, self::FINDING_ACTION, self::FINDING_IMPLEMENTED, self::FINDING_CLOSED, self::FINDING_WITHDRAWN,
    ];

    public const RESPONSE_ACCEPTED = 'accepted';

    public const RESPONSE_DISPUTED = 'disputed';

    /** @var array<int, string> */
    public const RESPONSE_DECISIONS = [self::RESPONSE_ACCEPTED, self::RESPONSE_DISPUTED];

    public const SEVERITY_LOW = 'low';

    public const SEVERITY_MEDIUM = 'medium';

    public const SEVERITY_HIGH = 'high';

    public const SEVERITY_CRITICAL = 'critical';

    /** @var array<int, string> from the lightest to the gravest */
    public const SEVERITIES = [self::SEVERITY_LOW, self::SEVERITY_MEDIUM, self::SEVERITY_HIGH, self::SEVERITY_CRITICAL];

    public const OBSERVATION_OPEN = 'open';

    public const OBSERVATION_CONVERTED = 'converted';

    public const OBSERVATION_DISMISSED = 'dismissed';

    public const OBSERVATION_RESOLVED = 'resolved';

    /** @var array<int, string> */
    public const OBSERVATION_STATUSES = [
        self::OBSERVATION_OPEN, self::OBSERVATION_CONVERTED, self::OBSERVATION_DISMISSED, self::OBSERVATION_RESOLVED,
    ];

    public const SIDE_AUDITOR = 'auditor';

    public const SIDE_INSTITUTION = 'institution';

    /** @var array<int, string> the areas of human resource work an audit covers */
    public const AREAS = [
        'recruitment', 'placement', 'promotion', 'transfer', 'records', 'pay', 'leave', 'discipline', 'performance', 'separation',
    ];
}
