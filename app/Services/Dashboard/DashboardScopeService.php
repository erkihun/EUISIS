<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\OrganizationScopeType;
use App\Enums\OrganizationStatus;
use App\Models\HierarchyVersion;
use App\Models\Organization;
use App\Models\User;
use App\Services\Hierarchy\StructureTree;
use App\Services\OrganizationScope\OrganizationScopeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DashboardScopeService
{
    public function __construct(
        private readonly OrganizationScopeService $organizationScopeService,
        private readonly StructureTree $structureTree,
    ) {}

    public function resolve(User $user, array $filters): array
    {
        $preset = in_array($filters['date_range'] ?? null, ['today', '7d', '30d', '90d', 'custom'], true)
            ? $filters['date_range']
            : '30d';

        $dateTo = isset($filters['date_to'])
            ? CarbonImmutable::parse((string) $filters['date_to'])->endOfDay()
            : CarbonImmutable::now()->endOfDay();

        $dateFrom = match ($preset) {
            'today' => $dateTo->startOfDay(),
            '7d' => $dateTo->subDays(6)->startOfDay(),
            '90d' => $dateTo->subDays(89)->startOfDay(),
            'custom' => isset($filters['date_from'])
                ? CarbonImmutable::parse((string) $filters['date_from'])->startOfDay()
                : $dateTo->subDays(29)->startOfDay(),
            default => $dateTo->subDays(29)->startOfDay(),
        };

        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->startOfDay(), $dateFrom->endOfDay()];
        }

        $periodDays = max($dateFrom->diffInDays($dateTo) + 1, 1);
        $previousTo = $dateFrom->subSecond();
        $previousFrom = $previousTo->subDays($periodDays - 1)->startOfDay();

        $globalAccess = $user->hasAnyRole(['Super Admin', 'City Admin', 'City-wide Viewer']);
        $baseOrganizationIds = $globalAccess
            ? Organization::query()->pluck('id')
            : $this->organizationScopeService->accessibleOrganizationIds($user);

        $publishedHierarchyVersion = HierarchyVersion::query()
            ->where('status', 'published')
            ->orderByDesc('effective_from')
            ->orderByDesc('created_at')
            ->first();

        $selectedOrganizationId = isset($filters['organization_id']) && $baseOrganizationIds->contains($filters['organization_id'])
            ? (string) $filters['organization_id']
            : null;

        // An institution's figures cover every institution under it, read from
        // the published version or, before approval, the latest draft (ADR
        // 0045). The tree only groups what the viewer may already see: it is
        // never a way into another institution.
        $structureVersion = $this->structureTree->version();

        $organizationIds = match (true) {
            $selectedOrganizationId === null => $baseOrganizationIds,
            $structureVersion === null => collect([$selectedOrganizationId]),
            default => collect($this->structureTree->descendantIds($selectedOrganizationId, $structureVersion))
                ->intersect($baseOrganizationIds),
        };

        $providerScopeRows = $user->organizationScopes()
            ->where('scope_type', OrganizationScopeType::ServiceProvider->value)
            ->get(['service_provider_id', 'service_type_id']);

        $providerIds = $providerScopeRows
            ->pluck('service_provider_id')
            ->filter()
            ->unique()
            ->values();

        $serviceTypeIds = $providerScopeRows
            ->pluck('service_type_id')
            ->filter()
            ->unique()
            ->values();

        if (isset($filters['provider_id']) && $providerIds->isNotEmpty()) {
            $providerIds = $providerIds->contains($filters['provider_id'])
                ? collect([(string) $filters['provider_id']])
                : collect();
        }

        if (isset($filters['service_type_id']) && $serviceTypeIds->isNotEmpty()) {
            $serviceTypeIds = $serviceTypeIds->contains($filters['service_type_id'])
                ? collect([(string) $filters['service_type_id']])
                : collect();
        }

        return [
            // The queries read this as "no organization restriction". A
            // city-wide viewer who picks an institution is restricted to it
            // (and the institutions under it), like everyone else.
            'global_access' => $globalAccess && $selectedOrganizationId === null,
            'provider_only' => $user->hasRole('Service Provider User'),
            'organization_ids' => $organizationIds->values()->all(),
            'selected_organization_id' => $selectedOrganizationId,
            'provider_ids' => $providerIds->all(),
            'service_type_ids' => $serviceTypeIds->all(),
            'date_range' => $preset,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'previous_from' => $previousFrom,
            'previous_to' => $previousTo,
            'top_limit' => 10,
            'activity_limit' => 8,
            'published_hierarchy_version_id' => $publishedHierarchyVersion?->id,
            // Set when the totals rest on a draft: the page asks for approval.
            'unpublished_structure_version' => $structureVersion !== null && ! $this->structureTree->isPublished($structureVersion)
                ? ['id' => $structureVersion->id, 'version_name' => $structureVersion->version_name]
                : null,
            'organization_options' => $this->organizationOptionsForFilter($baseOrganizationIds, $selectedOrganizationId),
        ];
    }

    private function organizationOptionsForFilter(Collection $accessibleOrganizationIds, ?string $selectedOrganizationId = null): array
    {
        if ($accessibleOrganizationIds->isEmpty()) {
            return [];
        }

        // The list shows the first fifty; the selected institution (opened
        // from its own page) is always among them so the filter names it.
        $options = $this->firstOrganizationOptions($accessibleOrganizationIds);

        if ($selectedOrganizationId !== null && ! collect($options)->contains('id', $selectedOrganizationId)) {
            $options = [...$this->firstOrganizationOptions(collect([$selectedOrganizationId]), activeOnly: false), ...$options];
        }

        return $options;
    }

    /** @return list<array{id: string, name: string, code: string, logo_url: string|null}> */
    private function firstOrganizationOptions(Collection $accessibleOrganizationIds, bool $activeOnly = true): array
    {

        // Named in the language of the page, with the other language as the
        // fallback so an organization missing one translation still shows.
        $amharic = app()->getLocale() === 'am';

        return Organization::query()
            ->whereIn('id', $accessibleOrganizationIds)
            ->when($activeOnly, fn ($query) => $query->where('status', OrganizationStatus::Active->value))
            ->orderBy('name_en')
            ->limit(50)
            ->get(['id', 'name_en', 'name_am', 'code', 'logo_path'])
            ->map(fn (Organization $organization): array => [
                'id' => $organization->id,
                'name' => (string) ($amharic
                    ? ($organization->name_am ?: $organization->name_en)
                    : ($organization->name_en ?: $organization->name_am)),
                'code' => $organization->code,
                'logo_url' => $organization->logo_url,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
