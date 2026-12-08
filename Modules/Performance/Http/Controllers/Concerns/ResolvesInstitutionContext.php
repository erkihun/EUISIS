<?php

declare(strict_types=1);

namespace Modules\Performance\Http\Controllers\Concerns;

use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Performance\Domain\Models\PerformanceCycle;

/**
 * The cycle and institution a Directive 177 page is about, limited to what the
 * viewer may see. A first visit opens on the viewer's only institution and the
 * current cycle, so most people never touch the filter.
 */
trait ResolvesInstitutionContext
{
    /** @return array{organizations: Collection<int, Organization>, cycles: Collection<int, PerformanceCycle>, organization_id: string, cycle_id: string, cycle: ?PerformanceCycle} */
    protected function institutionContext(Request $request, User $user): array
    {
        $scope = app(OrganizationScopeService::class);
        $allowed = $scope->allowedOrganizationIds($user);
        $organizations = $scope->applyOrganizationScope(Organization::query(), $user, 'id')->orderBy('name_en')->limit(300)->get(['id', 'name_en', 'name_am']);
        $cycles = PerformanceCycle::query()->where('status', '!=', 'CANCELLED')
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhereIn('organization_id', $allowed))
            ->orderByDesc('is_current')->orderByDesc('start_date')
            ->get(['id', 'code', 'name_en', 'name_am', 'organization_id', 'status', 'is_current', 'start_date', 'end_date']);

        $organizationId = $request->string('organization_id')->toString();
        if (! $request->has('organization_id') && $organizations->count() === 1) {
            $organizationId = (string) $organizations->first()->getKey();
        }
        $cycleId = $request->string('cycle_id')->toString();
        if (! $request->has('cycle_id')) {
            $candidates = $cycles->filter(fn (PerformanceCycle $c) => $c->organization_id === null || $organizationId === '' || $c->organization_id === $organizationId);
            $cycleId = (string) ($candidates->firstWhere('is_current', true) ?? ($candidates->count() === 1 ? $candidates->first() : null))?->getKey();
        }

        abort_if($organizationId !== '' && ! in_array($organizationId, $allowed, true), 403);
        $cycle = $cycleId === '' ? null : $cycles->firstWhere('id', $cycleId);
        abort_if($cycleId !== '' && $cycle === null, 404);

        return ['organizations' => $organizations, 'cycles' => $cycles, 'organization_id' => $organizationId, 'cycle_id' => $cycleId, 'cycle' => $cycle];
    }

    /**
     * @param  array{organizations: Collection<int, Organization>, cycles: Collection<int, PerformanceCycle>, organization_id: string, cycle_id: string}  $context
     * @return array<string, mixed>
     */
    protected function contextProps(array $context): array
    {
        return [
            'filters' => ['cycle_id' => $context['cycle_id'], 'organization_id' => $context['organization_id']],
            'cycles' => $context['cycles']->map(fn (PerformanceCycle $c) => [
                ...$c->only(['id', 'code', 'name_en', 'name_am', 'organization_id', 'is_current']),
                'status' => $c->status->value,
            ])->values()->all(),
            'organizations' => $context['organizations']->toArray(),
        ];
    }
}
