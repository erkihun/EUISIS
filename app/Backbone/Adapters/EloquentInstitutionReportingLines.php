<?php

declare(strict_types=1);

namespace App\Backbone\Adapters;

use App\Backbone\Contracts\InstitutionReportingLines;
use App\Backbone\Data\InstitutionReportingLineData;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads institution_office_relationships and organization_unit_relationships
 * (the /reporting-lines page): every line for the page, and for routing the
 * active lines in effect on the date whose target lies in another institution.
 */
final readonly class EloquentInstitutionReportingLines implements InstitutionReportingLines
{
    public function crossing(?array $organizationUuids, ?string $onDate = null): array
    {
        return array_values(array_filter(
            $this->read($organizationUuids, $onDate ?? now()->toDateString()),
            fn (InstitutionReportingLineData $line): bool => $line->crossesInstitutions(),
        ));
    }

    public function registered(?array $organizationUuids): array
    {
        return $this->read($organizationUuids, null);
    }

    /**
     * @param  list<string>|null  $organizationUuids
     * @param  string|null  $inForceOn  keep only active lines in effect on this date; null keeps every line not deleted
     * @return list<InstitutionReportingLineData>
     */
    private function read(?array $organizationUuids, ?string $inForceOn): array
    {
        if ($organizationUuids === []) {
            return [];
        }
        $scope = function (Builder $q) use ($inForceOn): Builder {
            $q->whereNull('r.deleted_at');

            return $inForceOn === null ? $q : $q->where('r.status', 'active')
                ->where(fn (Builder $w) => $w->whereNull('r.effective_from')->orWhere('r.effective_from', '<=', $inForceOn))
                ->where(fn (Builder $w) => $w->whereNull('r.effective_to')->orWhere('r.effective_to', '>=', $inForceOn));
        };
        $columns = ['r.relationship_type', 'r.target_type', 'r.target_id', 'r.is_primary', 'r.status', 'r.effective_from', 'r.effective_to'];

        $fromUnits = $scope(DB::table('organization_unit_relationships as r')->join('organization_units as s', 's.id', '=', 'r.source_unit_id'))
            ->when($organizationUuids !== null, fn (Builder $q) => $q->whereIn('s.organization_id', $organizationUuids))
            ->get(['r.id', 'r.source_unit_id as source_id', 's.code as source_code', 's.name_en as source_name_en', 's.name_am as source_name_am',
                's.organization_id as source_org', ...$columns])
            ->map(fn (object $row): object => (object) [...(array) $row, 'source_type' => 'organization_unit']);
        $fromOffices = $scope(DB::table('institution_office_relationships as r')->join('institution_offices as s', 's.id', '=', 'r.source_office_id'))
            ->whereNotNull('s.structural_organization_id')
            ->when($organizationUuids !== null, fn (Builder $q) => $q->whereIn('s.structural_organization_id', $organizationUuids))
            ->get(['r.id', 'r.source_office_id as source_id', 's.office_code as source_code', 's.name_en as source_name_en', 's.name_am as source_name_am',
                's.structural_organization_id as source_org', ...$columns])
            ->map(fn (object $row): object => (object) [...(array) $row, 'source_type' => 'institution_office']);
        $rows = $fromUnits->concat($fromOffices);

        $targets = $this->targets($rows->groupBy('target_type')->map(fn ($group) => $group->pluck('target_id')->unique()->values()->all())->all());

        $lines = [];
        foreach ($rows as $row) {
            $target = $targets[$row->target_type][$row->target_id] ?? null;
            $label = __('relationships.types.'.$row->relationship_type);
            $lines[] = new InstitutionReportingLineData(
                (string) $row->id, $row->source_type, (string) $row->source_id, $row->source_code, $row->source_name_en, $row->source_name_am, (string) $row->source_org,
                (string) $row->relationship_type, is_string($label) ? $label : (string) $row->relationship_type,
                (string) $row->target_type, (string) $row->target_id, $target?->code, $target?->name_en, $target?->name_am, (string) ($target?->org ?? ''),
                (bool) $row->is_primary, (string) $row->status,
                $row->effective_from === null ? null : substr((string) $row->effective_from, 0, 10),
                $row->effective_to === null ? null : substr((string) $row->effective_to, 0, 10),
            );
        }

        return $lines;
    }

    /**
     * @param  array<string, list<string>>  $idsByType
     * @return array<string, array<string, object{org: ?string, code: ?string, name_en: ?string, name_am: ?string}>>
     */
    private function targets(array $idsByType): array
    {
        $found = [];
        if (($ids = $idsByType['organization'] ?? []) !== []) {
            $found['organization'] = DB::table('organizations')->whereIn('id', $ids)->get(['id', 'id as org', 'code', 'name_en', 'name_am'])->keyBy('id')->all();
        }
        if (($ids = $idsByType['organization_unit'] ?? []) !== []) {
            $found['organization_unit'] = DB::table('organization_units')->whereIn('id', $ids)->get(['id', 'organization_id as org', 'code', 'name_en', 'name_am'])->keyBy('id')->all();
        }
        if (($ids = $idsByType['institution_office'] ?? []) !== []) {
            $found['institution_office'] = DB::table('institution_offices')->whereIn('id', $ids)->get(['id', 'structural_organization_id as org', 'office_code as code', 'name_en', 'name_am'])->keyBy('id')->all();
        }

        return $found;
    }
}
