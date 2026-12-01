<?php

declare(strict_types=1);

namespace Modules\Court\Application\Services;

use App\Services\Calendar\WorkingDayCalculator;
use App\Services\Legal\StatutoryDeadlineService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Court\Domain\Models\CourtStaffMember;
use Modules\Court\Domain\Models\Decision;
use Modules\Court\Domain\Models\DecisionCopy;

/**
 * The copy of a decision and its deadline (ADR 0050). Proclamation 86/2017, as
 * the court's approved structure study quotes it: the court makes the copy of
 * its decision reach the appellant or the institution's representative within
 * five working days of the decision, and a side that argues a basic error of
 * law may appeal within sixty days of receiving it.
 *
 * Working days are the system's own: the work week marked for statutory
 * deadlines under Working Days → Work Weeks (StatutoryDeadlineService) and the
 * shared public-holiday list. Nothing here keeps a calendar of its own.
 */
final class DecisionCopies
{
    /** Working days the court has to make the copy reach the sides. */
    public const WORKING_DAYS = 5;

    /** Days a side has, from receiving the copy, to appeal a basic error of law. */
    public const APPEAL_DAYS = 60;

    private const TIMEZONE = 'Africa/Addis_Ababa';

    public function __construct(
        private readonly WorkingDayCalculator $calendar,
        private readonly StatutoryDeadlineService $deadlines,
    ) {}

    /** The day the decision was given, once it is published; null while it is a draft. */
    public function givenOn(Decision $decision): ?string
    {
        if (! $decision->isPublished()) {
            return null;
        }

        return ($decision->decision_date ?? $decision->approved_at ?? $decision->updated_at)?->toDateString();
    }

    /** The last day for the copy to reach the sides; null while the decision is a draft. */
    public function dueOn(Decision $decision): ?string
    {
        $given = $this->givenOn($decision);

        return $given === null ? null
            : $this->calendar->addWorkingDays(Carbon::parse($given), self::WORKING_DAYS, $this->deadlines->workWeekDays())->toDateString();
    }

    /**
     * Where the copy stands, for the decision page and the register.
     *
     * @return array{
     *   state: string, given_on: ?string, due_on: ?string, working_days: int, appeal_days: int, working_days_late: int,
     *   parties: list<array{party: string, delivered_on: ?string, method: ?string, recipient_name: ?string, note: ?string, recorded_by: ?string, on_time: ?bool, working_days_late: int, appeal_until: ?string}>
     * }
     */
    public function summary(Decision $decision): array
    {
        $given = $this->givenOn($decision);
        $due = $this->dueOn($decision);
        $today = $this->today();
        $copies = $decision->relationLoaded('copies') ? $decision->copies : $decision->copies()->with('recorder:id,name')->get();
        $week = $this->deadlines->workWeekDays();

        $parties = [];
        foreach (DecisionCopy::PARTIES as $party) {
            /** @var DecisionCopy|null $copy */
            $copy = $copies->firstWhere('party', $party);
            $delivered = $copy?->delivered_on?->toDateString();
            $late = $delivered !== null && $due !== null && $delivered > $due
                ? $this->calendar->workingDaysBetween(Carbon::parse($due), Carbon::parse($delivered), $week) : 0;
            $parties[] = [
                'party' => $party,
                'delivered_on' => $delivered,
                'method' => $copy?->method,
                'recipient_name' => $copy?->recipient_name,
                'note' => $copy?->note,
                'recorded_by' => $copy?->relationLoaded('recorder') ? $copy->recorder?->name : null,
                'on_time' => $delivered === null || $due === null ? null : $delivered <= $due,
                'working_days_late' => $late,
                'appeal_until' => $delivered === null ? null : Carbon::parse($delivered)->addDays(self::APPEAL_DAYS)->toDateString(),
            ];
        }

        $missing = collect($parties)->whereNull('delivered_on')->isNotEmpty();
        $overdue = $missing && $due !== null && $today > $due;
        $state = match (true) {
            $given === null => 'not_given',
            $overdue => 'overdue',
            $missing => 'pending',
            collect($parties)->contains('on_time', false) => 'delivered_late',
            default => 'delivered',
        };

        return [
            'state' => $state,
            'given_on' => $given,
            'due_on' => $due,
            'working_days' => self::WORKING_DAYS,
            'appeal_days' => self::APPEAL_DAYS,
            // How far past the last day an undelivered copy is today.
            'working_days_late' => $overdue ? $this->calendar->workingDaysBetween(Carbon::parse($due), Carbon::parse($today), $week) : 0,
            'parties' => $parties,
        ];
    }

    /**
     * The registry records that the copy reached a side. A second record for the
     * same side corrects the first.
     *
     * @param  array{party: string, delivered_on: string, method: string, recipient_name?: string|null, note?: string|null}  $data
     */
    public function record(Decision $decision, CourtStaffMember $actor, array $data): DecisionCopy
    {
        $given = $this->givenOn($decision);
        if ($given === null) {
            throw ValidationException::withMessages(['delivered_on' => __('court::decision_copies.errors.not_published')]);
        }
        // A copy is the approved decision: nothing is handed out before the approval.
        if (! $decision->isApproved()) {
            throw ValidationException::withMessages(['delivered_on' => __('court::decision_copies.errors.not_approved')]);
        }
        if (! in_array($data['party'], DecisionCopy::PARTIES, true) || ! in_array($data['method'], DecisionCopy::STAFF_METHODS, true)) {
            throw ValidationException::withMessages(['party' => __('validation.in', ['attribute' => 'party'])]);
        }
        $delivered = Carbon::parse($data['delivered_on'])->toDateString();
        if ($delivered < $given) {
            throw ValidationException::withMessages(['delivered_on' => __('court::decision_copies.errors.before_decision')]);
        }
        if ($delivered > $this->today()) {
            throw ValidationException::withMessages(['delivered_on' => __('court::decision_copies.errors.in_future')]);
        }

        return DecisionCopy::query()->updateOrCreate(
            ['decision_id' => $decision->getKey(), 'party' => $data['party']],
            [
                'delivered_on' => $delivered,
                'method' => $data['method'],
                'recipient_name' => filled($data['recipient_name'] ?? null) ? trim((string) $data['recipient_name']) : null,
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'recorded_by_user_id' => $actor->getKey(),
            ],
        );
    }

    /**
     * A party took the decision in the portal: that is the day the copy reached
     * them, unless the registry already recorded an earlier one.
     */
    public function tookInPortal(Decision $decision, string $party, ?string $recipientName): void
    {
        if (! in_array($party, DecisionCopy::PARTIES, true) || ! $decision->isDownloadableByParties()) {
            return;
        }
        if ($decision->copies()->where('party', $party)->exists()) {
            return;
        }

        DecisionCopy::query()->create([
            'decision_id' => $decision->getKey(),
            'party' => $party,
            'delivered_on' => $this->today(),
            'method' => 'system',
            'recipient_name' => filled($recipientName) ? mb_substr(trim((string) $recipientName), 0, 191) : null,
        ]);
    }

    /**
     * The register's short answer for many decisions at once.
     *
     * @param  Collection<int, Decision>  $decisions  with `copies` loaded
     * @return array<int, array{state: string, due_on: ?string, working_days_late: int}>
     */
    public function states(Collection $decisions): array
    {
        $states = [];
        foreach ($decisions as $decision) {
            $summary = $this->summary($decision);
            $states[(int) $decision->getKey()] = ['state' => $summary['state'], 'due_on' => $summary['due_on'], 'working_days_late' => $summary['working_days_late']];
        }

        return $states;
    }

    /** Published decisions whose copy has not reached both sides and whose last day has passed. */
    public function overdueCount(): int
    {
        return Decision::query()->where('status', 'published')
            ->has('copies', '<', count(DecisionCopy::PARTIES))
            ->with('copies')
            ->get(['id', 'status', 'decision_date', 'approved_at', 'updated_at'])
            ->filter(fn (Decision $decision): bool => $this->summary($decision)['state'] === 'overdue')
            ->count();
    }

    private function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }
}
