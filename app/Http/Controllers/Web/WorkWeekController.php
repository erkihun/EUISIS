<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\WorkDayKind;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\WorkWeekAssignment;
use App\Models\WorkWeekSchedule;
use App\Services\Calendar\WorkWeekAssignmentService;
use App\Services\Calendar\WorkWeekResolver;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\SystemSettings\SystemSettingsPageNav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organization Structure → Work Weeks (ADR 0046): the city-wide list of work
 * week schedules, and which institutions, units and employees have which
 * week from which date.
 */
class WorkWeekController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeService $scope,
        private readonly WorkWeekResolver $resolver,
        private readonly WorkWeekAssignmentService $assignments,
        private readonly WriteAuditLogAction $audit,
    ) {
        // Drawn inside the System Settings frame (ADR 0048): the frame's list of tabs, resolved when the page is sent.
        Inertia::share('settingsShell', fn (): array => app(SystemSettingsPageNav::class)->shellProps(request()->user()));
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('work_weeks.view'), 403);

        $organizationId = $request->string('organization_id')->toString() ?: null;
        $subjectType = in_array($request->string('subject_type')->toString(), WorkWeekAssignment::SUBJECTS, true) ? $request->string('subject_type')->toString() : null;
        $showEnded = $request->boolean('show_ended');
        $today = now('Africa/Addis_Ababa')->toDateString();

        $query = WorkWeekAssignment::query()->with('schedule');
        $this->scope->applyOrganizationScope($query, $user);
        $query->when($organizationId, fn (Builder $q) => $q->where('organization_id', $organizationId))
            ->when($subjectType, fn (Builder $q) => $q->where('subject_type', $subjectType))
            ->when(! $showEnded, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today)))
            ->orderBy('organization_id')->orderByDesc('effective_from');

        $page = $query->paginate(30)->withQueryString();
        $names = $this->subjectNames(collect($page->items()));
        $canAssign = $user->can('work_weeks.assign');

        $rows = collect($page->items())->map(fn (WorkWeekAssignment $a): array => [
            'id' => $a->id,
            'subject_type' => $a->subject_type,
            'subject' => $names[$a->subject_type.':'.$a->subject_id] ?? ['name_en' => '—', 'name_am' => null, 'detail' => null],
            'organization' => $names['organization:'.$a->organization_id] ?? null,
            'schedule' => $this->scheduleSummary($a->schedule),
            'effective_from' => $a->effective_from->toDateString(),
            'effective_to' => $a->effective_to?->toDateString(),
            'is_current' => $a->coversDate($today),
            'can_end' => $canAssign && ($a->effective_to === null || $a->effective_to->toDateString() >= $today),
        ])->all();

        return Inertia::render('WorkWeeks/Index', [
            'workWeekSchedules' => WorkWeekSchedule::query()->withCount('assignments')->orderByDesc('is_default')->orderBy('name_en')->get()
                ->map(fn (WorkWeekSchedule $s): array => $this->scheduleSummary($s) + [
                    'is_active' => $s->is_active,
                    'assignments_count' => $s->assignments_count,
                ])->all(),
            'workWeekAssignments' => $rows,
            'workWeekMeta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
            'workWeekOrganizations' => $this->organizationOptions($user),
            'workWeekFilters' => ['organization_id' => $organizationId, 'subject_type' => $subjectType, 'show_ended' => $showEnded],
            'workWeekCan' => ['manage' => $user->can('work_weeks.manage'), 'assign' => $canAssign],
        ]);
    }

    public function createSchedule(Request $request): Response
    {
        abort_unless($request->user()->can('work_weeks.manage'), 403);

        return Inertia::render('WorkWeeks/ScheduleForm', [
            'workWeekSchedule' => null,
            'workWeekDaysLocked' => false,
            'workWeekSuggestedHours' => (array) config('civil_service.suggested_hours', []),
        ]);
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('work_weeks.manage'), 403);
        $data = $this->validateSchedule($request, null);

        $schedule = DB::transaction(function () use ($data, $request): WorkWeekSchedule {
            if ($data['is_default']) {
                WorkWeekSchedule::query()->update(['is_default' => false]);
            }
            if ($data['counts_statutory_deadlines']) {
                WorkWeekSchedule::query()->update(['counts_statutory_deadlines' => false]);
            }

            return WorkWeekSchedule::query()->create([...$data, 'created_by' => $request->user()->id]);
        });
        $this->audit->execute(AuditEventType::WorkWeekScheduleCreated, $request->user(), $schedule, null,
            newValues: ['code' => $schedule->code, 'days' => $schedule->days, 'hours' => $schedule->hours, 'is_default' => $schedule->is_default, 'counts_statutory_deadlines' => $schedule->counts_statutory_deadlines]);
        $this->resolver->forget();

        return to_route('work-weeks.index')->with('success', __('work-weeks.schedule_saved'));
    }

    public function editSchedule(Request $request, WorkWeekSchedule $workWeekSchedule): Response
    {
        abort_unless($request->user()->can('work_weeks.manage'), 403);

        return Inertia::render('WorkWeeks/ScheduleForm', [
            'workWeekSchedule' => $this->scheduleSummary($workWeekSchedule) + ['is_active' => $workWeekSchedule->is_active],
            'workWeekDaysLocked' => $this->daysLocked($workWeekSchedule),
            'workWeekSuggestedHours' => (array) config('civil_service.suggested_hours', []),
        ]);
    }

    public function updateSchedule(Request $request, WorkWeekSchedule $workWeekSchedule): RedirectResponse
    {
        abort_unless($request->user()->can('work_weeks.manage'), 403);
        $data = $this->validateSchedule($request, $workWeekSchedule);

        if ($this->daysLocked($workWeekSchedule) && $data['days'] !== WorkWeekSchedule::normalizeDays($workWeekSchedule->days)) {
            throw ValidationException::withMessages(['days' => __('work-weeks.days_locked')]);
        }
        if ($workWeekSchedule->is_default && ! $data['is_default']) {
            throw ValidationException::withMessages(['is_default' => __('work-weeks.default_required')]);
        }
        if (($data['is_default'] || $workWeekSchedule->is_default) && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => __('work-weeks.default_must_be_active')]);
        }

        $snapshot = static fn (WorkWeekSchedule $s): array => [
            'name_en' => $s->name_en, 'days' => $s->days, 'hours' => $s->hours, 'is_default' => $s->is_default,
            'counts_statutory_deadlines' => $s->counts_statutory_deadlines, 'is_active' => $s->is_active,
        ];
        $old = $snapshot($workWeekSchedule);
        DB::transaction(function () use ($data, $workWeekSchedule, $request): void {
            if ($data['is_default'] && ! $workWeekSchedule->is_default) {
                WorkWeekSchedule::query()->whereKeyNot($workWeekSchedule->id)->update(['is_default' => false]);
            }
            if ($data['counts_statutory_deadlines'] && ! $workWeekSchedule->counts_statutory_deadlines) {
                WorkWeekSchedule::query()->whereKeyNot($workWeekSchedule->id)->update(['counts_statutory_deadlines' => false]);
            }
            $workWeekSchedule->update([...$data, 'updated_by' => $request->user()->id]);
        });
        $this->audit->execute(AuditEventType::WorkWeekScheduleUpdated, $request->user(), $workWeekSchedule, null, oldValues: $old, newValues: $snapshot($workWeekSchedule));
        $this->resolver->forget();

        return to_route('work-weeks.index')->with('success', __('work-weeks.schedule_saved'));
    }

    public function createAssignment(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('work_weeks.assign'), 403);

        return Inertia::render('WorkWeeks/AssignmentForm', [
            'workWeekOrganizations' => $this->organizationOptions($user),
            'workWeekSchedules' => WorkWeekSchedule::query()->active()->orderByDesc('is_default')->orderBy('name_en')->get()
                ->map(fn (WorkWeekSchedule $s): array => $this->scheduleSummary($s))->all(),
            'workWeekPreset' => [
                'organization_id' => $request->string('organization_id')->toString() ?: null,
                'subject_type' => in_array($request->string('subject_type')->toString(), WorkWeekAssignment::SUBJECTS, true) ? $request->string('subject_type')->toString() : WorkWeekAssignment::SUBJECT_ORGANIZATION,
            ],
            'workWeekToday' => now('Africa/Addis_Ababa')->toDateString(),
        ]);
    }

    /** Units and (searched) employees of one institution, for the assignment form. */
    public function lookup(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('work_weeks.assign'), 403);
        $organizationId = $request->string('organization_id')->toString();
        abort_unless($organizationId !== '' && $this->scope->canAccessOrganization($user, $organizationId), 403);
        $search = trim($request->string('search')->toString());
        $today = now('Africa/Addis_Ababa')->toDateString();

        $units = OrganizationUnit::query()->where('organization_id', $organizationId)
            ->orderBy('name_en')->get(['id', 'name_en', 'name_am', 'parent_unit_id'])
            ->map(fn (OrganizationUnit $u): array => ['id' => (string) $u->id, 'name_en' => $u->name_en, 'name_am' => $u->name_am, 'schedule' => $this->resolver->resolve($today, unitId: (string) $u->id, organizationId: $organizationId)['schedule']->displayName()])
            ->all();

        $employees = [];
        if (mb_strlen($search) >= 2) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
            $employees = Employee::query()
                ->whereIn('current_assignment_id', EmployeeAssignment::query()->select('id')->where('organization_id', $organizationId))
                ->where(fn (Builder $q) => $q->where('full_name', ci_like_operator(), $like)->orWhere('name_en', ci_like_operator(), $like)->orWhere('employee_number', ci_like_operator(), $like))
                ->orderBy('full_name')->limit(20)->get(['id', 'full_name', 'name_en', 'employee_number', 'metadata'])
                ->map(fn (Employee $e): array => ['id' => (string) $e->id, 'name_en' => $e->name_en ?: $e->full_name, 'name_am' => $e->fullNameAm(), 'employee_number' => $e->employee_number])
                ->all();
        }

        return response()->json(['units' => $units, 'employees' => $employees]);
    }

    public function storeAssignment(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('work_weeks.assign'), 403);
        $data = $request->validate([
            'subject_type' => ['required', Rule::in(WorkWeekAssignment::SUBJECTS)],
            'subject_id' => ['required', 'uuid'],
            'work_week_schedule_id' => ['required', 'integer'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $organizationId = $this->assignments->organizationOf($data['subject_type'], $data['subject_id']);
        abort_unless($organizationId !== null && $this->scope->canAccessOrganization($user, $organizationId), 403);

        $this->assignments->assign($data, $user);

        return to_route('work-weeks.index', ['organization_id' => $organizationId])->with('success', __('work-weeks.assigned'));
    }

    public function endAssignment(Request $request, WorkWeekAssignment $workWeekAssignment): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('work_weeks.assign') && $this->scope->canAccessOrganization($user, $workWeekAssignment->organization_id), 403);
        $data = $request->validate(['effective_to' => ['required', 'date_format:Y-m-d']]);

        $this->assignments->end($workWeekAssignment, $data['effective_to'], $user);

        return back()->with('success', __('work-weeks.ended'));
    }

    /** @return array<string, mixed> */
    private function validateSchedule(Request $request, ?WorkWeekSchedule $schedule): array
    {
        $kinds = array_column(WorkDayKind::cases(), 'value');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique('work_week_schedules', 'code')->ignore($schedule?->id)],
            'name_en' => ['required', 'string', 'max:120'],
            'name_am' => ['nullable', 'string', 'max:120'],
            'days' => ['required', 'array'],
            'days.*' => ['required', Rule::in($kinds)],
            'hours' => ['nullable', 'array'],
            'hours.*' => ['array', 'max:2'],
            'hours.*.*' => ['array', 'size:2'],
            'hours.*.*.*' => ['nullable', 'date_format:H:i'],
            'is_default' => ['boolean'],
            'counts_statutory_deadlines' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $days = WorkWeekSchedule::normalizeDays($data['days']);
        if (! collect($days)->contains(fn (string $kind): bool => $kind !== WorkDayKind::Rest->value)) {
            throw ValidationException::withMessages(['days' => __('work-weeks.needs_working_day')]);
        }

        return [
            'code' => $data['code'],
            'name_en' => trim($data['name_en']),
            'name_am' => filled($data['name_am'] ?? null) ? trim((string) $data['name_am']) : null,
            'days' => $days,
            'hours' => $this->validatedHours((array) ($data['hours'] ?? []), $days),
            'is_default' => (bool) ($data['is_default'] ?? false),
            'counts_statutory_deadlines' => (bool) ($data['counts_statutory_deadlines'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * Working hours as entered (ADR 0048): none at all, or for every
     * working day. Each period ends after it starts, the afternoon starts
     * no earlier than the morning ends, and a half day has one period.
     *
     * @param  array<int|string, mixed>  $hours
     * @param  array<string, string>  $days
     * @return array<string, list<array{0: string, 1: string}>>|null
     */
    private function validatedHours(array $hours, array $days): ?array
    {
        $normalized = WorkWeekSchedule::normalizeHours($hours, $days);
        if ($normalized === null) {
            return null;
        }

        foreach ($days as $day => $kind) {
            if ($kind === WorkDayKind::Rest->value) {
                continue;
            }
            $segments = $normalized[$day] ?? [];
            $key = "hours.{$day}";
            if ($segments === []) {
                throw ValidationException::withMessages([$key => __('work-weeks.hours_missing_day')]);
            }
            if ($kind === WorkDayKind::Half->value && count($segments) > 1) {
                throw ValidationException::withMessages([$key => __('work-weeks.hours_half_day_one_period')]);
            }
            $previousEnd = null;
            foreach ($segments as [$from, $to]) {
                if ($from === '' || $to === '' || $from >= $to) {
                    throw ValidationException::withMessages([$key => __('work-weeks.hours_end_after_start')]);
                }
                if ($previousEnd !== null && $from < $previousEnd) {
                    throw ValidationException::withMessages([$key => __('work-weeks.hours_overlap')]);
                }
                $previousEnd = $to;
            }
        }

        return $normalized;
    }

    /**
     * The days of a schedule that is or was in use are fixed: changing them
     * would recount days already counted. Make a new schedule instead.
     */
    private function daysLocked(WorkWeekSchedule $schedule): bool
    {
        return $schedule->is_default || $schedule->assignments()->exists();
    }

    /** @return array{id: ?int, code: string, name_en: string, name_am: ?string, days: array<string, string>, hours: ?array<string, list<array{0: string, 1: string}>>, weekly_minutes: ?int, is_default: bool, counts_statutory_deadlines: bool} */
    private function scheduleSummary(?WorkWeekSchedule $schedule): array
    {
        $schedule ??= $this->resolver->defaultSchedule();

        return [
            'id' => $schedule->id,
            'code' => (string) $schedule->code,
            'name_en' => (string) $schedule->name_en,
            'name_am' => $schedule->name_am,
            'days' => WorkWeekSchedule::normalizeDays((array) $schedule->days),
            'hours' => $schedule->hasHours() ? $schedule->hours : null,
            'weekly_minutes' => $schedule->weeklyMinutes(),
            'is_default' => (bool) $schedule->is_default,
            'counts_statutory_deadlines' => (bool) $schedule->counts_statutory_deadlines,
        ];
    }

    /** @return list<array{id: string, name_en: string, name_am: ?string, schedule: string}> */
    private function organizationOptions(User $user): array
    {
        $today = now('Africa/Addis_Ababa')->toDateString();
        $query = Organization::query()->orderBy('sort_order')->orderBy('name_en');
        $this->scope->applyOrganizationScope($query, $user, 'id');
        $organizations = $query->limit(2000)->get(['id', 'name_en', 'name_am']);
        $this->resolver->preload(organizationIds: $organizations->pluck('id')->map(fn ($id): string => (string) $id)->all());

        return $organizations->map(fn (Organization $o): array => [
            'id' => (string) $o->id,
            'name_en' => (string) $o->name_en,
            'name_am' => $o->name_am,
            'schedule' => $this->resolver->resolve($today, organizationId: (string) $o->id)['schedule']->displayName(),
        ])->all();
    }

    /**
     * Display names of the subjects (and their institutions) on one page.
     *
     * @param  Collection<int, WorkWeekAssignment>  $rows
     * @return array<string, array{name_en: string, name_am: ?string, detail: ?string}>
     */
    private function subjectNames($rows): array
    {
        $names = [];
        $orgIds = $rows->pluck('organization_id')->merge($rows->where('subject_type', WorkWeekAssignment::SUBJECT_ORGANIZATION)->pluck('subject_id'))->filter()->unique()->all();
        Organization::query()->withTrashed()->whereIn('id', $orgIds)->get(['id', 'name_en', 'name_am'])
            ->each(function (Organization $o) use (&$names): void {
                $names['organization:'.$o->id] = ['name_en' => (string) $o->name_en, 'name_am' => $o->name_am, 'detail' => null];
            });
        OrganizationUnit::query()->withTrashed()->whereIn('id', $rows->where('subject_type', WorkWeekAssignment::SUBJECT_UNIT)->pluck('subject_id')->all())
            ->get(['id', 'name_en', 'name_am'])
            ->each(function (OrganizationUnit $u) use (&$names): void {
                $names['organization_unit:'.$u->id] = ['name_en' => (string) $u->name_en, 'name_am' => $u->name_am, 'detail' => null];
            });
        Employee::query()->whereIn('id', $rows->where('subject_type', WorkWeekAssignment::SUBJECT_EMPLOYEE)->pluck('subject_id')->all())
            ->get(['id', 'full_name', 'name_en', 'employee_number', 'metadata'])
            ->each(function (Employee $e) use (&$names): void {
                $names['employee:'.$e->id] = ['name_en' => (string) ($e->name_en ?: $e->full_name), 'name_am' => $e->fullNameAm(), 'detail' => $e->employee_number];
            });

        return $names;
    }
}
