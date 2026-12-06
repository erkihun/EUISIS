<?php

declare(strict_types=1);

namespace Modules\Assessment\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\User;
use App\Services\Employees\EmployeeWorkContextResolver;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Assessment\Application\Services\Execution\AssessmentAssignmentService;
use Modules\Assessment\Application\Services\Execution\AssessmentResponseService;
use Modules\Assessment\Application\Services\Execution\AssessmentReviewService;
use Modules\Assessment\Application\Services\Execution\CompetencyAssessmentResultService;
use Modules\Assessment\Domain\Models\AssessmentForm;
use Modules\Assessment\Domain\Models\AssessmentRecord;
use Modules\Assessment\Domain\Models\AssessmentResponse;

/**
 * Manual assessment assignment and the record-level actions of the
 * "Assessments & Summary" page. Execution itself (drafts, submission,
 * scoring, review, finalization, acknowledgement) lives in the
 * Execution services; this class delegates to them so there is one engine.
 */
class AssessmentRecordService
{
    public function __construct(
        private AssessmentTargetResolver $targets,
        private OrganizationScopeService $scope,
        private EmployeeWorkContextResolver $context,
        private WriteAuditLogAction $audit,
        private AssessmentAssignmentService $assignments,
        private AssessmentResponseService $responses,
        private AssessmentReviewService $reviews,
        private CompetencyAssessmentResultService $results,
    ) {}

    public function manages(User $user, string $organizationId): bool
    {
        return $user->can('assessment_forms.edit_draft') && $this->scope->canAccessOrganization($user, $organizationId);
    }

    public function visible(User $user, AssessmentRecord $record): bool
    {
        return $this->manages($user, $record->organization_id)
            || $user->employee?->id === $record->employee_id
            || $user->id === $record->reviewer_id
            || $record->responses()->where('evaluator_id', $user->id)->exists();
    }

    /**
     * Assign one employee outside a generated cycle run. The form version is
     * resolved by target rules on the period end, never chosen freely; peers
     * fill the peer scheme, self and direct manager are resolved.
     */
    public function assign(User $actor, array $data): AssessmentRecord
    {
        return DB::transaction(function () use ($actor, $data): AssessmentRecord {
            $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            $form = AssessmentForm::query()->findOrFail($data['form_id']);
            abort_unless($actor->can('view', $form), 403);
            $date = Carbon::parse($data['period_end']);
            $resolved = $this->targets->resolveFor($employee, $date, $form->assessment_type_id);
            $assignment = $resolved['assignment'];
            abort_unless($assignment && $this->manages($actor, $assignment->organization_id), 403);
            $version = $resolved['version'];
            if (! $version || $version->form_id !== $form->id) {
                $this->invalid('form_id', __('assessments.messages.no_unique_form'));
            }
            // The exact period is unique per employee and type (database index), whatever its status.
            $samePeriod = AssessmentRecord::query()->where('employee_id', $employee->id)->where('assessment_type_id', $form->assessment_type_id)
                ->whereDate('period_start', $data['period_start'])->whereDate('period_end', $data['period_end'])->first();
            if ($samePeriod !== null) {
                $this->invalid('employee_id', __('assessments.messages.period_record_exists', ['status' => __('assessments.messages.record_statuses.'.$samePeriod->status)]));
            }
            // Cancelled and unassessed records do not block an overlapping new period.
            if (AssessmentRecord::query()->where('employee_id', $employee->id)->where('assessment_type_id', $form->assessment_type_id)
                ->whereNotIn('status', ['cancelled', 'unassessed'])
                ->whereDate('period_start', '<=', $data['period_end'])->whereDate('period_end', '>=', $data['period_start'])->exists()) {
                $this->invalid('employee_id', __('assessments.messages.covered_period'));
            }
            $reviewer = User::query()->findOrFail($data['reviewer_id']);
            if (! $reviewer->isActive() || $reviewer->employee?->id === $employee->id || ! $this->scope->canAccessOrganization($reviewer, $assignment->organization_id)
                || ! $reviewer->can('assessments.finalize') || in_array($reviewer->id, $data['evaluator_ids'] ?? [])) {
                $this->invalid('reviewer_id', __('assessments.messages.invalid_reviewer'));
            }
            $assignment->loadMissing(['organization', 'organizationUnit', 'position']);
            $record = AssessmentRecord::query()->create([
                'employee_id' => $employee->id, 'organization_id' => $assignment->organization_id, 'organization_unit_id' => $assignment->organization_unit_id,
                'assessment_type_id' => $form->assessment_type_id, 'form_version_id' => $version->id,
                'period_start' => $data['period_start'], 'period_end' => $data['period_end'],
                'created_by' => $actor->id, 'reviewer_id' => $reviewer->id, 'status' => 'pending_assignment',
                'employee_snapshot' => $this->assignments->snapshot($employee, $assignment),
            ]);
            $this->audit->execute(AuditEventType::AssessmentAssignmentCreated, $actor, $record, $record->organization_id, newValues: ['employee_id' => $employee->id, 'form_version_id' => $version->id, 'manual' => true], request: request());
            $this->assignments->fillResolvable($record, $version, $employee, $assignment, $actor);
            $peers = $version->evaluatorSchemes->first(fn ($s) => $s->evaluator_type->value === 'peer');
            if ($peers !== null) {
                if (count($data['evaluator_ids'] ?? []) !== $peers->required_count) {
                    $this->invalid('evaluator_ids', __('assessments.messages.peer_count', ['count' => $peers->required_count]));
                }
                $this->assignments->assignEvaluators($actor, $record->fresh(), 'peer', $data['evaluator_ids'], null, false);
            }
            $this->assignments->refreshAssignmentStatus($record->fresh());
            $this->assignments->notify($record->responses()->get());

            return $record->fresh();
        });
    }

    /**
     * Legacy one-shot submission: same engine, same checks, scores resolved on
     * the server. The engine treats what it receives as the whole draft, so
     * comments already saved in the evaluator's draft are carried over unless
     * this request sends new text for that criterion.
     *
     * @param  array<string, string>  $answers
     * @param  array<string, ?string>  $comments
     */
    public function submit(User $actor, AssessmentRecord $record, array $answers, array $comments = [], ?string $lateReason = null): void
    {
        $response = $record->responses()->where('evaluator_id', $actor->id)->whereIn('status', AssessmentResponse::ACTIVE)->first();
        abort_unless($response, 403);
        $saved = $response->items()->whereNotNull('comment')->pluck('comment', 'criterion_id')->all();
        $this->responses->submit($actor, $response, $answers, array_replace($saved, $comments), $response->lock_version, $lateReason);
    }

    public function transition(User $actor, AssessmentRecord $record, string $action, array $data = []): void
    {
        match ($action) {
            'review' => $this->reviews->finalize($actor, $record),
            'acknowledge' => $this->results->acknowledge($actor, $record, $data['comment'] ?? null),
            default => $this->markUnassessed($actor, $record, $data),
        };
    }

    private function markUnassessed(User $actor, AssessmentRecord $record, array $data): void
    {
        DB::transaction(function () use ($actor, $record, $data): void {
            $record = AssessmentRecord::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless($this->manages($actor, $record->organization_id), 403);
            if (! in_array($record->status, ['assigned', 'pending_assignment'], true) || $record->responses()->where('status', 'submitted')->exists()) {
                $this->invalid('status', __('assessments.messages.submitted_not_unassessed'));
            }
            $record->update(['status' => 'unassessed', 'unassessed_reason' => $data['reason'], 'unassessed_note' => $data['note'] ?? null]);
            // Open evaluator work stops; nothing is deleted.
            $record->responses()->whereIn('status', ['not_started', 'in_progress', 'returned', 'conflict_declared'])->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $this->audit->execute(AuditEventType::AssessmentRecordChanged, $actor, $record, $record->organization_id, newValues: ['action' => 'unassessed', 'status' => $record->status], request: request());
        });
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
