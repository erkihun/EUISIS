<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Application\Services\TrainingAccess;
use Modules\Training\Application\Services\TrainingCalendar;
use Modules\Training\Application\Services\TrainingParticipation;
use Modules\Training\Application\Services\TrainingPlan;
use Modules\Training\Application\Services\TrainingPresenter;
use Modules\Training\Domain\Models\TrainingEvaluation;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingSession;

/**
 * Training > Trainings: the sessions of the plan (ADR 0069 §6–§7). The
 * training unit schedules, confirms and records results; an institution's HR
 * officer sees the sessions and puts the institution's employees forward,
 * and sees only the participants of the institutions in their scope.
 */
class SessionController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingPlan $plan,
        private readonly TrainingParticipation $participation,
        private readonly TrainingPresenter $presenter,
        private readonly TrainingCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->access->canSeeSessions($user), 403);
        $statuses = [TrainingSession::STATUS_SCHEDULED, TrainingSession::STATUS_COMPLETED, TrainingSession::STATUS_CANCELLED];
        $status = in_array($request->query('status'), $statuses, true) ? (string) $request->query('status') : '';
        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';
        $visible = $this->visibleOrganizations($request);

        $sessions = TrainingSession::query()->with('program:id,title,category,budget_year')
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($search !== '', fn (Builder $q) => $q->whereHas('program', fn (Builder $p) => $p->whereLike('title', '%'.addcslashes($search, '%_\\').'%', caseSensitive: false)))
            ->withCount([
                'participants as nominated_count' => fn (Builder $q) => $this->within($q, $visible)->where('status', TrainingParticipant::STATUS_NOMINATED),
                'participants as confirmed_count' => fn (Builder $q) => $this->within($q, $visible)->where('status', TrainingParticipant::STATUS_CONFIRMED),
                'participants as completed_count' => fn (Builder $q) => $this->within($q, $visible)->where('status', TrainingParticipant::STATUS_COMPLETED),
            ])
            ->orderByRaw("case status when 'scheduled' then 0 when 'completed' then 1 else 2 end")->orderByDesc('starts_on')->orderBy('id')
            ->paginate(25)->withQueryString();

        return Inertia::render('modules/training/Sessions', [
            'trainingSessions' => $sessions->through(fn (TrainingSession $session): array => $this->presenter->session($session)),
            'trainingFilters' => ['status' => $status, 'search' => $search],
            'trainingCanManage' => $this->access->canManage($user),
        ]);
    }

    public function create(Request $request, TrainingProgram $program): Response
    {
        abort_unless($this->access->canManage($request->user()) && $program->isPlanned(), 403);

        return Inertia::render('modules/training/SessionForm', [
            'trainingProgram' => $this->presenter->program($program),
            'trainingSession' => null,
            'trainingToday' => $this->calendar->today(),
        ]);
    }

    public function store(Request $request, TrainingProgram $program): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $session = $this->plan->saveSession(null, $program, $this->validated($request), $request->user(), $request);

        return redirect()->route('training.sessions.show', $session)->with('success', __('training::messages.flash.session_saved'));
    }

    public function show(Request $request, TrainingSession $session): Response
    {
        $user = $request->user();
        abort_unless($this->access->canSeeSessions($user), 403);
        $manages = $this->access->canManage($user);
        $visible = $this->visibleOrganizations($request);
        $session->loadMissing('program');

        $participants = $this->within($session->participants()->getQuery(), $visible)
            ->with(['employee:id,employee_number,full_name,name_en,gender', 'organization:id,name_en,name_am'])
            ->orderByRaw("case status when 'nominated' then 0 else 1 end")->orderBy('created_at')->orderBy('id')->get();
        $confirmed = $session->participants()->whereIn('status', [TrainingParticipant::STATUS_CONFIRMED, ...TrainingParticipant::OUTCOMES])->count();

        return Inertia::render('modules/training/SessionShow', [
            'trainingSession' => [...$this->presenter->session($session), 'taken' => $confirmed],
            'trainingParticipants' => $participants->map(fn (TrainingParticipant $participant): array => [
                ...$this->presenter->participant($participant),
                // The unit removes anyone; an officer only a nominee of their own institution who is not yet confirmed.
                'can_remove' => $session->isScheduled() && ($manages || $participant->status === TrainingParticipant::STATUS_NOMINATED),
            ])->all(),
            'trainingEvaluations' => $manages ? $this->evaluations($session) : null,
            'trainingCanManage' => $manages,
            'trainingCanNominate' => $manages || $user->can('training.needs.manage'),
        ]);
    }

    public function edit(Request $request, TrainingSession $session): Response
    {
        abort_unless($this->access->canManage($request->user()) && $session->isScheduled(), 403);
        $session->loadMissing('program');

        return Inertia::render('modules/training/SessionForm', [
            'trainingProgram' => $this->presenter->program($session->program),
            'trainingSession' => $this->presenter->session($session),
            'trainingToday' => $this->calendar->today(),
        ]);
    }

    public function update(Request $request, TrainingSession $session): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $this->plan->saveSession($session, $session->program, $this->validated($request), $request->user(), $request);

        return redirect()->route('training.sessions.show', $session)->with('success', __('training::messages.flash.session_saved'));
    }

    public function cancel(Request $request, TrainingSession $session): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => __('training::messages.fields.reason')]);
        $this->plan->cancelSession($session, $data['reason'], $request->user(), $request);

        return back()->with('success', __('training::messages.flash.session_cancelled'));
    }

    /** Records how the session ended for every confirmed participant and closes it. */
    public function complete(Request $request, TrainingSession $session): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $data = $request->validate([
            'results' => ['required', 'array', 'min:1', 'max:2000'],
            'results.*.outcome' => ['required', Rule::in(TrainingParticipant::OUTCOMES)],
            'results.*.days_attended' => ['nullable', 'integer', 'min:0', 'max:366'],
        ], [], ['results' => __('training::messages.fields.results'), 'results.*.outcome' => __('training::messages.fields.outcome'), 'results.*.days_attended' => __('training::messages.fields.days_attended')]);

        $this->participation->complete($session, $data['results'], $request->user(), $request);

        return back()->with('success', __('training::messages.flash.session_completed'));
    }

    public function nominate(Request $request, TrainingSession $session): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['employee_id' => ['required', 'uuid']], [], ['employee_id' => __('training::messages.fields.employee')]);
        $employee = Employee::query()->with('currentAssignment')->findOrFail($data['employee_id']);
        $manages = $this->access->canManage($user);
        abort_unless($manages || $this->access->canManageNeedsOf($user, $employee->currentAssignment?->organization_id), 403);

        $this->participation->nominate($session, $employee, $user, confirm: $manages, request: $request);

        return back()->with('success', __($manages ? 'training::messages.flash.participant_confirmed' : 'training::messages.flash.participant_nominated'));
    }

    public function confirm(Request $request, TrainingParticipant $participant): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $this->participation->confirm($participant, $request->user(), $request);

        return back()->with('success', __('training::messages.flash.participant_confirmed'));
    }

    public function remove(Request $request, TrainingParticipant $participant): RedirectResponse
    {
        $user = $request->user();
        $own = $participant->status === TrainingParticipant::STATUS_NOMINATED && $this->access->canManageNeedsOf($user, $participant->organization_id);
        abort_unless($this->access->canManage($user) || $own, 403);
        $this->participation->remove($participant, $user, $request);

        return back()->with('success', __('training::messages.flash.participant_removed'));
    }

    /** @return array{starts_on: string, ends_on: string, venue: string, trainer?: string|null, capacity: int, notes?: string|null} */
    private function validated(Request $request): array
    {
        /** @var array{starts_on: string, ends_on: string, venue: string, trainer?: string|null, capacity: int, notes?: string|null} $data */
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'venue' => ['required', 'string', 'max:255'],
            'trainer' => ['nullable', 'string', 'max:255'],
            'capacity' => ['required', 'integer', 'between:1,5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'starts_on' => __('training::messages.fields.starts_on'),
            'ends_on' => __('training::messages.fields.ends_on'),
            'venue' => __('training::messages.fields.venue'),
            'trainer' => __('training::messages.fields.trainer'),
            'capacity' => __('training::messages.fields.capacity'),
            'notes' => __('training::messages.fields.notes'),
        ]);

        return [...$data, 'capacity' => (int) $data['capacity']];
    }

    /** The institutions whose participants the viewer sees; null means all of them (the training unit). @return list<string>|null */
    private function visibleOrganizations(Request $request): ?array
    {
        $user = $request->user();

        return $this->access->canManage($user) ? null : $this->access->organizationsFor($user, 'training.needs.manage');
    }

    /**
     * @param  Builder<TrainingParticipant>  $query
     * @param  list<string>|null  $organizationIds
     * @return Builder<TrainingParticipant>
     */
    private function within(Builder $query, ?array $organizationIds): Builder
    {
        return $organizationIds === null ? $query : $query->whereIn('organization_id', $organizationIds);
    }

    /** The average marks and the comments of a finished session, without names. @return array<string, mixed>|null */
    private function evaluations(TrainingSession $session): ?array
    {
        $evaluations = TrainingEvaluation::query()->whereIn('participant_id', $session->participants()->select('id'))->get();
        if ($evaluations->isEmpty()) {
            return null;
        }

        return [
            'count' => $evaluations->count(),
            'averages' => collect(TrainingEvaluation::RATINGS)->mapWithKeys(fn (string $field): array => [$field => round((float) $evaluations->avg($field), 1)])->all(),
            'comments' => $evaluations->pluck('comment')->filter()->values()->all(),
        ];
    }
}
