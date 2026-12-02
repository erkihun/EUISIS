<?php

declare(strict_types=1);

namespace App\Services\SituationRoom\Analytics;

use App\Services\SituationRoom\SituationContext;
use App\Services\SituationRoom\SituationLabel;
use App\Services\SituationRoom\SituationPanel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Letters: what came in, what went out, what is still open in the registry
 * and what has passed its reply date. A letter sits with the institution that
 * holds it; a registry entry with the institution whose registry it is in.
 * Counts only; no subject, sender or addressee is shown.
 *
 * The status lists are the stored values of the Letters module, kept here as
 * fixed lists so an unknown value never reaches the screen untranslated.
 */
final class LettersAnalytics extends SituationAnalytics
{
    public const SOURCE = 'situationRoom.sources.letters';

    private const DIRECTIONS = ['incoming', 'outgoing', 'internal'];

    private const STATUSES = ['draft', 'pending_approval', 'approved', 'dispatched', 'received', 'cancelled'];

    private const REGISTRY = ['pending_receipt', 'registered', 'routed', 'in_progress', 'closed'];

    private const PRIORITIES = ['normal', 'urgent', 'very_urgent'];

    public function panels(SituationContext $context): array
    {
        return [
            'letters_kpis' => fn (): SituationPanel => $this->kpis($context),
            'letters_by_direction' => fn (): SituationPanel => $this->byDirection($context),
            'letters_registry_status' => fn (): SituationPanel => $this->registryStatus($context),
            'letters_by_status' => fn (): SituationPanel => $this->byStatus($context),
            'letters_trend' => fn (): SituationPanel => $this->lettersTrend($context),
            'letters_by_organization' => fn (): SituationPanel => $this->byOrganization($context),
        ];
    }

    private function letters(SituationContext $context): Builder
    {
        $query = DB::table('letters as l');
        $context->scope->apply($query, 'l.organization_id');

        return $query;
    }

    /** Registry entries of letters that came in. */
    private function incoming(SituationContext $context): Builder
    {
        $query = DB::table('letter_registrations as rg')->where('rg.direction', 'incoming');
        $context->scope->apply($query, 'rg.organization_id');

        return $query;
    }

    private function inThePeriod(SituationContext $context): Builder
    {
        return $this->inPeriod($this->letters($context), 'l.created_at', $context->period());
    }

    private function kpis(SituationContext $context): SituationPanel
    {
        $open = $this->incoming($context)->where('rg.status', '!=', 'closed');

        return SituationPanel::kpis('letters_kpis', $this->title('letters_kpis'), self::SOURCE, [
            $this->kpi('letters_received', $this->inPeriod($this->incoming($context), 'rg.created_at', $context->period())->count()),
            $this->kpi('letters_dispatched', $this->inPeriod($this->letters($context)->whereNotNull('l.dispatched_at'), 'l.dispatched_at', $context->period())->count()),
            $this->kpi('letters_open', (clone $open)->count()),
            $this->kpi('letters_overdue', (clone $open)->whereNotNull('rg.due_on')->where('rg.due_on', '<', now()->toDateString())->count()),
            $this->kpi('letters_pending_approval', $this->letters($context)->where('l.status', 'pending_approval')->count()),
            $this->kpi('letters_closed', $this->inPeriod($this->incoming($context)->where('rg.status', 'closed'), 'rg.closed_at', $context->period())->count()),
        ]);
    }

    private function byDirection(SituationContext $context): SituationPanel
    {
        $counts = $this->countBy($this->inThePeriod($context), 'l.direction');

        return $this->chart('letters_by_direction', 'donut', self::SOURCE, $this->valueLabels('letter_direction', self::DIRECTIONS), [
            ['key' => 'letters', 'label' => SituationLabel::key('situationRoom.series.letters'), 'values' => array_map(fn (string $b): int => $counts[$b] ?? 0, self::DIRECTIONS)],
        ]);
    }

    /** Where the letters that came in stand in the registry, as of now. */
    private function registryStatus(SituationContext $context): SituationPanel
    {
        $counts = $this->countBy($this->incoming($context), 'rg.status');

        return $this->chart('letters_registry_status', 'bar', self::SOURCE, $this->valueLabels('letter_registry_status', self::REGISTRY), [
            ['key' => 'letters', 'label' => SituationLabel::key('situationRoom.series.letters'), 'values' => array_map(fn (string $b): int => $counts[$b] ?? 0, self::REGISTRY)],
        ]);
    }

    /** Letters of the period by their own status, split by how urgent they are. */
    private function byStatus(SituationContext $context): SituationPanel
    {
        $rows = $this->inThePeriod($context)
            ->selectRaw('l.status AS status, l.priority AS priority, COUNT(*) AS total')
            ->groupBy('l.status', 'l.priority')
            ->get();
        $matrix = [];
        foreach ($rows as $row) {
            $matrix[(string) $row->priority][(string) $row->status] = (int) $row->total;
        }

        return $this->chart('letters_by_status', 'stacked', self::SOURCE, $this->valueLabels('letter_status', self::STATUSES), array_map(
            fn (string $priority): array => [
                'key' => $priority,
                'label' => SituationLabel::key("situationRoom.values.letter_priority.{$priority}"),
                'values' => array_map(fn (string $status): int => $matrix[$priority][$status] ?? 0, self::STATUSES),
            ],
            self::PRIORITIES,
        ));
    }

    private function lettersTrend(SituationContext $context): SituationPanel
    {
        $received = $this->trend($this->incoming($context), 'rg.created_at', $context->period());
        $dispatched = $this->trend($this->letters($context)->whereNotNull('l.dispatched_at'), 'l.dispatched_at', $context->period());

        return $this->chart('letters_trend', 'line', self::SOURCE, $received['categories'], [
            ['key' => 'letters_received', 'label' => SituationLabel::key('situationRoom.kpi.letters_received'), 'values' => $received['values']],
            ['key' => 'letters_dispatched', 'label' => SituationLabel::key('situationRoom.kpi.letters_dispatched'), 'values' => $dispatched['values']],
        ], span: 2);
    }

    /** Letters still open in each institution's registry. */
    private function byOrganization(SituationContext $context): SituationPanel
    {
        $open = $this->incoming($context)->where('rg.status', '!=', 'closed');
        $rolled = $this->rolledUp($context, $this->countBy($open, 'rg.organization_id'));

        return $this->chart('letters_by_organization', 'hbar', self::SOURCE, $rolled['categories'], [
            ['key' => 'letters_open', 'label' => SituationLabel::key('situationRoom.kpi.letters_open'), 'values' => $rolled['values']],
        ], span: 2);
    }
}
