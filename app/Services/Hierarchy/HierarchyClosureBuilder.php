<?php

declare(strict_types=1);

namespace App\Services\Hierarchy;

use App\Models\HierarchyVersion;
use App\Models\OrganizationClosurePath;
use App\Models\OrganizationEdge;

/**
 * Rebuilds a version's closure paths (every ancestor/descendant pair) from its
 * edges. Scope, reports and roll-ups read these rows for the published
 * version, so they are rebuilt when it is published and after every change to
 * its tree (ADR 0053).
 */
class HierarchyClosureBuilder
{
    public function rebuild(HierarchyVersion $version): void
    {
        OrganizationClosurePath::query()->where('hierarchy_version_id', $version->id)->delete();

        $edges = OrganizationEdge::query()
            ->where('hierarchy_version_id', $version->id)
            ->get(['parent_organization_id', 'child_organization_id']);

        $childrenByParent = $edges
            ->groupBy('parent_organization_id')
            ->map(static fn ($group) => $group->pluck('child_organization_id')->values());

        $organizationIds = $edges
            ->flatMap(fn (OrganizationEdge $edge) => [$edge->parent_organization_id, $edge->child_organization_id])
            ->unique()
            ->values();

        foreach ($organizationIds as $organizationId) {
            OrganizationClosurePath::query()->firstOrCreate([
                'hierarchy_version_id' => $version->id,
                'ancestor_organization_id' => $organizationId,
                'descendant_organization_id' => $organizationId,
            ], [
                'depth' => 0,
            ]);
        }

        foreach ($organizationIds as $organizationId) {
            $queue = $childrenByParent->get($organizationId, collect())
                ->map(static fn (string $childId) => ['id' => $childId, 'depth' => 1])
                ->values()
                ->all();
            $visited = [];

            while ($queue !== []) {
                $current = array_shift($queue);
                $currentId = $current['id'];
                $depth = $current['depth'];

                if (isset($visited[$currentId])) {
                    continue;
                }

                $visited[$currentId] = true;

                OrganizationClosurePath::query()->updateOrCreate([
                    'hierarchy_version_id' => $version->id,
                    'ancestor_organization_id' => $organizationId,
                    'descendant_organization_id' => $currentId,
                ], [
                    'depth' => $depth,
                ]);

                foreach ($childrenByParent->get($currentId, collect()) as $nextChildId) {
                    $queue[] = [
                        'id' => $nextChildId,
                        'depth' => $depth + 1,
                    ];
                }
            }
        }
    }
}
