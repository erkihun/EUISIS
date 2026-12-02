<?php

declare(strict_types=1);

namespace App\Services\Intelligence\Alerts;

use App\Models\User;
use App\Services\Intelligence\IntelligencePermissions;
use App\Services\OrganizationScope\OrganizationScopeService;

/**
 * Which alert domains a person may read. Technical alerts follow the system
 * grants; business alerts are city-wide figures, so they need a business
 * grant and an unrestricted organization scope.
 */
final class AlertVisibility
{
    public function __construct(private readonly OrganizationScopeService $scope) {}

    /** @return list<string> */
    public function domains(User $user): array
    {
        $domains = [];
        if ($user->can(IntelligencePermissions::INCIDENTS) || $user->can(IntelligencePermissions::SYSTEM_HEALTH)) {
            $domains[] = 'technical';
        }
        $business = array_filter(IntelligencePermissions::business(), fn (string $p): bool => $p !== IntelligencePermissions::KNOWLEDGE && $user->can($p));
        if ($business !== [] && $this->scope->isUnrestricted($user)) {
            $domains[] = 'business';
        }

        return $domains;
    }
}
