<?php

declare(strict_types=1);

namespace App\Services\Hierarchy;

use App\Enums\HierarchyVersionStatus;
use App\Models\HierarchyVersion;
use App\Models\OrganizationEdge;

/**
 * The institution tree that pages show (ADR 0045).
 *
 * The version is the published one, or the latest draft when none is
 * published, so totals still appear before approval; callers warn that the
 * version must still be approved. The tree is read from the version's edges,
 * which exist for a draft too (closure paths are written only on publish).
 *
 * Display only: access scoping keeps using the published version's closure
 * paths and never widens to a draft.
 */
class StructureTree
{
    private bool $versionResolved = false;

    private ?HierarchyVersion $version = null;

    /** @var array<string, array{children: array<string, list<string>>, parents: array<string, string>}> */
    private array $trees = [];

    public function __construct(private readonly HierarchyVersionResolver $resolver) {}

    public function version(): ?HierarchyVersion
    {
        if (! $this->versionResolved) {
            $this->version = $this->resolver->resolveDefault();
            $this->versionResolved = true;
        }

        return $this->version;
    }

    public function isPublished(?HierarchyVersion $version): bool
    {
        return $version !== null && $version->status === HierarchyVersionStatus::Published;
    }

    public function parentOf(string $organizationId, HierarchyVersion $version): ?string
    {
        return $this->tree($version)['parents'][$organizationId] ?? null;
    }

    /** @return list<string> */
    public function childrenOf(string $organizationId, HierarchyVersion $version): array
    {
        return $this->tree($version)['children'][$organizationId] ?? [];
    }

    /**
     * The first institution of the version: it has institutions under it and
     * none above it. Its figures are the total of everything below it.
     */
    public function isRoot(string $organizationId, HierarchyVersion $version): bool
    {
        $tree = $this->tree($version);

        return isset($tree['children'][$organizationId]) && ! isset($tree['parents'][$organizationId]);
    }

    /**
     * Every institution under the given one, nearest first, with its depth
     * (the institution itself is depth 0).
     *
     * @return list<array{descendant_organization_id: string, depth: int}>
     */
    public function descendants(string $organizationId, HierarchyVersion $version, bool $includeSelf = true): array
    {
        $children = $this->tree($version)['children'];
        $rows = $includeSelf ? [['descendant_organization_id' => $organizationId, 'depth' => 0]] : [];
        $visited = [$organizationId => true];
        $queue = array_map(static fn (string $id): array => [$id, 1], $children[$organizationId] ?? []);

        while ($queue !== []) {
            [$id, $depth] = array_shift($queue);

            if (isset($visited[$id])) {
                continue;
            }

            $visited[$id] = true;
            $rows[] = ['descendant_organization_id' => $id, 'depth' => $depth];

            foreach ($children[$id] ?? [] as $childId) {
                $queue[] = [$childId, $depth + 1];
            }
        }

        return $rows;
    }

    /**
     * The institutions a list filtered by one institution covers: the whole
     * tree for the first institution of the version (it holds no records of
     * its own), otherwise the institution itself. Callers still apply the
     * viewer's access scope on top.
     *
     * @return list<string>
     */
    public function listFilterIds(string $organizationId): array
    {
        $version = $this->version();

        return $version !== null && $this->isRoot($organizationId, $version)
            ? $this->descendantIds($organizationId, $version)
            : [$organizationId];
    }

    /** @return list<string> */
    public function descendantIds(string $organizationId, HierarchyVersion $version, bool $includeSelf = true): array
    {
        return array_column($this->descendants($organizationId, $version, $includeSelf), 'descendant_organization_id');
    }

    /** @return array{children: array<string, list<string>>, parents: array<string, string>} */
    private function tree(HierarchyVersion $version): array
    {
        $key = (string) $version->getKey();

        if (! isset($this->trees[$key])) {
            $children = [];
            $parents = [];

            OrganizationEdge::query()
                ->where('hierarchy_version_id', $key)
                ->orderBy('parent_organization_id')
                ->get(['parent_organization_id', 'child_organization_id'])
                ->each(function (OrganizationEdge $edge) use (&$children, &$parents): void {
                    $parent = (string) $edge->parent_organization_id;
                    $child = (string) $edge->child_organization_id;
                    $children[$parent][] = $child;
                    $parents[$child] ??= $parent;
                });

            $this->trees[$key] = ['children' => $children, 'parents' => $parents];
        }

        return $this->trees[$key];
    }
}
