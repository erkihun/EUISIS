<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Positions\PositionLockService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PositionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'job_position_code' => $this->job_position_code,
            'old_code' => $this->old_code,
            'title_en' => $this->title_en,
            'title_am' => $this->title_am,
            'standard_name' => $this->title_en,
            'standard_name_en' => $this->title_en,
            'standard_name_am' => $this->title_am,
            'bpr_name' => $this->bpr_name,
            'description_en' => $this->description_en,
            'description_am' => $this->description_am,
            'organization_id' => $this->organization_id,
            'organization' => $this->organization ? [
                'id' => $this->organization->id,
                'name_en' => $this->organization->name_en,
                'name_am' => $this->organization->name_am,
            ] : null,
            'organization_unit_id' => $this->organization_unit_id,
            'organization_unit' => $this->organizationUnit ? [
                'id' => $this->organizationUnit->id,
                'name_en' => $this->organizationUnit->name_en,
                'name_am' => $this->organizationUnit->name_am,
                'code' => $this->organizationUnit->code,
            ] : null,
            'occupation_id' => $this->occupation_id,
            'occupation' => $this->occupation ? [
                'id' => $this->occupation->id,
                'isco_code' => $this->occupation->isco_code,
                'name_en' => $this->occupation->name_en,
                'name_am' => $this->occupation->name_am,
            ] : null,
            'grade_level' => $this->grade_level,
            'job_family' => $this->job_family,
            'is_active' => $this->is_active,
            'is_unit_head' => (bool) $this->is_unit_head,
            // An opening past its deadline counts as locked even before the daily run closes it.
            'is_locked' => $this->locked_at !== null || $this->openingExpired(),
            'locked_at' => $this->locked_at?->toISOString(),
            'unlocked_at' => $this->unlocked_at?->toISOString(),
            'unlock_reason' => $this->unlock_reason,
            'open_until' => $this->locked_at === null && ! $this->openingExpired() ? app(PositionLockService::class)->openUntil($this->unlocked_at)?->toISOString() : null,
            'effective_from' => $this->effective_from?->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
            'assignments_count' => $this->whenCounted('assignments'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'can' => $this->abilities($request, $user),
        ];
    }

    /**
     * Every PositionPolicy answer turns on the organization, whether the
     * position is active and whether it sits in a unit, so rows that share
     * those share the answer. A 50-row registry page asks the gate a few
     * times instead of 250 (about 2.5 ms each). Kept for the request only.
     *
     * @return array{view: bool, update: bool, move: bool, archive: bool, restore: bool, unlock: bool}
     */
    private function openingExpired(): bool
    {
        return $this->locked_at === null && app(PositionLockService::class)->openingExpired($this->unlocked_at);
    }

    private function abilities(Request $request, mixed $user): array
    {
        if ($user === null) {
            return ['view' => false, 'update' => false, 'move' => false, 'archive' => false, 'restore' => false, 'unlock' => false];
        }

        $key = implode('|', [
            $user->getAuthIdentifier(),
            $this->organization_id ?? '',
            $this->is_active ? '1' : '0',
            $this->organization_unit_id === null ? '0' : '1',
        ]);
        $cache = $request->attributes->get('position_resource.abilities', []);

        if (! isset($cache[$key])) {
            $cache[$key] = [
                'view' => $user->can('view', $this->resource),
                'update' => $user->can('update', $this->resource),
                'move' => $user->can('move', $this->resource),
                'archive' => $user->can('archive', $this->resource),
                'restore' => $user->can('restore', $this->resource),
                'unlock' => $user->can('unlock', $this->resource),
            ];
            $request->attributes->set('position_resource.abilities', $cache);
        }

        return $cache[$key];
    }
}
