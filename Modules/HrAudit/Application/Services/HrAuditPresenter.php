<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Services;

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\User;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditAttachment;
use Modules\HrAudit\Domain\Models\HrAuditChecklistItem;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementCheck;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditFindingEvent;
use Modules\HrAudit\Domain\Models\HrAuditObservation;
use Modules\HrAudit\Domain\Models\HrAuditPlan;
use Modules\HrAudit\Domain\Models\HrAuditSample;

/**
 * Turns the audit's records into what the pages show (ADR 0070). What a
 * reader may do with a record is decided here once, from HrAuditAccess, so a
 * page never offers a step the server would refuse.
 */
class HrAuditPresenter
{
    public function __construct(private readonly HrAuditAccess $access) {}

    /** @return array{id: string, name_en: ?string, name_am: ?string}|null */
    public function organization(?Organization $organization): ?array
    {
        return $organization === null ? null : ['id' => (string) $organization->id, 'name_en' => $organization->name_en, 'name_am' => $organization->name_am];
    }

    /** @return array{id: string, name_en: ?string, name_am: ?string}|null */
    public function unit(?OrganizationUnit $unit): ?array
    {
        return $unit === null ? null : ['id' => (string) $unit->id, 'name_en' => $unit->name_en, 'name_am' => $unit->name_am];
    }

    public function userName(?User $user): ?string
    {
        return $user?->name;
    }

    /** @return array<string, mixed> */
    public function plan(HrAuditPlan $plan): array
    {
        return [
            'id' => (string) $plan->id, 'fiscal_year' => $plan->fiscal_year, 'title' => $plan->title, 'note' => $plan->note,
            'status' => $plan->status, 'approved_at' => $plan->approved_at?->toIso8601String(), 'approved_by' => $this->userName($plan->approver),
            'engagements_count' => (int) ($plan->engagements_count ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public function engagementRow(HrAuditEngagement $engagement): array
    {
        $lead = $engagement->relationLoaded('members') ? $engagement->members->firstWhere('is_lead', true) : null;

        return [
            'id' => (string) $engagement->id, 'number' => $engagement->number, 'title' => $engagement->title, 'type' => $engagement->type,
            'status' => $engagement->status, 'organization' => $this->organization($engagement->organization), 'areas' => $engagement->areaList(),
            'period_from' => $engagement->period_from?->toDateString(), 'period_to' => $engagement->period_to?->toDateString(),
            'planned_start' => $engagement->planned_start?->toDateString(), 'planned_end' => $engagement->planned_end?->toDateString(),
            'response_due_on' => $engagement->response_due_on?->toDateString(),
            'lead' => $lead === null ? null : $this->userName($lead->user),
            'findings_total' => (int) ($engagement->findings_total ?? 0),
            'findings_open' => (int) ($engagement->findings_open ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public function engagement(HrAuditEngagement $engagement, User $user): array
    {
        $engagement->loadMissing(['organization:id,name_en,name_am', 'plan:id,fiscal_year,title', 'members.user:id,name']);
        $engagement->loadCount([
            'findings as findings_total',
            'findings as findings_open' => fn ($query) => $query->whereIn('status', [HrAuditStatus::FINDING_DRAFT, ...HrAuditStatus::FINDING_OPEN]),
        ]);
        $manage = $this->access->canManage($user);
        $lead = $this->access->canLead($user, $engagement);
        $work = $this->access->canWorkOn($user, $engagement);
        $finished = in_array($engagement->status, [HrAuditStatus::ENGAGEMENT_CLOSED, HrAuditStatus::ENGAGEMENT_CANCELLED], true);

        return [
            ...$this->engagementRow($engagement),
            'plan' => $engagement->plan === null ? null : ['id' => (string) $engagement->plan->id, 'fiscal_year' => $engagement->plan->fiscal_year, 'title' => $engagement->plan->title],
            'special_reason' => $engagement->special_reason, 'notice_reference' => $engagement->notice_reference,
            'notified_on' => $engagement->notified_on?->toDateString(), 'started_at' => $engagement->started_at?->toIso8601String(),
            'reported_at' => $engagement->reported_at?->toIso8601String(), 'summary' => $engagement->summary,
            'closed_at' => $engagement->closed_at?->toIso8601String(), 'closure_note' => $engagement->closure_note,
            'cancelled_at' => $engagement->cancelled_at?->toIso8601String(), 'cancel_reason' => $engagement->cancel_reason,
            'members' => $engagement->members->sortByDesc('is_lead')->values()->map(fn ($member): array => [
                'user_id' => (int) $member->user_id, 'name' => $this->userName($member->user) ?? '—', 'is_lead' => (bool) $member->is_lead,
            ])->all(),
            'can' => [
                'edit' => $manage && $engagement->isPlanned(),
                'team' => $manage && ! $finished,
                'start' => $lead && $engagement->isPlanned(),
                'work' => $work && $engagement->inFieldwork(),
                'draft_finding' => $work && $engagement->isRunning(),
                'report' => $lead && $engagement->inFieldwork(),
                'close' => $manage && $engagement->isReported(),
                'cancel' => $manage && ($engagement->isPlanned() || $engagement->inFieldwork()),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function check(HrAuditEngagementCheck $check): array
    {
        return [
            'id' => (string) $check->id, 'area' => $check->area, 'code' => $check->code, 'text_en' => $check->text_en, 'text_am' => $check->text_am,
            'legal_reference' => $check->legal_reference, 'result' => $check->result, 'sample_size' => $check->sample_size,
            'exceptions_count' => $check->exceptions_count, 'note' => $check->note, 'checked_by' => $this->userName($check->checker),
            'checked_at' => $check->checked_at?->toIso8601String(), 'findings_count' => (int) ($check->findings_count ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public function checklistItem(HrAuditChecklistItem $item): array
    {
        return [
            'id' => (string) $item->id, 'area' => $item->area, 'code' => $item->code, 'text_en' => $item->text_en, 'text_am' => $item->text_am,
            'legal_reference' => $item->legal_reference, 'sort_order' => $item->sort_order, 'is_active' => (bool) $item->is_active,
        ];
    }

    /** @return array<string, mixed> */
    public function sample(HrAuditSample $sample): array
    {
        return [
            'id' => (string) $sample->id, 'employee_id' => $sample->employee_id === null ? null : (string) $sample->employee_id,
            'employee_number' => $sample->employee_number, 'employee_name' => $sample->employee_name, 'outcome' => $sample->outcome,
            'note' => $sample->note, 'reviewed_by' => $this->userName($sample->reviewer), 'reviewed_at' => $sample->reviewed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function findingRow(HrAuditFinding $finding, string $today): array
    {
        return [
            'id' => (string) $finding->id, 'number' => $finding->number, 'title' => $finding->title, 'area' => $finding->area,
            'severity' => $finding->severity, 'status' => $finding->status, 'organization' => $this->organization($finding->organization),
            'engagement' => $finding->engagement === null ? null : ['id' => (string) $finding->engagement->id, 'number' => $finding->engagement->number],
            'employee_number' => $finding->employee_number, 'employee_name' => $finding->employee_name,
            'response_due_on' => $finding->response_due_on?->toDateString(), 'action_due_on' => $finding->action_due_on?->toDateString(),
            'overdue_since' => $finding->overdueSince($today), 'is_repeat' => $finding->repeat_of_id !== null,
            'escalated' => $finding->escalated_at !== null && $finding->isOpen(),
        ];
    }

    /**
     * One finding in full. The institution's reader gets the finding as it
     * was issued, the answers and the steps since then; the auditors' side
     * also gets where it came from and the steps before it was issued.
     *
     * @return array<string, mixed>
     */
    public function finding(HrAuditFinding $finding, User $user, string $today): array
    {
        $finding->loadMissing(['organization:id,name_en,name_am', 'engagement', 'repeatOf:id,number,status', 'attachments.uploader:id,name', 'events.actor:id,name', 'check:id,code']);
        $auditSide = $this->access->seesAuditWork($user);
        $audits = $this->access->canAuditFinding($user, $finding);
        $leads = $finding->engagement !== null && $this->access->canLead($user, $finding->engagement) && ! $this->access->isSubject($user, $finding);
        $responds = $this->access->canRespond($user, $finding);
        $status = $finding->status;

        return [
            ...$this->findingRow($finding, $today),
            'condition' => $finding->condition, 'criteria' => $finding->criteria, 'cause' => $finding->cause, 'effect' => $finding->effect,
            'recommendation' => $finding->recommendation, 'employee_id' => $finding->employee_id === null ? null : (string) $finding->employee_id,
            'issued_at' => $finding->issued_at?->toIso8601String(),
            'response_decision' => $finding->response_decision, 'response_text' => $finding->response_text, 'action_plan' => $finding->action_plan,
            'action_owner' => $finding->action_owner, 'responded_at' => $finding->responded_at?->toIso8601String(),
            'review_note' => $finding->review_note, 'implementation_note' => $finding->implementation_note,
            'implemented_at' => $finding->implemented_at?->toIso8601String(), 'closed_at' => $finding->closed_at?->toIso8601String(),
            'closure_note' => $finding->closure_note, 'escalated_at' => $finding->escalated_at?->toIso8601String(),
            'repeat_of' => $finding->repeatOf === null ? null : ['id' => (string) $finding->repeatOf->id, 'number' => $finding->repeatOf->number],
            'audit_side' => $auditSide,
            'source' => $auditSide ? ['check_id' => $finding->check_id === null ? null : (string) $finding->check_id, 'code' => $finding->source_code] : null,
            'attachments' => $finding->attachments->sortBy('created_at')->values()->map(fn (HrAuditAttachment $file): array => [
                'id' => (string) $file->id, 'side' => $file->side, 'name' => $file->original_name, 'mime_type' => $file->mime_type,
                'size_bytes' => $file->size_bytes, 'uploaded_by' => $this->userName($file->uploader), 'uploaded_at' => $file->created_at?->toIso8601String(),
            ])->all(),
            'events' => $finding->events->sortBy('id')
                ->filter(fn (HrAuditFindingEvent $event): bool => $auditSide || $event->event !== 'drafted')->values()
                ->map(fn (HrAuditFindingEvent $event): array => [
                    'id' => (int) $event->id, 'event' => $event->event, 'side' => $event->side, 'note' => $event->note,
                    'actor' => $this->userName($event->actor), 'at' => $event->created_at?->toIso8601String(),
                ])->all(),
            'can' => [
                'edit' => $audits && $status === HrAuditStatus::FINDING_DRAFT,
                'discard' => $audits && $status === HrAuditStatus::FINDING_DRAFT,
                'issue' => $leads && $status === HrAuditStatus::FINDING_DRAFT && (bool) $finding->engagement?->isReported(),
                'respond' => $responds && $status === HrAuditStatus::FINDING_ISSUED,
                'review' => $audits && $status === HrAuditStatus::FINDING_RESPONDED,
                'implement' => $responds && $status === HrAuditStatus::FINDING_ACTION,
                'verify' => $audits && $status === HrAuditStatus::FINDING_IMPLEMENTED && (int) $finding->implemented_by !== (int) $user->id,
                'withdraw' => $leads && $finding->isOpen(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function observation(HrAuditObservation $observation): array
    {
        $employee = $observation->employee;

        return [
            'id' => (string) $observation->id, 'rule_code' => $observation->rule_code, 'area' => $observation->area, 'severity' => $observation->severity,
            'organization' => $this->organization($observation->organization),
            'employee' => $employee === null ? null : [
                'id' => (string) $employee->id, 'employee_number' => $employee->employee_number, 'name_am' => $employee->full_name, 'name_en' => $employee->name_en,
            ],
            'detail' => (array) ($observation->detail ?? []), 'status' => $observation->status,
            'first_seen_at' => $observation->first_seen_at?->toIso8601String(), 'last_seen_at' => $observation->last_seen_at?->toIso8601String(),
            'resolved_at' => $observation->resolved_at?->toIso8601String(), 'dismiss_reason' => $observation->dismiss_reason,
            'decided_by' => $this->userName($observation->decider), 'decided_at' => $observation->decided_at?->toIso8601String(),
            'finding' => $observation->finding === null ? null : ['id' => (string) $observation->finding->id, 'number' => $observation->finding->number],
        ];
    }

    /**
     * What an auditor sees of one employee's record while reviewing a sample:
     * the facts personnel decisions rest on and the assignments. No identity
     * number, contact detail or photo.
     *
     * @return array<string, mixed>
     */
    public function employeeFacts(Employee $employee): array
    {
        $employee->loadMissing(['educationLevel:id,name_en,name_am']);
        $assignments = EmployeeAssignment::query()->where('employee_id', $employee->id)
            ->with(['organization:id,name_en,name_am', 'organizationUnit:id,name_en,name_am', 'position:id,code,title_en,title_am,grade_level'])
            ->orderByDesc('effective_from')->orderByDesc('created_at')->limit(15)->get();

        return [
            'id' => (string) $employee->id, 'employee_number' => $employee->employee_number, 'name_am' => $employee->full_name, 'name_en' => $employee->name_en,
            'gender' => $employee->gender, 'date_of_birth' => $employee->date_of_birth?->toDateString(),
            'service_start_date' => $employee->service_start_date?->toDateString(),
            'employment_type' => $employee->employment_type?->value, 'status' => $employee->status?->value,
            'field_of_study' => $employee->field_of_study,
            'education_level' => $employee->educationLevel === null ? null : ['name_en' => $employee->educationLevel->name_en, 'name_am' => $employee->educationLevel->name_am],
            'assignments' => $assignments->map(fn (EmployeeAssignment $assignment): array => [
                'id' => (string) $assignment->id, 'is_current' => (string) $assignment->id === (string) $employee->current_assignment_id,
                'organization' => $this->organization($assignment->organization), 'unit' => $this->unit($assignment->organizationUnit),
                'position' => $assignment->position === null ? null : [
                    'code' => $assignment->position->code, 'title_en' => $assignment->position->title_en, 'title_am' => $assignment->position->title_am,
                    'grade_level' => $assignment->position->grade_level,
                ],
                'effective_from' => $assignment->effective_from?->toDateString(), 'effective_to' => $assignment->effective_to?->toDateString(),
            ])->all(),
        ];
    }
}
