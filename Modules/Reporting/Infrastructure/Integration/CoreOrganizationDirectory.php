<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Integration;

use App\Backbone\Contracts\InstitutionReportingLines;
use App\Backbone\Contracts\OrganizationHierarchy;
use App\Backbone\Contracts\OrganizationLookup;
use App\Backbone\Contracts\UnitDirectory;
use App\Backbone\Data\InstitutionReportingLineData;
use App\Backbone\Data\OrganizationData;
use Modules\Reporting\Application\Data\ActorContext;
use Modules\Reporting\Application\Data\OrganizationSummary;
use Modules\Reporting\Application\Data\UnitSummary;
use Modules\Reporting\Application\Ports\OrganizationDirectory;

/**
 * Organizations through the Core's published contracts (App\Backbone). This
 * adapter is the only place Reporting touches them; it uses no Core model and
 * no Core table.
 */
final readonly class CoreOrganizationDirectory implements OrganizationDirectory
{
    public function __construct(private OrganizationLookup $lookup, private OrganizationHierarchy $hierarchy, private UnitDirectory $unitDirectory, private InstitutionReportingLines $lines) {}

    public function find(string $organizationId): ?OrganizationSummary
    {
        return $this->findMany([$organizationId])[$organizationId] ?? null;
    }

    public function findMany(array $organizationIds): array
    {
        return array_map(self::summary(...), $this->lookup->findMany($organizationIds));
    }

    public function hierarchySnapshot(string $organizationId): array
    {
        $version = $this->lookup->currentHierarchyVersionUuid();
        $ancestorIds = $this->hierarchy->ancestorIds($organizationId, $version);
        $ancestors = $this->lookup->findMany($ancestorIds);

        return [
            'version' => $version,
            // Nearest first, with the names in force when the snapshot is taken.
            'ancestors' => array_values(array_filter(array_map(
                fn (string $id): ?array => isset($ancestors[$id]) ? self::summary($ancestors[$id])->toArray() : null,
                $ancestorIds,
            ))),
        ];
    }

    public function subtreeIds(string $organizationId): array
    {
        return $this->hierarchy->subtreeIds($organizationId, $this->lookup->currentHierarchyVersionUuid());
    }

    /**
     * The kinds of line that carry an institution's reports, most direct
     * first. Geographic, service, coordination, temporary and "other" lines
     * do not.
     */
    private const LINE_TYPES = ['reports_to', 'administrative_reporting', 'functional_reporting', 'structural_parent', 'oversight', 'technical_supervision', 'budget_reporting', 'dotted_line_reporting'];

    public function reportingLines(array $organizationIds): array
    {
        $chosen = [];
        $lines = array_filter(
            $this->lines->crossing(array_values(array_unique($organizationIds))),
            fn (InstitutionReportingLineData $line): bool => in_array($line->relationshipType, self::LINE_TYPES, true),
        );
        // A primary line first, then the most direct kind, then the source's code so the choice is stable.
        usort($lines, fn (InstitutionReportingLineData $a, InstitutionReportingLineData $b): int => [! $a->isPrimary, array_search($a->relationshipType, self::LINE_TYPES, true), (string) $a->sourceCode]
            <=> [! $b->isPrimary, array_search($b->relationshipType, self::LINE_TYPES, true), (string) $b->sourceCode]);
        foreach ($lines as $line) {
            $chosen[$line->sourceOrganizationUuid] ??= [
                'id' => $line->id,
                'to' => $line->targetOrganizationUuid,
                'via' => ['code' => $line->sourceCode, 'name_en' => $line->sourceNameEn, 'name_am' => $line->sourceNameAm],
                'target' => ['code' => $line->targetCode, 'name_en' => $line->targetNameEn, 'name_am' => $line->targetNameAm, 'is_institution' => $line->targetType === 'organization'],
                'type' => $line->relationshipType,
                'type_label' => $line->relationshipLabel,
            ];
        }

        return $chosen;
    }

    public function registeredLines(array $organizationIds): array
    {
        $grouped = [];
        foreach ($this->lines->registered(array_values(array_unique($organizationIds))) as $line) {
            $grouped[$line->sourceOrganizationUuid][] = [
                'id' => $line->id,
                'via' => ['type' => $line->sourceType, 'code' => $line->sourceCode, 'name_en' => $line->sourceNameEn, 'name_am' => $line->sourceNameAm],
                'target' => ['type' => $line->targetType, 'code' => $line->targetCode, 'name_en' => $line->targetNameEn, 'name_am' => $line->targetNameAm,
                    'organization_id' => $line->targetOrganizationUuid === '' ? null : $line->targetOrganizationUuid],
                'type' => $line->relationshipType,
                'type_label' => $line->relationshipLabel,
                'primary' => $line->isPrimary,
                'status' => $line->status,
                'from' => $line->effectiveFrom,
                'to' => $line->effectiveTo,
            ];
        }
        foreach ($grouped as &$lines) {
            usort($lines, fn (array $a, array $b): int => [! $a['primary'], (string) $a['via']['code'], $a['type']] <=> [! $b['primary'], (string) $b['via']['code'], $b['type']]);
        }

        return $grouped;
    }

    public function search(ActorContext $actor, string $term, int $limit = 20): array
    {
        return array_map(self::summary(...), $this->lookup->search($term, $actor->organizationFilter(), $limit));
    }

    public function page(ActorContext $actor, int $page = 1, int $perPage = 50): array
    {
        $result = $this->lookup->page($actor->organizationFilter(), $page, $perPage);

        return ['items' => array_map(self::summary(...), $result['items']), 'total' => $result['total']];
    }

    public function units(string $organizationId): array
    {
        $units = [];
        foreach ($this->unitDirectory->forOrganization($organizationId) as $unit) {
            $units[$unit->unitUuid] = new UnitSummary($unit->unitUuid, $unit->organizationUuid, $unit->code, $unit->nameEn, $unit->nameAm);
        }

        return $units;
    }

    private static function summary(OrganizationData $organization): OrganizationSummary
    {
        return new OrganizationSummary($organization->organizationUuid, $organization->code, $organization->nameEn, $organization->nameAm, $organization->status === 'active');
    }
}
