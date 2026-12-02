<?php

declare(strict_types=1);

namespace App\Services\SituationRoom;

use App\Services\SituationRoom\Analytics\WorkforceQueries;
use Throwable;

/**
 * What the Situation Room landing page says about the rest of the room: one
 * headline per category, the alert rules, the data quality checks, this period
 * against the last, and the institutions with something recorded.
 *
 * Read from the categories' own (cached) payloads, so the landing page can never
 * disagree with the page it links to and a category the viewer may not open is
 * never read. Aggregates only: panels that name people are not looked at.
 */
final readonly class SituationBriefing
{
    /** Figures a launcher card has room for. */
    private const HEADLINES = 2;

    /** Institutions listed side by side before the link to the full table. */
    private const INSTITUTIONS = 8;

    /**
     * The charts the landing page shows per area: category => panel keys, in the
     * order they are drawn. Aggregate charts only; one with nothing recorded is
     * left out rather than drawn empty.
     */
    private const CHARTS = [
        'people' => [
            'workforce' => ['gender', 'employment_type', 'age_bands', 'grade_levels', 'employee_status'],
        ],
        'public_voice' => [
            'complaints' => ['complaints_status'],
            'tip_offs' => ['tip_offs_status'],
            'feedback' => ['feedback_ratings'],
        ],
        'operations' => [
            'requests' => ['support_tickets_by_status'],
            'credentials' => ['id_card_status'],
            'cases' => ['grievance_stages'],
            'communication' => ['messages_trend'],
            'movement' => ['employment_status_changes'],
            'court' => ['court_status'],
            'assessment' => ['submission_status'],
        ],
    ];

    /** Charts drawn per area, so each fills whole rows of three beside the wide chart it already has. */
    private const CHARTS_PER_AREA = ['people' => 4, 'public_voice' => 3, 'operations' => 3];

    /** Charts on an area's own page: two rows of three. */
    private const AREA_CHARTS = 6;

    private const CHART_TYPES = ['bar', 'hbar', 'stacked', 'line', 'donut'];

    /**
     * Where a share turns from red to amber to green on the landing page. A reading
     * aid chosen for the display, not a performance standard: it is sent with the
     * figures so the page can say what each colour means.
     */
    private const BANDS = ['good' => 80, 'watch' => 50];

    public function __construct(
        private SituationRoomService $room,
        private OrganizationRollup $rollup,
    ) {}

    /** @return array<string, mixed> */
    public function build(SituationContext $context): array
    {
        $panels = [];
        $headlines = [];

        foreach (SituationCategory::visibleFor($context->user) as $category) {
            if ($category === SituationCategory::Overview) {
                continue;
            }

            $byKey = [];
            foreach ($this->room->category($category, $context)['payload']['panels'] as $panel) {
                $byKey[$panel['key']] = $panel;
            }
            $panels[$category->value] = $byKey;
            $headlines[$category->value] = $this->headlines($byKey);
        }

        return [
            'headlines' => $headlines,
            'structure' => $panels['structure']['structure_kpis']['data']['items'] ?? [],
            'attention' => $panels['critical_attention']['attention_kpis']['data']['items'] ?? [],
            'comparison' => $panels['trends']['trends_comparison']['data']['rows'] ?? [],
            'quality' => $panels['data_quality']['quality_checks']['data']['rows'] ?? [],
            'institutions' => $this->institutions($panels['trends']['trends_organizations'] ?? null),
            'placement' => $this->placement($context),
            'charts' => $this->charts($panels),
            'area_charts' => $this->areaCharts($panels),
            'scorecard' => $this->scorecard($panels),
        ];
    }

    /**
     * The charts an area's own page opens on, read from the pages of that area:
     * one from each page before a second from any, so every page of the area is
     * seen and a page added to the area later brings its chart with it.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $panels
     * @return array<string, list<array{category: string, panel: array<string, mixed>}>>
     */
    private function areaCharts(array $panels): array
    {
        $queues = [];

        foreach ($panels as $category => $byKey) {
            $section = SituationCategory::from($category)->section();

            foreach ($byKey as $panel) {
                if (in_array($panel['type'], self::CHART_TYPES, true) && $this->hasFigures($panel)) {
                    $queues[$section][$category][] = ['category' => $category, 'panel' => ['span' => 1] + $panel];
                }
            }
        }

        $charts = [];

        foreach ($queues as $section => $byCategory) {
            $charts[$section] = [];

            for ($round = 0; $round < self::AREA_CHARTS; $round++) {
                foreach ($byCategory as $picks) {
                    if (isset($picks[$round]) && count($charts[$section]) < self::AREA_CHARTS) {
                        $charts[$section][] = $picks[$round];
                    }
                }
            }
        }

        return $charts;
    }

    /**
     * @param  array<string, array<string, array<string, mixed>>>  $panels
     * @return array<string, list<array{category: string, panel: array<string, mixed>}>>
     */
    private function charts(array $panels): array
    {
        $charts = [];

        foreach (self::CHARTS as $area => $categories) {
            $charts[$area] = [];

            foreach ($categories as $category => $keys) {
                foreach ($keys as $key) {
                    $panel = $panels[$category][$key] ?? null;

                    if ($panel !== null && $this->hasFigures($panel) && count($charts[$area]) < self::CHARTS_PER_AREA[$area]) {
                        $charts[$area][] = ['category' => $category, 'panel' => ['span' => 1] + $panel];
                    }
                }
            }
        }

        return $charts;
    }

    /**
     * What a leader holds the room to: how much of the public's voice was closed,
     * and whether the monitoring reports that were due came in on time.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $panels
     * @return array<string, mixed>
     */
    private function scorecard(array $panels): array
    {
        $response = [];

        foreach (['complaints', 'tip_offs', 'feedback'] as $category) {
            $figures = $this->figures($panels[$category]["{$category}_kpis"] ?? null);

            if ($figures === null) {
                continue;
            }

            $resolved = $figures["{$category}_resolved"]['value'] ?? null;
            $open = $figures["{$category}_open"]['value'] ?? null;

            $response[] = [
                'category' => $category,
                'received' => $figures["{$category}_received"]['value'] ?? null,
                'resolved' => $resolved,
                'open' => $open,
                // Of what was on the table (closed in the period or still open), the part that was closed.
                'share' => $resolved === null || $open === null || $resolved + $open === 0 ? null : (int) round(100 * $resolved / ($resolved + $open)),
                'days' => $figures['average_days_to_outcome']['value'] ?? null,
            ];
        }

        $reporting = null;
        $monitoring = $this->figures($panels['service_monitoring']['sm_kpis'] ?? null);

        if ($monitoring !== null) {
            $rows = [];
            foreach (['sm_on_time', 'sm_late', 'sm_missing', 'sm_in_progress'] as $key) {
                if (isset($monitoring[$key])) {
                    $rows[] = ['key' => $key, 'label' => $monitoring[$key]['label'], 'value' => (int) ($monitoring[$key]['value'] ?? 0)];
                }
            }
            $count = fn (string $key): int => (int) ($monitoring[$key]['value'] ?? 0);
            $due = $count('sm_on_time') + $count('sm_late') + $count('sm_missing');
            $reporting = ['rows' => $rows, 'due' => $due, 'share' => $due === 0 ? null : (int) round(100 * $count('sm_on_time') / $due)];
        }

        return ['bands' => self::BANDS, 'response' => $response, 'reporting' => $reporting];
    }

    /**
     * A headline panel's figures by key; null when the panel is missing or says why it has none.
     *
     * @param  array<string, mixed>|null  $panel
     * @return array<string, array<string, mixed>>|null
     */
    private function figures(?array $panel): ?array
    {
        if ($panel === null || $panel['type'] !== 'kpis') {
            return null;
        }

        return array_column($panel['data']['items'], null, 'key');
    }

    /**
     * A chart with at least one figure to draw. A withheld (null) value counts:
     * it is drawn as "fewer than k", not as nothing.
     *
     * @param  array<string, mixed>  $panel
     */
    private function hasFigures(array $panel): bool
    {
        foreach ($panel['data']['series'] ?? [] as $series) {
            foreach ($series['values'] as $value) {
                if ($value === null || $value > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, array<string, mixed>>  $panels
     * @return list<array<string, mixed>>
     */
    private function headlines(array $panels): array
    {
        foreach ($panels as $panel) {
            if ($panel['type'] === 'kpis') {
                $figures = array_filter($panel['data']['items'], fn (array $item): bool => ($item['state'] ?? null) !== 'not_configured');

                return array_map(fn (array $item): array => [
                    'key' => $item['key'],
                    'label' => $item['label'],
                    'value' => $item['value'],
                    'unit' => $item['unit'] ?? null,
                    'state' => $item['state'] ?? null,
                ], array_slice(array_values($figures), 0, self::HEADLINES));
            }
        }

        return [];
    }

    /**
     * The roll-up rows with something recorded, still in name order: there to read
     * across, not to rank (see TrendsAnalytics).
     *
     * @param  array<string, mixed>|null  $panel
     * @return array{columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, active: int, total: int}|null
     */
    private function institutions(?array $panel): ?array
    {
        if ($panel === null || $panel['type'] !== 'table') {
            return null;
        }

        $active = array_values(array_filter($panel['data']['rows'], function (array $row): bool {
            unset($row['organization']);

            return array_sum($row) > 0;
        }));

        return [
            'columns' => array_values(array_filter($panel['data']['columns'], fn (array $column): bool => $column['key'] !== 'organization')),
            'rows' => array_slice($active, 0, self::INSTITUTIONS),
            'active' => count($active),
            'total' => count($panel['data']['rows']),
        ];
    }

    /**
     * How many of the people in scope sit on the published hierarchy; the rest
     * cannot appear under any institution in a roll-up.
     *
     * @return array{placed: int, total: int}|null
     */
    private function placement(SituationContext $context): ?array
    {
        if (! $context->can(SituationPermissions::WORKFORCE)) {
            return null;
        }

        // Like a panel, one figure failing must not cost the page the rest of its briefing.
        try {
            $byOrganization = WorkforceQueries::headcountByOrganization($context);
            $total = array_sum($byOrganization);
            $unplaced = OrganizationRollup::sum($byOrganization, $this->rollup->for($context->scope))['__unplaced'] ?? 0;

            return ['placed' => $total - $unplaced, 'total' => $total];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
