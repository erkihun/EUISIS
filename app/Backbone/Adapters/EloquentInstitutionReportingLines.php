<?php

declare(strict_types=1);

namespace App\Backbone\Adapters;

use App\Backbone\Contracts\InstitutionReportingLines;
use App\Backbone\Data\InstitutionReportingLineData;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads institution_office_relationships and organization_unit_relationships
 * (the /reporting-lines page) and keeps the active lines in effect on the date
 * whose target lies in another institution than the source.
 */
final readonly class EloquentInstitutionReportingLines implements InstitutionReportingLines
{
    public function crossing(?array $organizationUuids, ?string $onDate = null): array
    {
        if ($organizationUuids === []) {
            return [];
        }
        $date = $onDate ?? now()->toDateString();
        $inForce = fn (Builder $q, string $t): Builder => $q->where("{$t}.status", 'active')->whereNull("{$t}.deleted_at")
            ->where(fn (Builder $w) => $w->whereNull("{$t}.effective_from")->orWhere("{$t}.effective_from", '<=', $date))
            ->where(fn (Builder $w) => $w->whereNull("{$t}.effective_to")->orWhere("{$t}.effective_to", '>=', $date));

        $fromUnits = $inForce(DB::table('organization_unit_relationships as r')->join('organization_units as s', 's.id', '=', 'r.source_unit_id'), 'r')
            ->when($organizationUuids !== null, fn (Builder $q) => $q->whereIn('s.organization_id', $organizationUuids))
            ->get(['r.id', 'r.source_unit_id as source_id', 's.code as source_code', 's.name_en as source_name_en', 's.name_am as source_name_am',
                's.organization_id as source_org', 'r.relationship_type', 'r.target_type', 'r.target_id', 'r.is_primary'])
            ->map(fn (object $row): object => (object) [...(array) $row, 'source_type' => 'organization_unit']);
        $fromOffices = $inForce(DB::table('institution_office_relationships as r')->join('institution_offices as s', 's.id', '=', 'r.source_office_id'), 'r')
            ->whereNotNull('s.structural_organization_id')
            ->when($organizationUuids !== null, fn (Builder $q) => $q->whereIn('s.structural_organization_id', $organizationUuids))
            ->get(['r.id', 'r.source_office_id as source_id', 's.office_code as source_code', 's.name_en as source_name_en', 's.name_am as source_name_am',
                's.structural_organization_id as source_org', 'r.relationship_type', 'r.target_type', 'r.target_id', 'r.is_primary'])
            ->map(fn (object $row): object => (object) [...(array) $row, 'source_type' => 'institution_office']);
        $rows = $fromUnits->concat($fromOffices);

        $targets = $this->targets($rows->groupBy('target_type')->map(fn ($group) => $group->pluck('target_id')->unique()->values()->all())->all());

        $lines = [];
        foreach ($rows as $row) {
            $target = $targets[$row->target_type][$row->target_id] ?? null;
            if ($target === null || $target->org === null || (string) $target->org === (string) $row->source_org) {
                continue;
            }
            $label = __('relationships.types.'.$row->relationship_type);
            $lines[] = new InstitutionReportingLineData(
                (string) $row->id, $row->source_type, (string) $row->source_id, $row->source_code, $row->source_name_en, $row->source_name_am, (string) $row->source_org,
                (string) $row->relationship_type, is_string($label) ? $label : (string) $row->relationship_type,
                (string) $row->target_type, (string) $row->target_id, $target->code, $target->name_en, $target->name_am, (string) $target->org,
                (bool) $row->is_primary,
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
