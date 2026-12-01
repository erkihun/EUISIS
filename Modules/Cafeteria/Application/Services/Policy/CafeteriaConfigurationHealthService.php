<?php

declare(strict_types=1);

namespace Modules\Cafeteria\Application\Services\Policy;

use Illuminate\Support\Carbon;
use Modules\Cafeteria\Domain\Enums\CafeteriaGrantStatus;
use Modules\Cafeteria\Domain\Enums\CafeteriaPolicyStatus;
use Modules\Cafeteria\Domain\Models\CafeteriaServiceAssignment;
use Modules\Cafeteria\Domain\Models\CafeteriaServiceNetwork;
use Modules\Cafeteria\Domain\Models\CafeteriaServicePolicy;
use Modules\Cafeteria\Domain\Models\OrganizationCafeteriaAccess;

/**
 * Configuration errors that would block or mis-bill scans, for the dashboard.
 * Nothing here renews or changes a policy.
 *
 *  - missing_policy          active service assignment, no binding policy today and none approved for a later date
 *  - access_without_policy   organization may eat in a network, but no policy prices it, today or from a later date
 *  - starting_later          an approved policy whose first day is still ahead, where nothing binds today:
 *                            not an error, but scans are refused until that day
 *  - policy_without_access   a binding policy, but the organization has no access to use it
 *  - expiring                a binding policy ends soon and no successor is approved
 *  - pending                 access, assignments and policies awaiting a decision
 */
class CafeteriaConfigurationHealthService
{
    /**
     * @param  list<string>|null  $organizationIds  null = every organization
     * @return array<string, mixed>
     */
    public function summary(?array $organizationIds = null, ?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $scoped = fn ($query) => $organizationIds === null ? $query : $query->whereIn('organization_id', $organizationIds);

        $bindingToday = $scoped(CafeteriaServicePolicy::query()->bindingOn($today))
            ->get(['id', 'organization_id', 'provider_id', 'cafeteria_service_network_id', 'cafeteria_id', 'cafeteria_service_assignment_id', 'effective_to', 'policy_group_id', 'version_no']);

        $networkProviders = CafeteriaServiceNetwork::query()->pluck('provider_id', 'id');

        // Approved policies whose first day is still ahead. They bind from that
        // day on their own, so what they cover is not "missing a policy": the
        // dashboard said so the moment a policy for tomorrow was approved.
        $upcoming = $scoped(CafeteriaServicePolicy::query()
            ->whereIn('status', CafeteriaPolicyStatus::binding())
            ->whereDate('effective_from', '>', $today->toDateString()))
            ->with(['organization:id,name_en,name_am,code', 'provider:id,name_en,name_am,provider_code'])
            ->orderBy('effective_from')
            ->get();
        $covers = fn (CafeteriaServicePolicy $p, OrganizationCafeteriaAccess $access): bool => $p->organization_id === $access->organization_id
            && $p->provider_id === $access->network?->provider_id
            && ($p->cafeteria_service_network_id === null || $p->cafeteria_service_network_id === $access->cafeteria_service_network_id);

        $missingPolicy = $scoped(CafeteriaServiceAssignment::query()->effectiveOn($today))
            ->with(['organization:id,name_en,name_am,code', 'provider:id,name_en,name_am,provider_code'])
            ->get()
            ->filter(fn (CafeteriaServiceAssignment $assignment): bool => ! $bindingToday->contains('cafeteria_service_assignment_id', $assignment->id)
                && ! $upcoming->contains('cafeteria_service_assignment_id', $assignment->id))
            ->map(fn (CafeteriaServiceAssignment $a): array => [
                'id' => $a->id,
                'organization' => $a->organization?->only(['id', 'name_en', 'name_am', 'code']),
                'provider' => $a->provider?->only(['id', 'name_en', 'name_am', 'provider_code']),
            ])->values()->all();

        $accessToday = $scoped(OrganizationCafeteriaAccess::query()->effectiveOn($today))
            ->with(['organization:id,name_en,name_am,code', 'network:id,name_en,name_am,code,provider_id'])
            ->get();

        $accessWithoutPolicy = $accessToday
            ->filter(fn (OrganizationCafeteriaAccess $access): bool => ! $bindingToday->contains(fn (CafeteriaServicePolicy $p): bool => $covers($p, $access))
                && ! $upcoming->contains(fn (CafeteriaServicePolicy $p): bool => $covers($p, $access)))
            ->map(fn (OrganizationCafeteriaAccess $a): array => [
                'id' => $a->id,
                'organization' => $a->organization?->only(['id', 'name_en', 'name_am', 'code']),
                'network' => $a->network?->only(['id', 'name_en', 'name_am', 'code']),
            ])->values()->all();

        $policyWithoutAccess = $bindingToday
            ->filter(fn (CafeteriaServicePolicy $policy): bool => ! $accessToday->contains(
                fn (OrganizationCafeteriaAccess $a): bool => $a->organization_id === $policy->organization_id
                    && ($policy->cafeteria_service_network_id === null
                        ? ($networkProviders[$a->cafeteria_service_network_id] ?? null) === $policy->provider_id
                        : $a->cafeteria_service_network_id === $policy->cafeteria_service_network_id),
            ))
            ->map(fn (CafeteriaServicePolicy $p): array => ['id' => $p->id, 'organization_id' => $p->organization_id, 'version_no' => $p->version_no])
            ->values()->all();

        $horizon = $today->copy()->addDays((int) config('cafeteria.policy_expiry_warning_days', 30));
        $expiring = $bindingToday
            ->filter(fn (CafeteriaServicePolicy $p): bool => $p->effective_to !== null && $p->effective_to->lte($horizon))
            ->filter(fn (CafeteriaServicePolicy $p): bool => ! CafeteriaServicePolicy::query()
                ->where('policy_group_id', $p->policy_group_id)
                ->where('version_no', '>', $p->version_no)
                ->whereIn('status', CafeteriaPolicyStatus::binding())
                ->exists())
            ->map(fn (CafeteriaServicePolicy $p): array => ['id' => $p->id, 'organization_id' => $p->organization_id, 'effective_to' => $p->effective_to->toDateString()])
            ->values()->all();

        // Only where nothing binds today: a next version waiting behind a
        // policy that is in force needs no notice.
        $startingLater = $upcoming
            ->filter(fn (CafeteriaServicePolicy $p): bool => ! $bindingToday->contains('cafeteria_service_assignment_id', $p->cafeteria_service_assignment_id))
            ->unique('cafeteria_service_assignment_id')
            ->map(fn (CafeteriaServicePolicy $p): array => [
                'id' => $p->id,
                'organization' => $p->organization?->only(['id', 'name_en', 'name_am', 'code']),
                'provider' => $p->provider?->only(['id', 'name_en', 'name_am', 'provider_code']),
                'effective_from' => $p->effective_from->toDateString(),
            ])->values()->all();

        return [
            'missing_policy' => $missingPolicy,
            'access_without_policy' => $accessWithoutPolicy,
            'starting_later' => $startingLater,
            'policy_without_access' => $policyWithoutAccess,
            'expiring' => $expiring,
            'pending' => [
                'access' => $scoped(OrganizationCafeteriaAccess::query()->where('status', CafeteriaGrantStatus::PendingApproval->value))->count(),
                'assignments' => $scoped(CafeteriaServiceAssignment::query()->where('status', CafeteriaGrantStatus::PendingApproval->value))->count(),
                'policies' => $scoped(CafeteriaServicePolicy::query()->where('status', CafeteriaPolicyStatus::UnderReview->value))->count(),
            ],
        ];
    }
}
