<?php

declare(strict_types=1);

namespace App\Services\SituationRoom;

use App\Models\User;
use App\Support\Features;

/**
 * The Situation Room category registry: one place that says which categories
 * exist, in what order, which grant opens each, which icon and accent the
 * launcher card uses, and whether it may appear on a wall display. The
 * launcher, the routes, the controller and the tests all read this list, so
 * adding a category is one case here plus its analytics class.
 *
 * Transport and Service Monitoring follow their module flags
 * (config/features.php): off, the category is not listed and its route
 * answers 404 like the module.
 */
enum SituationCategory: string
{
    case Overview = 'overview';
    case Workforce = 'workforce';
    case Structure = 'structure';
    case ServiceDelivery = 'service_delivery';
    case Complaints = 'complaints';
    case Feedback = 'feedback';
    case TipOffs = 'tip_offs';
    case DailyOperations = 'daily_operations';
    case Performance = 'performance';
    case Movement = 'movement';
    case Recruitment = 'recruitment';
    case Credentials = 'credentials';
    case Leave = 'leave';
    case WorkExperience = 'work_experience';
    case Reception = 'reception';
    case FieldWork = 'field_work';
    case ServiceMonitoring = 'service_monitoring';
    case Cafeteria = 'cafeteria';
    case Transport = 'transport';
    case Entitlements = 'entitlements';
    case Communication = 'communication';
    case Letters = 'letters';
    case InstitutionalReporting = 'institutional_reporting';
    case Cases = 'cases';
    case Court = 'court';
    case Assessment = 'assessment';
    case Requests = 'requests';
    case CriticalAttention = 'critical_attention';
    case Trends = 'trends';
    case DataQuality = 'data_quality';

    /** The grant that opens the category, on top of situation_room.view. */
    public function permission(): string
    {
        return match ($this) {
            self::Overview, self::Structure, self::CriticalAttention, self::Trends, self::DataQuality, self::Requests => SituationPermissions::VIEW,
            self::Workforce, self::Movement, self::Recruitment, self::Credentials, self::Leave, self::WorkExperience => SituationPermissions::WORKFORCE,
            self::ServiceDelivery, self::Complaints, self::Feedback, self::TipOffs, self::Reception => SituationPermissions::PUBLIC_VOICE,
            self::DailyOperations, self::FieldWork, self::ServiceMonitoring, self::Entitlements, self::Communication, self::Letters, self::InstitutionalReporting => SituationPermissions::OPERATIONS,
            self::Performance, self::Assessment => SituationPermissions::PERFORMANCE,
            self::Cafeteria => SituationPermissions::CAFETERIA,
            self::Transport => SituationPermissions::TRANSPORT,
            self::Cases, self::Court => SituationPermissions::CASES,
        };
    }

    /** The areas with a page of their own; `command` is the landing page itself. */
    public const AREAS = ['people', 'public_voice', 'operations', 'governance'];

    /** The area the category's page sits under. */
    public function section(): string
    {
        return match ($this) {
            self::Overview, self::CriticalAttention, self::Trends => 'command',
            self::Workforce, self::Structure, self::Movement, self::Recruitment, self::Credentials, self::Leave, self::WorkExperience => 'people',
            self::ServiceDelivery, self::Complaints, self::Feedback, self::TipOffs, self::Reception => 'public_voice',
            self::DailyOperations, self::Performance, self::FieldWork, self::ServiceMonitoring, self::Cafeteria, self::Transport, self::Entitlements, self::Communication, self::Letters, self::InstitutionalReporting => 'operations',
            self::Cases, self::Court, self::Assessment, self::Requests, self::DataQuality => 'governance',
        };
    }

    /** Icon name from resources/js/Components/NavIcons.tsx. */
    public function icon(): string
    {
        return match ($this) {
            self::Overview => 'LayoutDashboard',
            self::Workforce => 'Users',
            self::Structure => 'NetworkIcon',
            self::ServiceDelivery => 'HandshakeIcon',
            self::Complaints => 'MessageSquareIcon',
            self::Feedback => 'StarIcon',
            self::TipOffs => 'MegaphoneIcon',
            self::DailyOperations => 'ClipboardListIcon',
            self::Performance => 'TrendingUpIcon',
            self::Movement => 'ArrowLeftRightIcon',
            self::FieldWork => 'MapPinned',
            self::ServiceMonitoring => 'ClipboardCheckIcon',
            self::Cafeteria => 'ReceiptTextIcon',
            self::Transport => 'BusIcon',
            self::Cases => 'ScaleIcon',
            self::Court => 'GavelIcon',
            self::Recruitment => 'UserPlusIcon',
            self::Credentials => 'IdCardIcon',
            self::Leave => 'CalendarMarkIcon',
            self::WorkExperience => 'FileCheckIcon',
            self::Letters => 'MailIcon',
            self::InstitutionalReporting => 'FileTextIcon',
            self::Reception => 'InboxInIcon',
            self::Entitlements => 'WalletIcon',
            self::Communication => 'ChatIcon',
            self::Assessment => 'RankingIcon',
            self::Requests => 'TaskIcon',
            self::CriticalAttention => 'AlertTriangle',
            self::Trends => 'ActivityIcon',
            self::DataQuality => 'BadgeCheckIcon',
        };
    }

    /** Whether the category may be shown on a wall display (aggregates only, never identities). */
    public function wallEligible(): bool
    {
        // Every area that reports counts and shares. Left out: the data quality checks and the
        // messaging figures (how the system is kept and used, not what the work shows) and the
        // alert rules, which the wall carries on its side rail.
        return ! in_array($this, [self::DataQuality, self::Communication, self::CriticalAttention], true);
    }

    public function visibleTo(User $user): bool
    {
        if ($this === self::Transport && ! Features::enabled('transport')) {
            return false;
        }
        if ($this === self::ServiceMonitoring && ! Features::enabled('service_monitoring')) {
            return false;
        }
        // A page of a module that is switched off has nothing to show.
        $module = match ($this) {
            self::Leave => 'leave',
            self::WorkExperience => 'work_experience',
            self::Letters => 'letters',
            self::InstitutionalReporting => 'reporting',
            default => null,
        };
        if ($module !== null && ! Features::enabled($module)) {
            return false;
        }

        return $user->can(SituationPermissions::VIEW) && $user->can($this->permission());
    }

    /** @return list<self> */
    public static function visibleFor(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $category): bool => $category->visibleTo($user)));
    }

    /** @return array{key: string, section: string, icon: string, wall: bool, href: string} */
    public function toArray(): array
    {
        return [
            'key' => $this->value,
            'section' => $this->section(),
            'icon' => $this->icon(),
            'wall' => $this->wallEligible(),
            'href' => route('situation-room.category', $this->value),
        ];
    }
}
