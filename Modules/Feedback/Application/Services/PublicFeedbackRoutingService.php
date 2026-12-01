<?php

declare(strict_types=1);

namespace Modules\Feedback\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Feedback\Contracts\Data\PublicTipType;
use Modules\Feedback\Contracts\Data\ServiceFeedbackStatus;
use Modules\Feedback\Contracts\Data\ServiceFeedbackType;
use Modules\Feedback\Domain\Enums\PublicFeedbackHandlerType;
use Modules\Feedback\Domain\Models\EmployeeServiceFeedback;
use Modules\Feedback\Domain\Models\PublicCaseHandlingUnit;
use Modules\Feedback\Domain\Models\PublicComplaintStage;
use Modules\Feedback\Domain\Models\PublicFeedbackAssignment;
use Modules\Feedback\Domain\Models\PublicFeedbackRoutingRule;

/**
 * Routing of new Tip-offs (internal type `suggestion`) and Complaints (brief
 * §45–47). Rating feedback is not routed: it keeps the lightweight review
 * flow (§48).
 *
 * Rule precedence: a rule naming the organization beats a city-wide one, then
 * a named target type, then a named submission type, then a named tip type;
 * among equally specific rules the lowest priority
 * number wins, then the older rule. No match → UNROUTED and the routing
 * administrators are told; the submission never falls to the target employee
 * (§46).
 *
 * Among the rules, a Corruption Tip-off is taken ONLY by one that names the
 * corruption tip type. Rules written for suggestions before Tip-off types
 * existed, and any rule without a tip type, never receive one.
 *
 * ADR 0052 (owner, 2026-12-02): the handler of a public Tip-off is the staff
 * of the work unit the institution designated for Tip-offs. A Tip-off no rule
 * claimed, of either tip type, goes to that unit; only an institution with no
 * such unit leaves it UNROUTED for the routing administrators.
 */
final class PublicFeedbackRoutingService
{
    public const PERMISSION = 'service_feedback.manage_routing';

    public function __construct(
        private readonly PublicFeedbackAssignmentService $assignments,
        private readonly PublicFeedbackWorkflow $workflow,
        private readonly PublicFeedbackNotifier $notifier,
        private readonly OrganizationScopeService $scope,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function resolve(EmployeeServiceFeedback $submission): ?PublicFeedbackRoutingRule
    {
        return $this->candidates($submission)->first();
    }

    /**
     * Every rule that matches the submission, most specific first. Routing
     * walks this list because the best rule may have become unusable since it
     * was written (its handler left the service, or now is the target): the
     * citizen's submission must still be stored and reach someone.
     *
     * @return Collection<int, PublicFeedbackRoutingRule>
     */
    public function candidates(EmployeeServiceFeedback $submission, int $level = 1): Collection
    {
        if ($submission->type === ServiceFeedbackType::Feedback) {
            return new Collection;
        }

        return PublicFeedbackRoutingRule::query()
            ->inEffect()
            // ADR 0033: a new submission goes to level 1; escalation looks one level up.
            ->where('escalation_level', $level)
            ->where(fn (Builder $q) => $q->whereNull('organization_id')
                ->when($submission->organization_id !== null, fn (Builder $q) => $q->orWhere('organization_id', $submission->organization_id)))
            ->where(fn (Builder $q) => $q->whereNull('target_type')->orWhere('target_type', $submission->target_type?->value ?? 'employee'))
            ->where(fn (Builder $q) => $q->whereNull('submission_type')->orWhere('submission_type', $submission->type->value))
            ->where(fn (Builder $q) => $submission->tip_type === PublicTipType::Corruption
                ? $q->where('tip_type', PublicTipType::Corruption->value)
                : $q->whereNull('tip_type')->when($submission->tip_type !== null, fn (Builder $q) => $q->orWhere('tip_type', $submission->tip_type->value)))
            // The relevant work unit the visitor named (organization form); "General / Not sure" matches only unit-less rules.
            ->where(fn (Builder $q) => $q->whereNull('organization_unit_id')
                ->when($submission->organization_unit_id !== null, fn (Builder $q) => $q->orWhere('organization_unit_id', $submission->organization_unit_id)))
            ->orderByRaw('CASE WHEN organization_id IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN organization_unit_id IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN target_type IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN submission_type IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN tip_type IS NULL THEN 1 ELSE 0 END')
            ->orderBy('priority')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Called inside the submission transaction, right after the row exists.
     * A rule that cannot be applied (handler gone, handler is the target,
     * handler outside the institution) is skipped and logged by id; the
     * submission is never refused because of an internal misconfiguration.
     */
    public function route(EmployeeServiceFeedback $submission, ?Request $request = null): void
    {
        if ($submission->type === ServiceFeedbackType::Feedback || $submission->status !== ServiceFeedbackStatus::Pending) {
            return;
        }

        $skipped = [];

        foreach ($this->candidates($submission) as $rule) {
            try {
                $this->assignments->assign($submission, $rule->handler_type, $rule->handler_id, null, null, $rule, $request);

                return;
            } catch (ValidationException $e) {
                $skipped[] = $rule->getKey();
                Log::warning('public-feedback.routing.rule_skipped', [
                    'rule_id' => $rule->getKey(),
                    'handler_type' => $rule->handler_type->value,
                    'reason' => (string) ($e->errors()['handler_id'][0] ?? 'unusable'),
                ]);
            }
        }

        // With no rule the case goes straight to the institution's own body: a complaint to its
        // complaint committee (ADR 0035), a Tip-off to the work unit designated for Tip-offs (ADR 0052).
        if ($this->assignToHandlingBody($submission, $request)) {
            return;
        }

        // No reason text for the reader: the UI explains an unrouted system transition in its own language.
        $this->workflow->transition($submission, ServiceFeedbackStatus::Unrouted, null, null, $request);
        $this->audit->execute(
            eventType: AuditEventType::ServiceFeedbackUnrouted,
            actor: null,
            auditable: $submission,
            organizationId: $submission->organization_id,
            reason: $skipped === []
                ? 'No routing rule matched this '.$submission->type->value
                : 'Matching routing rule(s) could not be applied: '.implode(', ', $skipped),
            request: $request,
        );
        $this->notifier->unrouted($submission);
    }

    /**
     * ADR 0035, ADR 0052: the body an institution set up for these cases — its
     * complaint committee, team or directorate, or its Tip-off unit — receives
     * a case no rule claimed. The staff serving in it are the handlers.
     */
    private function assignToHandlingBody(EmployeeServiceFeedback $submission, ?Request $request = null): bool
    {
        if ($submission->organization_id === null || ! in_array($submission->type->value, PublicCaseHandlingUnit::ROUTED_TYPES, true)) {
            return false;
        }
        $body = PublicCaseHandlingUnit::query()->where('organization_id', $submission->organization_id)
            ->where('case_type', $submission->type->value)->where('stage', 'first_instance')->where('status', 'active')->orderBy('created_at')->first();
        if ($body === null) {
            return false;
        }

        try {
            $this->assignments->assign(
                $submission,
                $body->isCommittee() ? PublicFeedbackHandlerType::Committee : PublicFeedbackHandlerType::OrganizationUnit,
                $body->isCommittee() ? (string) $body->getKey() : (string) $body->organization_unit_id,
                null, null, null, $request,
            );

            return true;
        } catch (ValidationException) {
            // The body cannot take it; the case stays where it is.
            return false;
        }
    }

    /**
     * ADR 0052: open Tip-offs that nobody holds go to the institution's Tip-off
     * unit once it has one. Run when a unit is designated or switched back on,
     * and by `tip-offs:route-waiting` for cases received before this rule.
     *
     * @return int how many Tip-offs were handed over
     */
    public function routeWaitingTipOffs(?string $organizationId = null): int
    {
        $routed = 0;
        EmployeeServiceFeedback::query()
            ->where('type', ServiceFeedbackType::Suggestion->value)
            // Unrouted, or opened for review in the days before handlers existed: open, and held by nobody.
            ->whereIn('status', [ServiceFeedbackStatus::Unrouted->value, ServiceFeedbackStatus::Assigned->value, ServiceFeedbackStatus::UnderReview->value])
            ->whereDoesntHave('currentAssignment')
            ->whereNotNull('organization_id')
            ->when($organizationId !== null, fn (Builder $q) => $q->where('organization_id', $organizationId))
            ->orderBy('created_at')
            ->get()
            ->each(function (EmployeeServiceFeedback $submission) use (&$routed): void {
                if ($this->assignToHandlingBody($submission)) {
                    $routed++;
                }
            });

        return $routed;
    }

    /** ADR 0035: an appeal is heard by the appeal committee or the head, never moved up the first-instance ladder. */
    private function inAppeal(EmployeeServiceFeedback $submission): bool
    {
        return $submission->type === ServiceFeedbackType::Complaint
            && PublicComplaintStage::query()->where('submission_id', $submission->getKey())->where('stage', '>', PublicComplaintStage::COMMITTEE)->exists();
    }

    /** Statuses in which a handler is still expected to act. */
    public const ESCALATABLE = [ServiceFeedbackStatus::Assigned, ServiceFeedbackStatus::UnderReview];

    public function canEscalate(EmployeeServiceFeedback $submission): bool
    {
        if (! in_array($submission->status, self::ESCALATABLE, true) || $this->inAppeal($submission)) {
            return false;
        }

        $level = (int) ($submission->currentAssignment()->value('level') ?? 1);

        return $this->candidates($submission, $level + 1)->isNotEmpty();
    }

    /**
     * Move the submission one level up the ladder (ADR 0033): the next level's
     * matching rules are tried in order, like routing a new submission. A
     * person escalates with a reason; the overdue sweep escalates with none.
     *
     * @throws ValidationException when the case is not with a handler or no next level applies
     */
    public function escalate(EmployeeServiceFeedback $submission, ?User $actor, ?string $reason = null, ?Request $request = null): PublicFeedbackAssignment
    {
        if (! in_array($submission->status, self::ESCALATABLE, true) || $this->inAppeal($submission)) {
            throw ValidationException::withMessages(['escalation' => __('service-feedback.not_escalatable')]);
        }

        $next = (int) ($submission->currentAssignment()->value('level') ?? 1) + 1;

        foreach ($this->candidates($submission, $next) as $rule) {
            try {
                return $this->assignments->assign($submission, $rule->handler_type, $rule->handler_id, $actor, $reason, $rule, $request, $next, true);
            } catch (ValidationException $e) {
                Log::warning('public-feedback.escalation.rule_skipped', [
                    'rule_id' => $rule->getKey(),
                    'reason' => (string) ($e->errors()['handler_id'][0] ?? 'unusable'),
                ]);
            }
        }

        throw ValidationException::withMessages(['escalation' => __('service-feedback.no_next_level')]);
    }

    public function canManage(User $user, ?string $organizationId): bool
    {
        if (! $user->hasAnyPermission([self::PERMISSION])) {
            return false;
        }

        return $organizationId === null
            ? $this->scope->isUnrestricted($user)
            : $this->scope->isUnrestricted($user) || $this->scope->canAccessOrganization($user, $organizationId);
    }

    /** @return Builder<PublicFeedbackRoutingRule> */
    public function queryFor(User $user): Builder
    {
        $query = PublicFeedbackRoutingRule::query()->with(['organization:id,name_en,name_am', 'unit:id,name_en,name_am']);

        if (! $this->scope->isUnrestricted($user)) {
            $query->whereIn('organization_id', $this->scope->accessibleOrganizationIds($user)->all());
        }

        return $query;
    }

    /** @param  array<string, mixed>  $data  validated */
    public function store(User $user, array $data, ?Request $request = null): PublicFeedbackRoutingRule
    {
        $attributes = $this->attributes($data);
        $this->assertRuleConsistent($attributes);

        $rule = PublicFeedbackRoutingRule::query()->create($attributes + ['created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
        $this->auditRule($user, $rule, 'created', $request);

        return $rule;
    }

    /** @param  array<string, mixed>  $data  validated */
    public function update(User $user, PublicFeedbackRoutingRule $rule, array $data, ?Request $request = null): PublicFeedbackRoutingRule
    {
        $attributes = $this->attributes($data);
        $this->assertRuleConsistent($attributes);

        $rule->fill($attributes + ['updated_by' => $user->getKey()])->save();
        $this->auditRule($user, $rule, 'updated', $request);

        return $rule;
    }

    /** @return 'deleted'|'retired' */
    public function destroy(User $user, PublicFeedbackRoutingRule $rule, ?Request $request = null): string
    {
        if ($rule->isReferenced()) {
            $rule->forceFill(['is_active' => false, 'updated_by' => $user->getKey()])->save();
            $this->auditRule($user, $rule, 'retired', $request);

            return 'retired';
        }

        $this->auditRule($user, $rule, 'deleted', $request);
        $rule->delete();

        return 'deleted';
    }

    /** @return array<string, mixed> */
    private function attributes(array $data): array
    {
        return [
            'organization_id' => $data['organization_id'] ?? null,
            'target_type' => $data['target_type'] ?? null,
            'submission_type' => $data['submission_type'] ?? null,
            // A tip type narrows only Tip-off rules; the request refuses it on a complaint rule.
            'tip_type' => ($data['submission_type'] ?? null) === 'complaint' ? null : ($data['tip_type'] ?? null),
            // A unit narrows only an institution's own rule; it is never the handler.
            'organization_unit_id' => ($data['organization_id'] ?? null) === null ? null : ($data['organization_unit_id'] ?? null),
            'handler_type' => PublicFeedbackHandlerType::from($data['handler_type']),
            'handler_id' => (string) $data['handler_id'],
            'priority' => (int) ($data['priority'] ?? 100),
            'escalation_level' => (int) ($data['escalation_level'] ?? 1),
            'response_days' => isset($data['response_days']) ? (int) $data['response_days'] : null,
            'effective_from' => $data['effective_from'] ?? null,
            'effective_to' => $data['effective_to'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * The handler must be reachable from the rule's organization (a city-wide
     * rule cannot name one institution's unit, nor a user confined to one
     * institution).
     *
     * @throws ValidationException
     */
    private function assertRuleConsistent(array $attributes): void
    {
        /** @var PublicFeedbackHandlerType $type */
        $type = $attributes['handler_type'];

        if ($type->names($attributes['handler_id']) === null) {
            throw ValidationException::withMessages(['handler_id' => __('service-feedback.handler_invalid')]);
        }

        $this->assignments->assertHandlerWithinOrganization($type, $attributes['handler_id'], $attributes['organization_id'], null, $attributes['submission_type']);

        if ($attributes['organization_unit_id'] !== null) {
            $unit = OrganizationUnit::query()->find($attributes['organization_unit_id']);

            if ($unit === null || $unit->organization_id !== $attributes['organization_id']) {
                throw ValidationException::withMessages(['organization_unit_id' => __('service-feedback.unit_out_of_scope')]);
            }
        }
    }

    private function auditRule(User $user, PublicFeedbackRoutingRule $rule, string $action, ?Request $request): void
    {
        $this->audit->execute(
            eventType: $action === 'deleted' ? AuditEventType::ServiceFeedbackRoutingRuleDeleted : AuditEventType::ServiceFeedbackRoutingRuleSaved,
            actor: $user,
            auditable: $rule,
            organizationId: $rule->organization_id,
            newValues: [
                'organization_id' => $rule->organization_id, 'target_type' => $rule->target_type, 'submission_type' => $rule->submission_type,
                'handler' => $rule->handler_type->value.':'.$rule->handler_id, 'priority' => $rule->priority,
                'escalation_level' => $rule->escalation_level, 'response_days' => $rule->response_days,
                'is_active' => $rule->is_active,
            ],
            reason: 'Public feedback routing rule '.$action,
            request: $request,
        );
    }
}
