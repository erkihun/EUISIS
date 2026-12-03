<?php

declare(strict_types=1);

namespace Modules\TipOffs\Application\Services;

use App\Backbone\Contracts\EmployeeDirectory;
use App\Backbone\Contracts\OrganizationDirectory;
use App\Backbone\Contracts\UnitDirectory;
use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Feedback\Contracts\Data\PublicTipType;
use Modules\Feedback\Contracts\Data\ServiceFeedbackStatus;

/**
 * What the Tip-offs of the past year say, for the module's dashboard (owner
 * request 2026-12-03): by institution, work unit, the gender of the employee
 * named, day received and concluded, type, violation alleged, who the Tip-off
 * is about, how it arrived, whether the tipster gave a name, and how long
 * handling took.
 *
 * Counts only: no name, reference or text of any Tip-off leaves this class.
 * The rows are the ones the viewer may already see (the caller's scoped
 * query), read once and counted in PHP because the form's details are
 * encrypted and so that every database gives the same figures.
 */
final class TipOffInsights
{
    private const TOP = 10;

    private const DISPLAY_TIMEZONE = 'Africa/Addis_Ababa';

    public function __construct(
        private readonly OrganizationDirectory $organizations,
        private readonly UnitDirectory $units,
        private readonly EmployeeDirectory $employees,
    ) {}

    /**
     * @param  Closure(): Builder  $query  the viewer's Tip-offs
     * @return array<string, mixed>
     */
    public function build(Closure $query): array
    {
        $locale = app()->getLocale();
        $since = now(self::DISPLAY_TIMEZONE)->subYear()->startOfDay();
        $rows = $query()->where('created_at', '>=', $since->copy()->utc())->get([
            'id', 'organization_id', 'organization_unit_id', 'organization_unit_name_snapshot', 'organization_unit_name_am_snapshot',
            'employee_id', 'status', 'tip_type', 'target_type', 'source_type', 'tip_details',
            'client_name', 'client_contact', 'client_email', 'submitted_at', 'created_at', 'resolved_at', 'closed_at',
        ]);

        $daily = [];
        $institutions = [];
        $units = [];
        $unitless = 0;
        $employeeOf = [];
        $types = array_fill_keys([...PublicTipType::values(), PublicTipType::UNCLASSIFIED_LEGACY], 0);
        $violations = array_fill_keys(PublicTipForm::VIOLATIONS, 0);
        $targets = ['employee' => 0, 'organization' => 0];
        $sources = [];
        $identity = ['named' => 0, 'anonymous' => 0];
        $confidentiality = ['confidential' => 0, 'not_needed' => 0, 'not_stated' => 0];
        $concluded = 0;
        $daysToConclude = [];
        $stillOpen = 0;

        foreach ($rows as $row) {
            $details = (array) ($row->tip_details ?? []);
            $received = $this->at($row->submitted_at ?? $row->created_at);
            $day = $received->format('Y-m-d');
            $daily[$day]['received'] = ($daily[$day]['received'] ?? 0) + 1;

            $done = $row->closed_at ?? $row->resolved_at;
            if ($done !== null) {
                $doneAt = $this->at($done);
                $doneDay = $doneAt->format('Y-m-d');
                $daily[$doneDay]['concluded'] = ($daily[$doneDay]['concluded'] ?? 0) + 1;
                $concluded++;
                $daysToConclude[] = max(0, $received->diffInHours($doneAt)) / 24;
            }
            $status = $row->status instanceof ServiceFeedbackStatus ? $row->status : ServiceFeedbackStatus::tryFrom((string) $row->status);
            if ($status?->isOpen()) {
                $stillOpen++;
            }

            if ($row->organization_id !== null) {
                $institutions[(string) $row->organization_id] = ($institutions[(string) $row->organization_id] ?? 0) + 1;
            }

            // The work unit named: the one the Tip-off was filed against, else the one chosen or written on the form.
            $unitId = $row->organization_unit_id ?? ($details['suspect_unit_id'] ?? null);
            $unitText = $row->organization_unit_name_snapshot ?? ($details['suspect_unit'] ?? null);
            $unitKey = $unitId !== null ? 'id:'.$unitId : (is_string($unitText) && trim($unitText) !== '' ? 'text:'.mb_strtolower(trim($unitText)) : null);
            if ($unitKey === null) {
                $unitless++;
            } else {
                $units[$unitKey] ??= [
                    'total' => 0,
                    'id' => $unitId === null ? null : (string) $unitId,
                    'name' => ($locale === 'am' ? ($row->organization_unit_name_am_snapshot ?: null) : null) ?? (is_string($unitText) ? trim($unitText) : null),
                    'organization_id' => $row->organization_id === null ? null : (string) $row->organization_id,
                ];
                $units[$unitKey]['total']++;
            }

            $employeeId = $row->employee_id ?? ($details['suspect_employee_id'] ?? null);
            if (is_string($employeeId) && $employeeId !== '') {
                $employeeOf[(string) $row->getKey()] = $employeeId;
            }

            $type = $row->tip_type ?? PublicTipType::UNCLASSIFIED_LEGACY;
            $types[array_key_exists($type, $types) ? $type : PublicTipType::UNCLASSIFIED_LEGACY]++;
            foreach ((array) ($details['violation_types'] ?? []) as $violation) {
                if (is_string($violation) && array_key_exists($violation, $violations)) {
                    $violations[$violation]++;
                }
            }

            $targets[$row->target_type === 'employee' ? 'employee' : 'organization']++;
            $source = is_string($row->source_type) && $row->source_type !== '' ? $row->source_type : 'other';
            $sources[$source] = ($sources[$source] ?? 0) + 1;

            $named = collect(['client_name', 'client_contact', 'client_email'])->contains(fn (string $column): bool => filled($row->getRawOriginal($column)));
            $identity[$named ? 'named' : 'anonymous']++;
            $asked = $details['confidentiality'] ?? null;
            $confidentiality[in_array($asked, PublicTipForm::CONFIDENTIALITY, true) ? $asked : 'not_stated']++;
        }

        // Gender of the employee each Tip-off names; one count per Tip-off.
        $genders = $this->employees->gendersOf(array_values(array_unique($employeeOf)));
        $byGender = ['male' => 0, 'female' => 0, 'unknown' => 0, 'not_named' => $rows->count() - count($employeeOf)];
        foreach ($employeeOf as $employeeId) {
            $gender = $genders[$employeeId] ?? null;
            $byGender[in_array($gender, ['male', 'female'], true) ? $gender : 'unknown']++;
        }

        arsort($institutions);
        uasort($units, fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        ksort($daily);
        arsort($sources);
        $name = fn (?string $en, ?string $am): ?string => $locale === 'am' ? ($am ?: $en) : ($en ?: $am);
        $organizationName = function (?string $id) use ($name): ?string {
            static $names = [];
            if ($id === null) {
                return null;
            }
            if (! array_key_exists($id, $names)) {
                $organization = $this->organizations->find($id);
                $names[$id] = $organization === null ? null : $name($organization->nameEn, $organization->nameAm);
            }

            return $names[$id];
        };

        return [
            'since' => $since->format('Y-m-d'),
            'until' => now(self::DISPLAY_TIMEZONE)->format('Y-m-d'),
            'total' => $rows->count(),
            'daily' => collect($daily)->map(fn (array $counts, string $day): array => ['date' => $day, 'received' => $counts['received'] ?? 0, 'concluded' => $counts['concluded'] ?? 0])->values()->all(),
            'institutionCount' => count($institutions),
            'byInstitution' => collect($institutions)->take(self::TOP)->map(fn (int $total, string $id): array => ['id' => $id, 'name' => $organizationName($id) ?? '—', 'total' => $total])->values()->all(),
            'unitCount' => count($units),
            'unitless' => $unitless,
            'byUnit' => collect($units)->take(self::TOP)->map(function (array $unit, string $key) use ($name, $organizationName): array {
                $found = $unit['id'] === null ? null : $this->units->find($unit['id']);

                return [
                    'key' => $key,
                    'name' => ($found === null ? null : $name($found->nameEn, $found->nameAm)) ?? $unit['name'] ?? '—',
                    'organization' => $organizationName($found?->organizationUuid ?? $unit['organization_id']),
                    'total' => $unit['total'],
                ];
            })->values()->all(),
            'byGender' => $byGender,
            'byTipType' => $types,
            'violations' => $violations,
            'byTarget' => $targets,
            'bySource' => $sources,
            'identity' => $identity,
            'confidentiality' => $confidentiality,
            'handling' => [
                'concluded' => $concluded,
                'still_open' => $stillOpen,
                'average_days' => $daysToConclude === [] ? null : round(array_sum($daysToConclude) / count($daysToConclude), 1),
                'within_30_days' => count(array_filter($daysToConclude, fn (float $days): bool => $days <= 30)),
            ],
        ];
    }

    private function at(mixed $value): Carbon
    {
        return Carbon::parse($value)->timezone(self::DISPLAY_TIMEZONE);
    }
}
