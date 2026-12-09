<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\HrAudit\Application\Services\FindingService;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\HrAuditPresenter;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditAttachment;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementCheck;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditObservation;
use Modules\HrAudit\Domain\Models\HrAuditSample;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The findings (ADR 0070), for both sides. The auditors write, issue, review
 * and confirm; the institution reads what was issued to it, answers and
 * reports its correction. What each reader sees and may do is decided by
 * HrAuditAccess on every request; a finding outside the reader's view is "not
 * found", never "forbidden".
 */
class FindingController extends HrAuditController
{
    /** The steps of a finding that have a page of their own. */
    private const ACTIONS = ['issue', 'respond', 'review', 'implement', 'verify', 'withdraw'];

    public function __construct(HrAuditAccess $access, HrAuditPresenter $presenter, private readonly FindingService $findings)
    {
        parent::__construct($access, $presenter);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->access->canListFindings($user), 403);
        $auditSide = $this->access->seesAuditWork($user);
        $today = $this->today();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($auditSide ? HrAuditStatus::FINDING_STATUSES : HrAuditStatus::FINDING_VISIBLE_TO_INSTITUTION)],
            'severity' => ['nullable', Rule::in(HrAuditStatus::SEVERITIES)],
            'area' => ['nullable', Rule::in(HrAuditStatus::AREAS)],
            'organization' => ['nullable', 'uuid'],
            'overdue' => ['nullable', 'boolean'],
            'repeat' => ['nullable', 'boolean'],
        ]);
        $query = $this->access->constrainFindings(HrAuditFinding::query(), $user)
            ->with(['organization:id,name_en,name_am', 'engagement:id,number'])
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('hr_audit_findings.status', $status))
            ->when($filters['severity'] ?? null, fn (Builder $q, string $severity) => $q->where('severity', $severity))
            ->when($filters['area'] ?? null, fn (Builder $q, string $area) => $q->where('area', $area))
            ->when($filters['organization'] ?? null, fn (Builder $q, string $id) => $q->where('hr_audit_findings.organization_id', $id))
            ->when($request->boolean('repeat'), fn (Builder $q) => $q->whereNotNull('repeat_of_id'))
            ->when($request->boolean('overdue'), fn (Builder $q) => $q->where(function (Builder $where) use ($today): void {
                $where->where(fn (Builder $late) => $late->where('hr_audit_findings.status', HrAuditStatus::FINDING_ISSUED)->where('response_due_on', '<', $today))
                    ->orWhere(fn (Builder $late) => $late->where('hr_audit_findings.status', HrAuditStatus::FINDING_ACTION)->where('action_due_on', '<', $today));
            }))
            ->when(trim((string) ($filters['q'] ?? '')) !== '', function (Builder $q) use ($filters): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $filters['q'])).'%';
                $q->where(fn (Builder $w) => $w->where('hr_audit_findings.number', ci_like_operator(), $like)->orWhere('hr_audit_findings.title', ci_like_operator(), $like));
            })
            ->orderByDesc('hr_audit_findings.created_at')->orderByDesc('hr_audit_findings.number');

        return Inertia::render('modules/hr-audit/Findings', [
            'hrAuditCan' => $this->powers($user),
            'hrAuditFilters' => [
                'q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? '', 'severity' => $filters['severity'] ?? '', 'area' => $filters['area'] ?? '',
                'organization' => $filters['organization'] ?? '', 'overdue' => $request->boolean('overdue'), 'repeat' => $request->boolean('repeat'),
            ],
            'hrAuditStatuses' => $auditSide ? HrAuditStatus::FINDING_STATUSES : HrAuditStatus::FINDING_VISIBLE_TO_INSTITUTION,
            'hrAuditAreas' => HrAuditStatus::AREAS,
            'hrAuditOrganizations' => $this->organizationsFor($user),
            'hrAuditFindings' => $query->paginate(25)->withQueryString()->through(fn (HrAuditFinding $finding): array => $this->presenter->findingRow($finding, $today)),
        ]);
    }

    public function create(Request $request, HrAuditEngagement $engagement): Response
    {
        $user = $this->auditSide($request);
        abort_unless($this->access->canWorkOn($user, $engagement) && $engagement->isRunning(), 403);
        $observation = $this->observationFor($request, $engagement);
        $check = Str::isUuid((string) $request->query('check'))
            ? HrAuditEngagementCheck::query()->whereKey($request->query('check'))->where('engagement_id', $engagement->id)->first() : null;
        $employeeId = Str::isUuid((string) $request->query('employee')) ? (string) $request->query('employee') : null;

        return Inertia::render('modules/hr-audit/FindingForm', [
            'hrAuditEngagement' => $this->presenter->engagementRow($engagement->loadMissing('organization:id,name_en,name_am')),
            'hrAuditFinding' => null,
            'hrAuditPreset' => [
                'observation' => $observation === null ? null : $this->presenter->observation($observation->loadMissing(['organization:id,name_en,name_am', 'employee', 'finding:id,number', 'decider:id,name'])),
                'check_id' => $check === null ? null : (string) $check->id,
                'area' => $observation?->area ?? $check?->area,
                'severity' => $observation?->severity,
                'employee_id' => $observation?->employee_id === null ? $employeeId : (string) $observation->employee_id,
            ],
            ...$this->formLists($engagement, $observation?->employee_id === null ? $employeeId : (string) $observation->employee_id),
        ]);
    }

    public function store(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $this->validated($request);
        $observation = $this->observationFor($request, $engagement, (string) $request->input('observation_id'));
        if ($observation !== null) {
            // What the check noticed is where the finding comes from, and whom it is about.
            $data['source_code'] = $observation->rule_code;
            $data['check_id'] = null;
            $data['employee_id'] = $observation->employee_id === null ? ($data['employee_id'] ?? null) : (string) $observation->employee_id;
        } else {
            unset($data['source_code']);
        }
        $finding = $this->findings->draft($user, $engagement, $data, $request->file('files', []), $observation);

        return redirect()->route('hr-audit.findings.show', $finding->id)->with('success', __('hr_audit::messages.flash.finding_drafted', ['number' => $finding->number]));
    }

    public function show(Request $request, HrAuditFinding $finding): Response
    {
        $user = $request->user();
        abort_unless($this->access->canViewFinding($user, $finding), 404);

        return Inertia::render('modules/hr-audit/FindingShow', [
            'hrAuditCan' => $this->powers($user),
            'hrAuditFinding' => $this->presenter->finding($finding, $user, $this->today()),
        ]);
    }

    public function edit(Request $request, HrAuditFinding $finding): Response
    {
        $user = $this->auditSide($request);
        abort_unless($this->access->canAuditFinding($user, $finding) && $finding->isDraft(), 403);
        $engagement = $finding->engagement()->firstOrFail();

        return Inertia::render('modules/hr-audit/FindingForm', [
            'hrAuditEngagement' => $this->presenter->engagementRow($engagement->loadMissing('organization:id,name_en,name_am')),
            'hrAuditFinding' => $this->presenter->finding($finding, $user, $this->today()),
            'hrAuditPreset' => null,
            ...$this->formLists($engagement, $finding->employee_id === null ? null : (string) $finding->employee_id),
        ]);
    }

    public function update(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $this->validated($request);
        // Where a draft came from does not change when its text does.
        $data['source_code'] = $finding->check_id === null ? $finding->source_code : null;
        $this->findings->redraft($user, $finding, $data, $request->file('files', []));

        return redirect()->route('hr-audit.findings.show', $finding->id)->with('success', __('hr_audit::messages.flash.finding_saved'));
    }

    public function destroy(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $this->auditSide($request);
        $engagementId = $finding->engagement_id;
        $this->findings->discard($user, $finding);

        return redirect()->route('hr-audit.engagements.show', $engagementId)->with('success', __('hr_audit::messages.flash.finding_discarded'));
    }

    /** The page of one step of a finding. */
    public function action(Request $request, HrAuditFinding $finding, string $action): Response
    {
        $user = $request->user();
        abort_unless(in_array($action, self::ACTIONS, true), 404);
        abort_unless($this->access->canViewFinding($user, $finding), 404);
        $shown = $this->presenter->finding($finding, $user, $this->today());
        abort_unless($shown['can'][$action] ?? false, 403);
        $settings = $this->access->settings();

        return Inertia::render('modules/hr-audit/FindingAction', [
            'hrAuditAction' => $action,
            'hrAuditFinding' => $shown,
            'hrAuditToday' => $this->today(),
            'hrAuditDefaultDueOn' => now('Africa/Addis_Ababa')->addDays($settings->response_days)->toDateString(),
            'hrAuditUpload' => ['max_mb' => $settings->max_upload_mb, 'max_files' => FindingService::MAX_FILES_PER_STEP],
        ]);
    }

    public function issue(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate(['response_due_on' => ['required', 'date_format:Y-m-d']], [], $this->attributes());
        $this->findings->issue($user, $finding, $data['response_due_on']);

        return $this->done($finding, 'finding_issued');
    }

    public function respond(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canViewFinding($user, $finding), 404);
        $data = $request->validate([
            'response_decision' => ['required', Rule::in([HrAuditStatus::RESPONSE_ACCEPTED, HrAuditStatus::RESPONSE_DISPUTED])],
            'response_text' => ['required', 'string', 'max:5000'],
            'action_plan' => ['nullable', 'string', 'max:5000'],
            'action_owner' => ['nullable', 'string', 'max:200'],
            'action_due_on' => ['nullable', 'date_format:Y-m-d'],
            ...$this->fileRules(),
        ], [], $this->attributes());
        $this->findings->respond($user, $finding, $data, $request->file('files', []));

        return $this->done($finding, 'finding_responded');
    }

    public function review(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['accept', 'return', 'withdraw'])],
            'note' => ['nullable', 'string', 'max:5000'],
        ], [], $this->attributes());
        $this->findings->reviewResponse($user, $finding, $data);

        return $this->done($finding, 'finding_reviewed');
    }

    public function implement(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canViewFinding($user, $finding), 404);
        $data = $request->validate(['note' => ['required', 'string', 'max:5000'], ...$this->fileRules()], [], $this->attributes());
        $this->findings->implement($user, $finding, $data['note'], $request->file('files', []));

        return $this->done($finding, 'finding_implemented');
    }

    public function verify(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['confirm', 'return'])],
            'note' => ['nullable', 'string', 'max:5000'],
            'action_due_on' => ['nullable', 'date_format:Y-m-d'],
        ], [], $this->attributes());
        $this->findings->verify($user, $finding, $data);

        return $this->done($finding, 'finding_verified');
    }

    public function withdraw(Request $request, HrAuditFinding $finding): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']], [], $this->attributes());
        $this->findings->withdraw($user, $finding, $data['note']);

        return $this->done($finding, 'finding_withdrawn');
    }

    public function attachment(Request $request, HrAuditAttachment $attachment): StreamedResponse
    {
        $user = $request->user();
        $finding = $attachment->finding()->firstOrFail();
        abort_unless($this->access->canViewFinding($user, $finding), 404);
        $disk = Storage::disk($attachment->disk ?: FindingService::DISK);
        abort_unless($disk->exists($attachment->path), 404);
        $this->findings->recordAttachmentView($user, $attachment);
        $name = $finding->number.'-'.preg_replace('/[^\pL\pN._-]+/u', '_', $attachment->original_name);
        $headers = ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        return $request->boolean('download') ? $disk->download($attachment->path, $name, $headers) : $disk->response($attachment->path, $name, $headers, 'inline');
    }

    private function done(HrAuditFinding $finding, string $flash): RedirectResponse
    {
        return redirect()->route('hr-audit.findings.show', $finding->id)->with('success', __("hr_audit::messages.flash.{$flash}"));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'area' => ['required', Rule::in(HrAuditStatus::AREAS)],
            'severity' => ['required', Rule::in(HrAuditStatus::SEVERITIES)],
            'title' => ['required', 'string', 'max:200'],
            'condition' => ['required', 'string', 'max:5000'],
            'criteria' => ['nullable', 'string', 'max:5000'],
            'cause' => ['nullable', 'string', 'max:5000'],
            'effect' => ['nullable', 'string', 'max:5000'],
            'recommendation' => ['required', 'string', 'max:5000'],
            'employee_id' => ['nullable', 'uuid'],
            'check_id' => ['nullable', 'uuid'],
            ...$this->fileRules(),
        ], [], $this->attributes());
    }

    /** @return array<string, array<int, string>> */
    private function fileRules(): array
    {
        return [
            'files' => ['nullable', 'array', 'max:'.FindingService::MAX_FILES_PER_STEP],
            'files.*' => ['file', 'max:'.($this->access->settings()->max_upload_mb * 1024)],
        ];
    }

    /** The open observation a new finding is written from, if it belongs to the audited institution. */
    private function observationFor(Request $request, HrAuditEngagement $engagement, ?string $id = null): ?HrAuditObservation
    {
        $id ??= (string) $request->query('observation');
        if (! Str::isUuid($id)) {
            return null;
        }
        $observation = HrAuditObservation::query()->whereKey($id)->where('status', HrAuditStatus::OBSERVATION_OPEN)
            ->where('organization_id', $engagement->organization_id)->first();
        abort_if($observation === null, 404);

        return $observation;
    }

    /**
     * The lists of the finding form: the audit's checklist rows and the
     * employees a finding can be about (the sample, and the one named).
     *
     * @return array<string, mixed>
     */
    private function formLists(HrAuditEngagement $engagement, ?string $employeeId): array
    {
        $employees = $engagement->samples()->whereNotNull('employee_id')->orderBy('employee_number')->get(['employee_id', 'employee_number', 'employee_name'])
            ->map(fn (HrAuditSample $sample): array => ['id' => (string) $sample->employee_id, 'employee_number' => $sample->employee_number, 'name' => $sample->employee_name])->all();
        if ($employeeId !== null && ! in_array($employeeId, array_column($employees, 'id'), true)
            && $this->access->employeeBelongsTo($employeeId, (string) $engagement->organization_id)) {
            $employee = Employee::query()->find($employeeId);
            if ($employee !== null) {
                array_unshift($employees, ['id' => (string) $employee->id, 'employee_number' => $employee->employee_number, 'name' => (string) ($employee->full_name ?: $employee->name_en)]);
            }
        }
        $settings = $this->access->settings();

        return [
            'hrAuditAreas' => HrAuditStatus::AREAS,
            'hrAuditChecks' => $engagement->checks()->orderBy('sort_order')->orderBy('code')->get(['id', 'code', 'area', 'text_en', 'text_am'])
                ->map(fn (HrAuditEngagementCheck $check): array => ['id' => (string) $check->id, 'code' => $check->code, 'area' => $check->area, 'text_en' => $check->text_en, 'text_am' => $check->text_am])->all(),
            'hrAuditEmployees' => $employees,
            'hrAuditUpload' => ['max_mb' => $settings->max_upload_mb, 'max_files' => FindingService::MAX_FILES_PER_STEP],
        ];
    }

    /** @return array<int, array{id: string, name_en: ?string, name_am: ?string}> the institutions of the filter */
    private function organizationsFor(User $user): array
    {
        $ids = $this->access->constrainFindings(HrAuditFinding::query(), $user)->select('hr_audit_findings.organization_id')->distinct();

        return Organization::query()->whereIn('id', $ids)->orderBy('name_en')
            ->get(['id', 'name_en', 'name_am'])->map(fn (Organization $organization): array => $this->presenter->organization($organization))->all();
    }
}
