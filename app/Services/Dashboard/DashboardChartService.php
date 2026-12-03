<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardChartService
{
    public function __construct(
        private readonly DashboardMetricService $metrics,
    ) {}

    /**
     * Truncate a timestamp column to a date, using the syntax the active driver
     * understands. Postgres has no DATE() function, so cast instead; SQLite,
     * MySQL and MariaDB all support DATE().
     */
    private function dateExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'pgsql'
            ? "CAST($column AS date)"
            : "DATE($column)";
    }

    /**
     * One bar of a chart. A bar named after a record also carries the Amharic
     * name as `key_am`: the figures are cached once for every language, so the
     * language is chosen when the page is built, not here.
     */
    private function row(object $row): array
    {
        $bar = ['key' => $row->key, 'value' => (int) $row->value];

        if (isset($row->key_am) && trim((string) $row->key_am) !== '') {
            $bar['key_am'] = (string) $row->key_am;
        }

        return $bar;
    }

    public function charts(array $scope, array $can): array
    {
        return [
            'employeesByStatus' => $can['employees'] ? $this->employeesByStatus($scope) : [],
            'employeesByAge' => $can['employees'] ? $this->employeesByAge($scope) : [],
            'employeesBySex' => $can['employees'] ? $this->employeeDistribution($scope, 'gender') : [],
            'employeesByEmploymentType' => $can['employees'] ? $this->employeeDistribution($scope, 'employment_type') : [],
            'employeesByOrganizationType' => $can['employees'] ? $this->employeesByOrganizationType($scope) : [],
            'employeeRegistrationsTrend' => $can['employees'] ? $this->employeeRegistrationsTrend($scope) : [],
            'organizationsByType' => $can['organizations'] ? $this->organizationsByType($scope) : [],
            'organizationsByStatus' => $can['organizations'] ? $this->organizationsByStatus($scope) : [],
            'positionsByGradeLevel' => ($can['positions'] ?? false) ? $this->positionsByGradeLevel($scope) : [],
            'positionsByJobFamily' => ($can['positions'] ?? false) ? $this->positionsByJobFamily($scope) : [],
            'positionsByOrganization' => ($can['positions'] ?? false) ? $this->positionsByOrganization($scope) : [],
            'positionsByOccupancy' => ($can['positions'] ?? false) ? $this->positionsByOccupancy($scope) : [],
            'cardsByStatus' => $can['cards'] ? $this->cardsByStatus($scope) : [],
            'cardRequestsByStatus' => $can['cards'] ? $this->cardRequestsByStatus($scope) : [],
            'cardLifecycleFunnel' => $can['cards'] ? $this->cardLifecycleFunnel($scope) : [],
            'verificationAllowedDenied' => $can['verification'] ? $this->verificationAllowedDenied($scope) : [],
            'denialReasons' => $can['verification'] ? $this->denialReasons($scope) : [],
            'verificationTrend' => $can['verification'] ? $this->verificationTrend($scope) : [],
            'entitlementsByServiceType' => $can['entitlements'] ? $this->entitlementsByServiceType($scope) : [],
            'entitlementsByStatus' => $can['entitlements'] ? $this->entitlementsByStatus($scope) : [],
            'serviceTransactionsTrend' => $can['transactions'] ? $this->serviceTransactionsTrend($scope) : [],
            'transactionsByServiceType' => $can['transactions'] ? $this->transactionsByServiceType($scope) : [],
            'transactionsByStatus' => $can['transactions'] ? $this->transactionsByStatus($scope) : [],
            'publicVoiceTrend' => $this->publicVoiceTrend($scope, $can),
            'feedbackByRating' => ($can['serviceFeedback'] ?? false) ? $this->feedbackByRating($scope) : [],
            'tipOffsByStatus' => ($can['tipOffs'] ?? false) ? $this->publicCasesByStatus($this->metrics->tipOffQuery($scope)) : [],
            'complaintsByStatus' => ($can['complaints'] ?? false) ? $this->publicCasesByStatus($this->metrics->complaintQuery($scope)) : [],
            'providersTopUsage' => $can['providers'] || $can['transactions'] ? $this->providersTopUsage($scope) : [],
            'providersByServiceType' => $can['providers'] ? $this->providersByServiceType($scope) : [],
            'transfersByStatus' => $can['transfers'] ? $this->transfersByStatus($scope) : [],
            'transferAging' => $can['transfers'] ? $this->transferAging($scope) : [],
            'auditEventDistribution' => $can['audit'] ? $this->auditEventDistribution($scope) : [],
        ];
    }

    /**
     * The same buckets the KPI strip reports, from the same memoised query.
     *
     * This chart used to run its own `GROUP BY employees.status` — a third full
     * scan of the employees table per dashboard load, returning numbers that
     * had to agree with the KPI strip's but were computed independently. One
     * canonical source now answers both, so they cannot drift apart.
     */
    private function employeesByStatus(array $scope): array
    {
        $counts = $this->metrics->employeeStatusCounts($scope);
        ksort($counts);

        return collect($counts)
            ->map(fn (int $value, string $key): array => ['key' => $key, 'value' => $value])
            ->values()
            ->all();
    }

    private function employeesByAge(array $scope): array
    {
        $today = CarbonImmutable::today();
        $birthDate = $this->dateExpression('employees.date_of_birth');
        $expression = "CASE WHEN employees.date_of_birth IS NULL OR {$birthDate} > ? THEN 'unknown'";
        $bindings = [$today->toDateString()];
        foreach ([20 => 'under_20', 30 => '20_29', 40 => '30_39', 50 => '40_49', 60 => '50_59'] as $age => $key) {
            $expression .= " WHEN {$birthDate} > ? THEN '{$key}'";
            $bindings[] = $today->subYearsNoOverflow($age)->toDateString();
        }
        $expression .= " ELSE '60_plus' END";

        $counts = $this->metrics->employeeQuery($scope)
            ->selectRaw($expression.' as "key", COUNT(*) as "value"', $bindings)
            ->groupBy('key')
            ->get()
            ->pluck('value', 'key');

        return collect(['under_20', '20_29', '30_39', '40_49', '50_59', '60_plus', 'unknown'])
            ->map(fn (string $key): array => ['key' => $key, 'value' => (int) ($counts[$key] ?? 0)])
            ->all();
    }

    /** Columns are supplied only by the fixed employee chart definitions above. */
    private function employeeDistribution(array $scope, string $column): array
    {
        return $this->metrics->employeeQuery($scope)
            ->selectRaw("COALESCE(NULLIF(employees.{$column}, ''), 'unknown') as \"key\", COUNT(*) as \"value\"")
            ->groupBy('key')
            ->orderByDesc('value')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function employeesByOrganizationType(array $scope): array
    {
        return $this->metrics->employeeQuery($scope)
            ->join('employee_assignments as organization_type_assignment', 'organization_type_assignment.id', '=', 'employees.current_assignment_id')
            ->join('organizations', 'organizations.id', '=', 'organization_type_assignment.organization_id')
            ->join('organization_types', 'organization_types.id', '=', 'organizations.organization_type_id')
            ->selectRaw('organization_types.name_en as "key", MAX(organization_types.name_am) as "key_am", COUNT(*) as "value"')
            ->groupBy('organization_types.name_en')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function employeeRegistrationsTrend(array $scope): array
    {
        return $this->metrics->employeeQuery($scope)
            ->whereBetween('employees.created_at', [$scope['date_from'], $scope['date_to']])
            ->selectRaw($this->dateExpression('employees.created_at').' as label, COUNT(*) as "value"')
            ->groupBy(DB::raw($this->dateExpression('employees.created_at')))
            ->orderBy('label')
            ->get()
            ->map(fn ($row): array => ['label' => $row->label, 'value' => (int) $row->value])
            ->all();
    }

    private function organizationsByType(array $scope): array
    {
        return $this->metrics->organizationQuery($scope)
            ->join('organization_types', 'organization_types.id', '=', 'organizations.organization_type_id')
            ->selectRaw('organization_types.name_en as "key", MAX(organization_types.name_am) as "key_am", COUNT(*) as "value"')
            ->groupBy('organization_types.name_en')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function organizationsByStatus(array $scope): array
    {
        return $this->metrics->organizationQuery($scope)
            ->selectRaw('organizations.status as "key", COUNT(*) as "value"')
            ->groupBy('organizations.status')
            ->orderBy('organizations.status')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function positionsByGradeLevel(array $scope): array
    {
        return $this->metrics->positionQuery($scope)
            ->whereNotNull('positions.grade_level')
            ->selectRaw('positions.grade_level as "key", COUNT(*) as "value"')
            ->groupBy('positions.grade_level')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function positionsByJobFamily(array $scope): array
    {
        return $this->metrics->positionQuery($scope)
            ->whereNotNull('positions.job_family')
            ->selectRaw('positions.job_family as "key", COUNT(*) as "value"')
            ->groupBy('positions.job_family')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function positionsByOrganization(array $scope): array
    {
        return $this->metrics->positionQuery($scope)
            ->join('organizations', 'organizations.id', '=', 'positions.organization_id')
            ->selectRaw('organizations.name_en as "key", MAX(organizations.name_am) as "key_am", COUNT(*) as "value"')
            ->groupBy('organizations.name_en')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function positionsByOccupancy(array $scope): array
    {
        return collect($this->metrics->positionOccupancyCounts($scope))
            ->map(fn (int $value, string $key): array => ['key' => $key, 'value' => $value])
            ->values()
            ->all();
    }

    private function cardsByStatus(array $scope): array
    {
        $counts = $this->metrics->cardStatusCounts($scope);
        ksort($counts);

        return collect($counts)
            ->map(fn (int $value, string $key): array => ['key' => $key, 'value' => $value])
            ->values()
            ->all();
    }

    private function cardRequestsByStatus(array $scope): array
    {
        $counts = $this->metrics->cardRequestStatusCounts($scope);
        ksort($counts);

        return collect($counts)
            ->map(fn (int $value, string $key): array => ['key' => $key, 'value' => $value])
            ->values()
            ->all();
    }

    private function cardLifecycleFunnel(array $scope): array
    {
        // Reads from the memoised status maps: six buckets, no extra queries.
        $requests = $this->metrics->cardRequestStatusCounts($scope);
        $cards = $this->metrics->cardStatusCounts($scope);

        return [
            ['key' => 'requested', 'value' => array_sum($requests)],
            ['key' => 'verified', 'value' => $requests['verified'] ?? 0],
            ['key' => 'approved', 'value' => $requests['approved'] ?? 0],
            ['key' => 'printed', 'value' => $cards['printed'] ?? 0],
            ['key' => 'issued', 'value' => $cards['issued'] ?? 0],
            ['key' => 'active', 'value' => $cards['active'] ?? 0],
        ];
    }

    private function verificationAllowedDenied(array $scope): array
    {
        return $this->metrics->verificationQuery($scope)
            ->whereBetween('card_verifications.created_at', [$scope['date_from'], $scope['date_to']])
            ->selectRaw('card_verifications.allowed as "key", COUNT(*) as "value"')
            ->groupBy('card_verifications.allowed')
            ->get()
            ->map(fn ($row): array => ['key' => (bool) $row->key ? 'allowed' : 'denied', 'value' => (int) $row->value])
            ->all();
    }

    private function denialReasons(array $scope): array
    {
        return $this->metrics->verificationQuery($scope)
            ->whereBetween('card_verifications.created_at', [$scope['date_from'], $scope['date_to']])
            ->where('card_verifications.allowed', false)
            ->selectRaw('card_verifications.result_code as "key", COUNT(*) as "value"')
            ->groupBy('card_verifications.result_code')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function verificationTrend(array $scope): array
    {
        return $this->metrics->verificationQuery($scope)
            ->whereBetween('card_verifications.created_at', [$scope['date_from'], $scope['date_to']])
            ->selectRaw($this->dateExpression('card_verifications.created_at').' as label, COUNT(*) as "value"')
            ->groupBy(DB::raw($this->dateExpression('card_verifications.created_at')))
            ->orderBy('label')
            ->get()
            ->map(fn ($row): array => ['label' => $row->label, 'value' => (int) $row->value])
            ->all();
    }

    private function entitlementsByServiceType(array $scope): array
    {
        return $this->metrics->entitlementQuery($scope)
            ->join('service_types', 'service_types.id', '=', 'entitlements.service_type_id')
            ->selectRaw('service_types.name_en as "key", MAX(service_types.name_am) as "key_am", COUNT(*) as "value"')
            ->groupBy('service_types.name_en')
            ->orderByDesc('value')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function entitlementsByStatus(array $scope): array
    {
        return $this->metrics->entitlementQuery($scope)
            ->selectRaw('entitlements.status as "key", COUNT(*) as "value"')
            ->groupBy('entitlements.status')
            ->orderBy('entitlements.status')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    /**
     * What the public sent each day of the period: service feedback, Tip-offs
     * and complaints side by side, each only for a viewer who may see that module.
     *
     * @return list<array<string, int|string>>
     */
    private function publicVoiceTrend(array $scope, array $can): array
    {
        $types = array_keys(array_filter([
            'feedback' => $can['serviceFeedback'] ?? false,
            'suggestion' => $can['tipOffs'] ?? false,
            'complaint' => $can['complaints'] ?? false,
        ]));
        if ($types === []) {
            return [];
        }

        $day = $this->dateExpression('employee_service_feedback.created_at');
        $days = [];
        $rows = $this->metrics->publicVoiceQuery($scope, $types)
            ->toBase()
            ->whereBetween('employee_service_feedback.created_at', [$scope['date_from'], $scope['date_to']])
            ->selectRaw($day.' as label, employee_service_feedback.type as series, COUNT(*) as "value"')
            ->groupBy(DB::raw($day), 'employee_service_feedback.type')
            ->orderBy('label')
            ->get();
        foreach ($rows as $row) {
            $label = (string) $row->label;
            $days[$label] ??= ['label' => $label] + array_fill_keys($types, 0);
            $days[$label][(string) $row->series] = (int) $row->value;
        }

        return array_values($days);
    }

    /** How many service-feedback answers gave each star rating, one to five. */
    private function feedbackByRating(array $scope): array
    {
        $counts = $this->metrics->feedbackQuery($scope)
            ->toBase()
            ->whereNotNull('employee_service_feedback.rating')
            ->selectRaw('employee_service_feedback.rating as "key", COUNT(*) as "value"')
            ->groupBy('employee_service_feedback.rating')
            ->pluck('value', 'key');

        return array_map(fn (int $rating): array => ['key' => (string) $rating, 'value' => (int) ($counts[$rating] ?? 0)], [1, 2, 3, 4, 5]);
    }

    /** Tip-offs or complaints by where they stand; statuses with none are left out. */
    private function publicCasesByStatus(Builder $query): array
    {
        return $query->toBase()
            ->selectRaw('employee_service_feedback.status as "key", COUNT(*) as "value"')
            ->groupBy('employee_service_feedback.status')
            ->orderByDesc('value')
            ->get()
            ->map(fn ($row): array => ['key' => (string) $row->key, 'value' => (int) $row->value])
            ->all();
    }

    private function serviceTransactionsTrend(array $scope): array
    {
        return $this->metrics->transactionQuery($scope)
            ->whereBetween('service_transactions.occurred_at', [$scope['date_from'], $scope['date_to']])
            ->selectRaw($this->dateExpression('service_transactions.occurred_at').' as label, COUNT(*) as "value"')
            ->groupBy(DB::raw($this->dateExpression('service_transactions.occurred_at')))
            ->orderBy('label')
            ->get()
            ->map(fn ($row): array => ['label' => $row->label, 'value' => (int) $row->value])
            ->all();
    }

    private function transactionsByServiceType(array $scope): array
    {
        return $this->metrics->transactionQuery($scope)
            ->join('service_types', 'service_types.id', '=', 'service_transactions.service_type_id')
            ->selectRaw('service_types.name_en as "key", MAX(service_types.name_am) as "key_am", COUNT(*) as "value"')
            ->groupBy('service_types.name_en')
            ->orderByDesc('value')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function transactionsByStatus(array $scope): array
    {
        return $this->metrics->transactionQuery($scope)
            ->selectRaw('service_transactions.status as "key", COUNT(*) as "value"')
            ->groupBy('service_transactions.status')
            ->orderBy('service_transactions.status')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function providersTopUsage(array $scope): array
    {
        // Counts the selected period like every other chart; the all-time join
        // read every transaction ever recorded (load test 2026-10-11).
        return $this->metrics->providerQuery($scope)
            ->leftJoin('service_transactions', fn ($join) => $join
                ->on('service_transactions.service_provider_id', '=', 'service_providers.id')
                ->whereBetween('service_transactions.occurred_at', [$scope['date_from'], $scope['date_to']]))
            ->selectRaw('service_providers.name as "key", COUNT(service_transactions.id) as "value"')
            ->groupBy('service_providers.name')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function providersByServiceType(array $scope): array
    {
        return $this->metrics->providerQuery($scope)
            ->join('service_types', 'service_types.id', '=', 'service_providers.service_type_id')
            ->selectRaw('service_types.name_en as "key", MAX(service_types.name_am) as "key_am", COUNT(service_providers.id) as "value"')
            ->groupBy('service_types.name_en')
            ->orderByDesc('value')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function transfersByStatus(array $scope): array
    {
        return $this->metrics->transferQuery($scope)
            ->selectRaw('employee_transfers.status as "key", COUNT(*) as "value"')
            ->groupBy('employee_transfers.status')
            ->orderBy('employee_transfers.status')
            ->get()
            ->map($this->row(...))
            ->all();
    }

    private function transferAging(array $scope): array
    {
        $pendingTransferQuery = $this->metrics->transferQuery($scope)
            ->whereIn('employee_transfers.status', ['submitted', 'current_organization_confirmed', 'receiving_organization_confirmed']);

        return [
            [
                'key' => '0_3_days',
                'value' => (clone $pendingTransferQuery)
                    ->where('employee_transfers.created_at', '>=', now()->subDays(3))
                    ->count(),
            ],
            [
                'key' => '4_7_days',
                'value' => (clone $pendingTransferQuery)
                    ->whereBetween('employee_transfers.created_at', [now()->subDays(7), now()->subDays(4)])
                    ->count(),
            ],
            [
                'key' => '8_plus_days',
                'value' => (clone $pendingTransferQuery)
                    ->where('employee_transfers.created_at', '<', now()->subDays(7))
                    ->count(),
            ],
        ];
    }

    private function auditEventDistribution(array $scope): array
    {
        return DB::table('audit_logs')
            ->when(
                ! $scope['global_access'] && $scope['organization_ids'] !== [],
                fn ($query) => $query->whereIn('organization_id', $scope['organization_ids'])
            )
            ->when(
                ! $scope['global_access'] && $scope['organization_ids'] === [],
                fn ($query) => $query->whereRaw('1 = 0')
            )
            ->whereBetween('created_at', [$scope['date_from'], $scope['date_to']])
            ->selectRaw('event_type as "key", COUNT(*) as "value"')
            ->groupBy('event_type')
            ->orderByDesc('value')
            ->limit($scope['top_limit'])
            ->get()
            ->map($this->row(...))
            ->all();
    }
}
