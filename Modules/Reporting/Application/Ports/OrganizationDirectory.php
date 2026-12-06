<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Ports;

use Modules\Reporting\Application\Data\ActorContext;
use Modules\Reporting\Application\Data\OrganizationSummary;
use Modules\Reporting\Application\Data\UnitSummary;

/**
 * What Reporting asks of whoever owns organizations. Reporting stores the ids
 * it gets back as references and the names as snapshots; it never reads the
 * owner's tables.
 */
interface OrganizationDirectory
{
    public function find(string $organizationId): ?OrganizationSummary;

    /**
     * @param  list<string>  $organizationIds
     * @return array<string, OrganizationSummary> keyed by id
     */
    public function findMany(array $organizationIds): array;

    /**
     * The organization's place in the structure in force now: its ancestors,
     * nearest first, with the names of today, and the structure version.
     *
     * @return array{version: ?string, ancestors: list<array{id: string, code: string, name_en: ?string, name_am: ?string}>}
     */
    public function hierarchySnapshot(string $organizationId): array;

    /** @return list<string> the organization and everything under it in the structure in force */
    public function subtreeIds(string $organizationId): array;

    /**
     * For each of these institutions, the reporting line that carries its
     * reports to another institution, taken from the Core's reporting lines
     * (the /reporting-lines page): the institution it leads to, the office or
     * unit it starts from, and its kind. Institutions without one are left out.
     *
     * @param  list<string>  $organizationIds
     * @return array<string, array{id: string, to: string, via: array{code: ?string, name_en: ?string, name_am: ?string}, target: array{code: ?string, name_en: ?string, name_am: ?string, is_institution: bool}, type: string, type_label: string}>
     */
    public function reportingLines(array $organizationIds): array;

    /**
     * Every line registered on the /reporting-lines page from these
     * institutions, whatever its status, dates or target, grouped by the
     * institution it starts in. `target.organization_id` is the institution
     * the target belongs to (null when the target is gone).
     *
     * @param  list<string>  $organizationIds
     * @return array<string, list<array{id: string, via: array{type: string, code: ?string, name_en: ?string, name_am: ?string}, target: array{type: string, code: ?string, name_en: ?string, name_am: ?string, organization_id: ?string}, type: string, type_label: string, primary: bool, status: string, from: ?string, to: ?string}>>
     */
    public function registeredLines(array $organizationIds): array;

    /**
     * Active organizations the actor reaches that match the term; bounded.
     *
     * @return list<OrganizationSummary>
     */
    public function search(ActorContext $actor, string $term, int $limit = 20): array;

    /**
     * One page of the active organizations the actor reaches.
     *
     * @return array{items: list<OrganizationSummary>, total: int}
     */
    public function page(ActorContext $actor, int $page = 1, int $perPage = 50): array;

    /**
     * The active work units of one institution, keyed by unit id.
     *
     * @return array<string, UnitSummary>
     */
    public function units(string $organizationId): array;
}
