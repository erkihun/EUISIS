<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use App\Enums\OrganizationStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\HrAudit\Application\Services\EngagementService;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\HrAuditPresenter;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementCheck;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditPlan;
use Modules\HrAudit\Domain\Models\HrAuditSample;

/**
 * The audits (ADR 0070): opened by the head of the audit unit for one
 * institution, carried out by a team of the unit's auditors, reported to the
 * institution and closed when every finding is settled. Only the audit side
 * opens these pages; an institution sees its findings, never the audit's
 * working papers.
 */
class EngagementController extends HrAuditController
{
    /** The steps that have a page of their own. */
    private const ACTIONS = ['team', 'start', 'report', 'close', 'cancel'];

    public function __construct(HrAuditAccess $access, HrAuditPresenter $presenter, private readonly EngagementService $engagements)
    {
        parent::__construct($access, $presenter);
    }

    public function index(Request $request): Response
    {
        $user = $this->auditSide($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(HrAuditStatus::ENGAGEMENT_STATUSES)],
            'type' => ['nullable', Rule::in(HrAuditStatus::ENGAGEMENT_TYPES)],
            'organization' => ['nullable', 'uuid'],
            'mine' => ['nullable', 'boolean'],
        ]);
        $query = HrAuditEngagement::query()
            ->with(['organization:id,name_en,name_am', 'members.user:id,name'])
            ->withCount([
                'findings as findings_total',
                'findings as findings_open' => fn (Builder $q) => $q->whereIn('status', [HrAuditStatus::FINDING_DRAFT, ...HrAuditStatus::FINDING_OPEN]),
            ])
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['organization'] ?? null, fn (Builder $q, string $id) => $q->where('organization_id', $id))
            ->when($request->boolean('mine'), fn (Builder $q) => $q->whereHas('members', fn (Builder $m) => $m->where('user_id', $user->id)))
            ->when(trim((string) ($filters['q'] ?? '')) !== '', function (Builder $q) use ($filters): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $filters['q'])).'%';
                $q->where(fn (Builder $w) => $w->where('number', ci_like_operator(), $like)->orWhere('title', ci_like_operator(), $like));
            })
            ->orderByDesc('created_at')->orderByDesc('number');

        return Inertia::render('modules/hr-audit/Engagements', [
            'hrAuditCan' => $this->powers($user),
            'hrAuditFilters' => ['q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? '', 'type' => $filters['type'] ?? '', 'organization' => $filters['organization'] ?? '', 'mine' => $request->boolean('mine')],
            'hrAuditOrganizations' => $this->organizations(),
            'hrAuditEngagements' => $query->paginate(25)->withQueryString()->through(fn (HrAuditEngagement $e): array => $this->presenter->engagementRow($e)),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->manager($request);

        return Inertia::render('modules/hr-audit/EngagementForm', [
            'hrAuditEngagement' => null,
            'hrAuditOrganizations' => $this->organizations(),
            'hrAuditPlans' => $this->approvedPlans(),
            'hrAuditAreas' => HrAuditStatus::AREAS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->manager($request);
        $engagement = $this->engagements->open($user, $this->validated($request));

        return redirect()->route('hr-audit.engagements.action', [$engagement->id, 'team'])->with('success', __('hr_audit::messages.flash.engagement_opened', ['number' => $engagement->number]));
    }

    public function show(Request $request, HrAuditEngagement $engagement): Response
    {
        $user = $this->auditSide($request);
        $today = $this->today();

        return Inertia::render('modules/hr-audit/EngagementShow', [
            'hrAuditCan' => $this->powers($user),
            'hrAuditEngagement' => $this->presenter->engagement($engagement, $user),
            'hrAuditChecks' => $engagement->checks()->with('checker:id,name')->withCount('findings')->orderBy('sort_order')->orderBy('code')->get()
                ->map(fn (HrAuditEngagementCheck $check): array => $this->presenter->check($check))->all(),
            'hrAuditSamples' => $engagement->samples()->with('reviewer:id,name')->orderBy('employee_number')->get()
                ->map(fn (HrAuditSample $sample): array => $this->presenter->sample($sample))->all(),
            'hrAuditFindings' => $engagement->findings()->with(['organization:id,name_en,name_am', 'engagement:id,number'])->orderBy('number')->get()
                ->map(fn (HrAuditFinding $finding): array => $this->presenter->findingRow($finding, $today))->all(),
            'hrAuditSampleLimits' => ['draw_max' => EngagementService::SAMPLE_DRAW_MAX, 'total_max' => EngagementService::SAMPLE_TOTAL_MAX],
        ]);
    }

    public function edit(Request $request, HrAuditEngagement $engagement): Response
    {
        $this->manager($request);
        abort_unless($engagement->isPlanned(), 403);

        return Inertia::render('modules/hr-audit/EngagementForm', [
            'hrAuditEngagement' => [
                ...$this->presenter->engagementRow($engagement->loadMissing('organization:id,name_en,name_am')),
                'plan_id' => $engagement->plan_id === null ? null : (string) $engagement->plan_id,
                'special_reason' => $engagement->special_reason,
            ],
            'hrAuditOrganizations' => $this->organizations(),
            'hrAuditPlans' => $this->approvedPlans(),
            'hrAuditAreas' => HrAuditStatus::AREAS,
        ]);
    }

    public function update(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->manager($request);
        $this->engagements->change($user, $engagement, $this->validated($request));

        return redirect()->route('hr-audit.engagements.show', $engagement->id)->with('success', __('hr_audit::messages.flash.engagement_saved'));
    }

    /** The page of one step: the team, the start, the report, the closing, the cancelling. */
    public function action(Request $request, HrAuditEngagement $engagement, string $action): Response
    {
        $user = $this->auditSide($request);
        abort_unless(in_array($action, self::ACTIONS, true), 404);
        $shown = $this->presenter->engagement($engagement, $user);
        $allowed = match ($action) {
            'team' => $shown['can']['team'], 'start' => $shown['can']['start'], 'report' => $shown['can']['report'],
            'close' => $shown['can']['close'], default => $shown['can']['cancel'],
        };
        abort_unless($allowed, 403);
        $settings = $this->access->settings();

        return Inertia::render('modules/hr-audit/EngagementAction', [
            'hrAuditAction' => $action,
            'hrAuditEngagement' => $shown,
            'hrAuditStaff' => $action === 'team'
                ? $this->access->auditStaffUsers()->orderBy('users.name')->limit(300)->get(['users.id', 'users.name'])
                    ->filter(fn (User $staff): bool => $staff->can('hr_audit.conduct'))
                    ->map(fn (User $staff): array => ['id' => (int) $staff->id, 'name' => (string) $staff->name])->values()->all()
                : [],
            'hrAuditReadiness' => $action === 'report' ? [
                'checks_pending' => $engagement->checks()->where('result', HrAuditStatus::CHECK_PENDING)->count(),
                'samples_pending' => $engagement->samples()->where('outcome', HrAuditStatus::SAMPLE_PENDING)->count(),
                'drafts' => $engagement->findings()->where('status', HrAuditStatus::FINDING_DRAFT)->count(),
                'default_due_on' => now('Africa/Addis_Ababa')->addDays($settings->response_days)->toDateString(),
            ] : ($action === 'close' ? [
                'findings_open' => $engagement->findings()->whereIn('status', [HrAuditStatus::FINDING_DRAFT, ...HrAuditStatus::FINDING_OPEN])->count(),
            ] : null),
            'hrAuditToday' => $this->today(),
        ]);
    }

    public function team(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->manager($request);
        $data = $request->validate([
            'members' => ['required', 'array', 'min:1', 'max:20'],
            'members.*' => ['integer', 'distinct'],
            'lead_id' => ['required', 'integer'],
        ], [], $this->attributes());
        $this->engagements->setTeam($user, $engagement, array_map('intval', $data['members']), (int) $data['lead_id']);

        return redirect()->route('hr-audit.engagements.show', $engagement->id)->with('success', __('hr_audit::messages.flash.team_saved'));
    }

    public function start(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate([
            'notice_reference' => ['required', 'string', 'max:100'],
            'notified_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
        ], [], $this->attributes());
        $this->engagements->start($user, $engagement, $data);

        return redirect()->route('hr-audit.engagements.show', $engagement->id)->with('success', __('hr_audit::messages.flash.engagement_started'));
    }

    public function report(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate([
            'summary' => ['required', 'string', 'max:10000'],
            'response_due_on' => ['required', 'date_format:Y-m-d'],
        ], [], $this->attributes());
        $this->engagements->report($user, $engagement, $data);

        return redirect()->route('hr-audit.engagements.show', $engagement->id)->with('success', __('hr_audit::messages.flash.engagement_reported'));
    }

    public function close(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->manager($request);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']], [], $this->attributes());
        $this->engagements->close($user, $engagement, $data['note'] ?? null);

        return redirect()->route('hr-audit.engagements.show', $engagement->id)->with('success', __('hr_audit::messages.flash.engagement_closed'));
    }

    public function cancel(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->manager($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:5000']], [], $this->attributes());
        $this->engagements->cancel($user, $engagement, $data['reason']);

        return redirect()->route('hr-audit.engagements.show', $engagement->id)->with('success', __('hr_audit::messages.flash.engagement_cancelled'));
    }

    /** The audit report as a page to print: the summary, the checklist and the findings as issued. */
    public function printable(Request $request, HrAuditEngagement $engagement): Response
    {
        $user = $this->auditSide($request);
        abort_unless($engagement->reported_at !== null, 404);
        $today = $this->today();

        return Inertia::render('modules/hr-audit/Report', [
            'hrAuditEngagement' => $this->presenter->engagement($engagement, $user),
            'hrAuditUnit' => [
                'organization' => $this->presenter->organization($this->access->settings()->auditOrganization),
                'unit' => $this->presenter->unit($this->access->settings()->auditUnit),
            ],
            'hrAuditChecks' => $engagement->checks()->orderBy('sort_order')->orderBy('code')->get()
                ->map(fn (HrAuditEngagementCheck $check): array => $this->presenter->check($check))->all(),
            'hrAuditFindings' => $engagement->findings()->whereNotIn('status', [HrAuditStatus::FINDING_DRAFT])->orderBy('number')->get()
                ->map(fn (HrAuditFinding $finding): array => [
                    ...$this->presenter->findingRow($finding, $today),
                    'condition' => $finding->condition, 'criteria' => $finding->criteria, 'cause' => $finding->cause,
                    'effect' => $finding->effect, 'recommendation' => $finding->recommendation,
                ])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'plan_id' => ['nullable', 'uuid'],
            'organization_id' => ['required', 'uuid'],
            'type' => ['required', Rule::in(HrAuditStatus::ENGAGEMENT_TYPES)],
            'title' => ['required', 'string', 'max:200'],
            'areas' => ['required', 'array', 'min:1'],
            'areas.*' => ['string', Rule::in(HrAuditStatus::AREAS)],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d'],
            'planned_start' => ['required', 'date_format:Y-m-d'],
            'planned_end' => ['required', 'date_format:Y-m-d'],
            'special_reason' => ['nullable', 'string', 'max:5000'],
        ], [], $this->attributes());
    }

    /** @return array<int, array{id: string, name_en: ?string, name_am: ?string}> */
    private function organizations(): array
    {
        return Organization::query()->where('status', OrganizationStatus::Active->value)->whereNull('merged_into_id')
            ->orderBy('name_en')->get(['id', 'name_en', 'name_am'])
            ->map(fn (Organization $organization): array => $this->presenter->organization($organization))->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function approvedPlans(): array
    {
        return HrAuditPlan::query()->where('status', HrAuditStatus::PLAN_APPROVED)->orderByDesc('fiscal_year')->limit(20)->get()
            ->map(fn (HrAuditPlan $plan): array => ['id' => (string) $plan->id, 'fiscal_year' => $plan->fiscal_year, 'title' => $plan->title])->all();
    }
}
