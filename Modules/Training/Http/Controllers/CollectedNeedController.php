<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Application\Services\TrainingAccess;
use Modules\Training\Application\Services\TrainingPresenter;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingRound;

/**
 * Training > Training needs: what the institutions sent in a round, in one
 * table (ADR 0069 §3b). A row is an institution, a column is a training
 * topic, a cell is what that institution asked for on that topic. Only sent
 * needs are counted; what an institution has not sent yet is still its own.
 */
class CollectedNeedController extends Controller
{
    /** The one column that gathers every subject institutions wrote themselves. */
    private const WRITTEN = 'written';

    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingPresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);

        $rounds = TrainingRound::query()->where('status', '!=', TrainingRound::STATUS_DRAFT)
            ->orderByDesc('closes_on')->orderBy('id')->limit(100)->get();
        $requested = is_string($request->query('round')) ? (string) $request->query('round') : '';
        abort_if($requested !== '' && ! Str::isUuid($requested), 404);
        $round = $requested === '' ? $rounds->first() : $rounds->firstWhere('id', $requested);
        abort_if($requested !== '' && $round === null, 404);
        $category = in_array($request->query('category'), TrainingNeed::CATEGORIES, true) ? (string) $request->query('category') : '';

        [$columns, $institutions] = $round === null ? [[], []] : $this->table($round, $category);

        return Inertia::render('modules/training/CollectedNeeds', [
            'trainingRounds' => $rounds->map(fn (TrainingRound $item): array => ['id' => $item->id, 'title' => $item->title, 'budget_year' => $item->budget_year])->all(),
            'trainingRound' => $round === null ? null : $this->presenter->round($round),
            'trainingFilters' => ['round' => $round?->id ?? '', 'category' => $category],
            'trainingColumns' => $columns,
            'trainingMatrix' => $institutions,
            'trainingTotals' => [
                'needs' => array_sum(array_column($institutions, 'needs')),
                'female' => $female = array_sum(array_column($institutions, 'female')),
                'male' => $male = array_sum(array_column($institutions, 'male')),
                'people' => $female + $male,
                'topics' => count(array_filter($columns, fn (array $column): bool => $column['needs'] > 0 && $column['key'] !== self::WRITTEN))
                    + (int) (collect($columns)->firstWhere('key', self::WRITTEN)['subjects'] ?? 0),
                'institutions' => count($institutions),
            ],
        ]);
    }

    /**
     * The columns (the topics chosen for the round, also those nobody asked
     * for, then one column for subjects written in words) and the rows (every
     * institution that sent a need), each cell holding needs, men and women.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function table(TrainingRound $round, string $category): array
    {
        $figures = ['needs' => 0, 'male' => 0, 'female' => 0];

        /** @var array<string, array<string, mixed>> $columns */
        $columns = [];
        /** @var array<string, string> $byName */
        $byName = [];
        $topics = $round->topics()->when($category !== '', fn ($query) => $query->where('category', $category))
            ->orderBy('category')->orderBy('title')->get(['training_topics.id', 'title', 'category']);
        foreach ($topics as $topic) {
            $columns[$topic->id] = ['key' => $topic->id, 'title' => $topic->title, 'category' => $topic->category, 'subjects' => 0, ...$figures];
            $byName[mb_strtolower(trim($topic->title))] = $topic->id;
        }

        $groups = TrainingNeed::query()->where('round_id', $round->id)->whereNotNull('submitted_at')
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->selectRaw('organization_id, topic_id, title, category, count(*) as needs, sum(male_count) as male, sum(female_count) as female')
            ->groupBy('organization_id', 'topic_id', 'title', 'category')->get();

        /** @var array<string, array<string, mixed>> $rows */
        $rows = [];
        /** @var array<string, true> $written */
        $written = [];
        foreach ($groups as $group) {
            // A picked topic that was since taken out of the round keeps its own column;
            // a subject written in words that names a topic of the round is that topic.
            $name = mb_strtolower(trim((string) $group->title));
            $key = $group->topic_id ?? $byName[$name] ?? self::WRITTEN;
            if ($key === self::WRITTEN) {
                $written[$name] = true;
            }
            $columns[$key] ??= ['key' => $key, 'title' => $key === self::WRITTEN ? '' : (string) $group->title, 'category' => $key === self::WRITTEN ? '' : (string) $group->category, 'subjects' => 0, ...$figures];
            $organizationId = (string) $group->organization_id;
            $rows[$organizationId] ??= ['id' => $organizationId, 'cells' => [], ...$figures];
            $rows[$organizationId]['cells'][$key] ??= $figures;
            foreach (array_keys($figures) as $figure) {
                $value = (int) $group->{$figure};
                $columns[$key][$figure] += $value;
                $rows[$organizationId][$figure] += $value;
                $rows[$organizationId]['cells'][$key][$figure] += $value;
            }
        }

        // The written-in column comes last, and says how many different subjects it holds.
        if (isset($columns[self::WRITTEN])) {
            $last = [...$columns[self::WRITTEN], 'subjects' => count($written)];
            unset($columns[self::WRITTEN]);
            $columns[self::WRITTEN] = $last;
        }

        $names = Organization::query()->whereIn('id', array_keys($rows))->get(['id', 'name_en', 'name_am'])->keyBy('id');
        $institutions = collect($rows)->map(fn (array $row): array => [...$this->presenter->organization($names->get($row['id'])), ...$row])
            ->sort(fn (array $a, array $b): int => [$b['male'] + $b['female'], (string) $a['name_en']] <=> [$a['male'] + $a['female'], (string) $b['name_en']])
            ->values()->all();

        return [array_values($columns), $institutions];
    }
}
