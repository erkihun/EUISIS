<?php

declare(strict_types=1);

namespace Modules\Training\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingRound;
use Modules\Training\Domain\Models\TrainingTopic;

/**
 * Collecting the training needs (ADR 0069 §2–§4): the training unit opens a
 * round; each institution's HR officer enters the institution's needs and
 * sends them in one go; the unit accepts each need into a program of the
 * yearly plan, sends it back, or declines it, always with the reason.
 */
class TrainingNeeds
{
    public function __construct(
        private readonly WriteAuditLogAction $audit,
        private readonly TrainingCalendar $calendar,
        private readonly TrainingNotifier $notifier,
    ) {}

    /** @param array{title: string, budget_year: int, opens_on: string, closes_on: string, instructions?: string|null} $data */
    public function saveRound(?TrainingRound $round, array $data, User $actor, ?Request $request = null): TrainingRound
    {
        $old = $round?->only(['title', 'budget_year', 'opens_on', 'closes_on']);
        $round ??= (new TrainingRound)->forceFill(['status' => TrainingRound::STATUS_DRAFT, 'created_by' => $actor->getKey()]);
        // The budget year is fixed once institutions have entered needs for it.
        if ($round->exists && $round->needs()->exists()) {
            $data['budget_year'] = $round->budget_year;
        }
        $topicIds = $data['topic_ids'] ?? null;
        $newTopics = $data['new_topics'] ?? [];
        unset($data['topic_ids'], $data['new_topics']);

        DB::transaction(function () use ($round, $data, $topicIds, $newTopics, $actor): void {
            $round->fill([...$data, 'instructions' => $data['instructions'] ?? null])->save();
            // A request that says nothing about subjects leaves the round's subjects as they are.
            if ($topicIds === null && $newTopics === []) {
                return;
            }
            $topicIds ??= [];
            // A subject written on the round's form joins the unit's list; one already there is used as it is.
            foreach ($newTopics as $new) {
                $topic = TrainingTopic::query()->where('title', $new['title'])->first()
                    ?? tap((new TrainingTopic)->forceFill(['created_by' => $actor->getKey(), 'is_active' => true])->fill($new))->save();
                $topicIds[] = $topic->id;
            }
            $round->topics()->sync(array_values(array_unique($topicIds)));
        });

        $this->audit->execute(AuditEventType::TrainingRoundSaved, $actor, $round,
            oldValues: $old, newValues: $round->only(['title', 'budget_year', 'opens_on', 'closes_on']), request: $request);

        return $round;
    }

    /** A draft round is opened; a closed one is opened again after its closing day was moved. */
    public function openRound(TrainingRound $round, User $actor, ?Request $request = null): TrainingRound
    {
        if ($round->status === TrainingRound::STATUS_OPEN) {
            return $round;
        }
        if ($round->closes_on->toDateString() < $this->calendar->today()) {
            throw ValidationException::withMessages(['round' => __('training::messages.round.closing_day_passed')]);
        }
        $first = $round->status === TrainingRound::STATUS_DRAFT;
        $round->forceFill(['status' => TrainingRound::STATUS_OPEN, 'closed_at' => null, 'closed_by' => null])->save();

        $this->audit->execute(AuditEventType::TrainingRoundOpened, $actor, $round, newValues: ['title' => $round->title, 'closes_on' => $round->closes_on->toDateString()], request: $request);
        if ($first) {
            $this->notifier->roundOpened($round, $actor);
        }

        return $round;
    }

    public function closeRound(TrainingRound $round, User $actor, ?Request $request = null): TrainingRound
    {
        if ($round->status !== TrainingRound::STATUS_OPEN) {
            return $round;
        }
        $round->forceFill(['status' => TrainingRound::STATUS_CLOSED, 'closed_at' => now(), 'closed_by' => $actor->getKey()])->save();

        $this->audit->execute(AuditEventType::TrainingRoundClosed, $actor, $round, newValues: ['title' => $round->title], request: $request);

        return $round;
    }

    /** @param array<string, mixed> $data the fields of the needs collection form */
    public function saveNeed(?TrainingNeed $need, TrainingRound $round, string $organizationId, array $data, User $actor): TrainingNeed
    {
        $this->assertAccepting($round);
        if ($need !== null && ! $need->isEditable()) {
            throw ValidationException::withMessages(['need' => __('training::messages.need.not_editable')]);
        }
        $need ??= (new TrainingNeed)->forceFill([
            'round_id' => $round->id,
            'organization_id' => $organizationId,
            'status' => TrainingNeed::STATUS_DRAFT,
            'created_by' => $actor->getKey(),
        ]);
        $need->fill([
            ...$data,
            'topic_id' => $data['topic_id'] ?? null,
            'preferred_quarter' => $data['preferred_quarter'] ?? null,
            'expected_result' => $data['expected_result'] ?? null,
        ])->save();

        return $need;
    }

    public function deleteNeed(TrainingNeed $need): void
    {
        if (! $need->isEditable()) {
            throw ValidationException::withMessages(['need' => __('training::messages.need.not_editable')]);
        }
        $need->delete();
    }

    /** Sends every need of the institution that is still with it (new, or sent back). @return int how many were sent */
    public function submit(TrainingRound $round, Organization $organization, User $actor, ?Request $request = null): int
    {
        $this->assertAccepting($round);
        $pending = TrainingNeed::query()->where('round_id', $round->id)->where('organization_id', $organization->id)
            ->whereIn('status', [TrainingNeed::STATUS_DRAFT, TrainingNeed::STATUS_RETURNED]);
        $ids = $pending->pluck('id')->all();
        if ($ids === []) {
            throw ValidationException::withMessages(['need' => __('training::messages.need.nothing_to_send')]);
        }

        TrainingNeed::query()->whereIn('id', $ids)->update([
            'status' => TrainingNeed::STATUS_SUBMITTED,
            'submitted_by' => $actor->getKey(),
            'submitted_at' => now()->utc()->format('Y-m-d H:i:s'),
            'decision_note' => null, 'decided_by' => null, 'decided_at' => null,
            'updated_at' => now()->utc()->format('Y-m-d H:i:s'),
        ]);

        $this->audit->execute(AuditEventType::TrainingNeedsSubmitted, $actor, $round, (string) $organization->id,
            newValues: ['round' => $round->title, 'needs' => count($ids)], request: $request);
        $this->notifier->needsSubmitted($round, $organization, $actor);

        return count($ids);
    }

    /**
     * The training unit's decision on sent needs of one round.
     *
     * @param  list<string>  $needIds
     * @param  array{program_id?: string|null, program_title?: string|null, program_category?: string|null, note?: string|null}  $payload
     * @return int how many needs were decided
     */
    public function decide(TrainingRound $round, array $needIds, string $action, array $payload, User $actor, ?Request $request = null): int
    {
        return DB::transaction(function () use ($round, $needIds, $action, $payload, $actor, $request): int {
            $needs = TrainingNeed::query()->where('round_id', $round->id)->whereIn('id', $needIds)
                ->where('status', TrainingNeed::STATUS_SUBMITTED)->lockForUpdate()->get();
            if ($needs->isEmpty() || $needs->count() !== count(array_unique($needIds))) {
                throw ValidationException::withMessages(['needs' => __('training::messages.need.not_waiting')]);
            }

            $program = null;
            if ($action === 'accept') {
                $program = $this->programFor($round, $needs->all(), $payload, $actor);
            }
            $status = ['accept' => TrainingNeed::STATUS_ACCEPTED, 'return' => TrainingNeed::STATUS_RETURNED, 'decline' => TrainingNeed::STATUS_DECLINED][$action];
            $note = $action === 'accept' ? null : (string) ($payload['note'] ?? '');

            foreach ($needs as $need) {
                $need->forceFill([
                    'status' => $status,
                    'program_id' => $program?->id,
                    'decision_note' => $note,
                    'decided_by' => $actor->getKey(),
                    'decided_at' => now(),
                ])->save();
                $this->audit->execute(AuditEventType::TrainingNeedDecided, $actor, $need, $need->organization_id,
                    newValues: ['title' => $need->title, 'status' => $status, 'program' => $program?->title], reason: $note, request: $request);
                $this->notifier->needDecided($need);
            }

            return $needs->count();
        });
    }

    /**
     * The program accepted needs go into: an existing one of the same budget
     * year, or a new one named here. A new program starts with the people the
     * needs ask for as its planned participants.
     *
     * @param  array<int, TrainingNeed>  $needs
     * @param  array{program_id?: string|null, program_title?: string|null, program_category?: string|null}  $payload
     */
    private function programFor(TrainingRound $round, array $needs, array $payload, User $actor): TrainingProgram
    {
        if (! empty($payload['program_id'])) {
            $program = TrainingProgram::query()->whereKey($payload['program_id'])->where('budget_year', $round->budget_year)
                ->where('status', TrainingProgram::STATUS_PLANNED)->first();
            if ($program === null) {
                throw ValidationException::withMessages(['program_id' => __('training::messages.program.not_available')]);
            }

            return $program;
        }

        $program = new TrainingProgram([
            'budget_year' => $round->budget_year,
            'title' => (string) ($payload['program_title'] ?? ''),
            'category' => (string) ($payload['program_category'] ?? ''),
            'planned_participants' => array_sum(array_map(static fn (TrainingNeed $need): int => $need->participants(), $needs)),
        ]);
        $program->forceFill(['status' => TrainingProgram::STATUS_PLANNED, 'created_by' => $actor->getKey()])->save();
        $this->audit->execute(AuditEventType::TrainingProgramSaved, $actor, $program, newValues: $program->only(['title', 'category', 'budget_year']));

        return $program;
    }

    private function assertAccepting(TrainingRound $round): void
    {
        if (! $round->acceptsNeedsOn($this->calendar->today())) {
            throw ValidationException::withMessages(['round' => __('training::messages.round.not_accepting')]);
        }
    }
}
