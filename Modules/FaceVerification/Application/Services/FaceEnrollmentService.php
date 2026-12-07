<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\FaceVerification\Application\Exceptions\FaceEngineUnavailable;
use Modules\FaceVerification\Application\Exceptions\FaceVerificationNotConfigured;
use Modules\FaceVerification\Application\Ports\FaceEngine;
use Modules\FaceVerification\Domain\Models\FaceConsent;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;

/**
 * Consent, enrolment and removal (ADR 0063 §2–§4, §9).
 *
 * Enrolment needs a live consent and a live capture (the same head-turn
 * challenge as a check, so nobody is enrolled from a photo). The new face is
 * compared with every other enrolled face: one person is never enrolled as two
 * employees.
 */
class FaceEnrollmentService
{
    /** Why an enrolment did not go through, beyond the capture reasons. */
    public const REASONS = ['disabled', 'not_configured', 'no_consent', 'challenge_invalid', 'duplicate_face', 'engine_unavailable'];

    public function __construct(
        private readonly FaceSettings $settings,
        private readonly TemplateVault $vault,
        private readonly FaceEngine $engine,
        private readonly ChallengeIssuer $challenges,
        private readonly CaptureAnalyzer $analyzer,
        private readonly AttemptRecorder $attempts,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function activeConsent(string $employeeId): ?FaceConsent
    {
        return FaceConsent::query()->where('employee_id', $employeeId)->whereNull('withdrawn_at')->latest('given_at')->first();
    }

    /** Records a consent; an existing live consent is kept and returned instead. */
    public function giveConsent(Employee $employee, string $channel, User $actor, ?string $documentReference = null, ?Request $request = null): FaceConsent
    {
        $existing = $this->activeConsent($employee->id);
        if ($existing !== null) {
            return $existing;
        }
        $organizationId = $this->organizationOf($employee);
        $consent = FaceConsent::query()->create([
            'employee_id' => $employee->id,
            'organization_id' => $organizationId,
            'channel' => $channel,
            'document_reference' => $documentReference !== null && trim($documentReference) !== '' ? trim($documentReference) : null,
            'notice_version' => FaceConsent::NOTICE_VERSION,
            'given_at' => CarbonImmutable::now('UTC'),
            'given_by' => $actor->getKey(),
        ]);
        $this->audit->execute(AuditEventType::FaceConsentGiven, $actor, $consent, $organizationId,
            newValues: ['employee_id' => $employee->id, 'channel' => $channel, 'document_reference' => $consent->document_reference, 'notice_version' => FaceConsent::NOTICE_VERSION], request: $request);

        return $consent;
    }

    /** Ends the live consent and deletes the template at once. Returns false when there was nothing to withdraw. */
    public function withdraw(Employee $employee, User $actor, string $channel, ?Request $request = null): bool
    {
        $consent = $this->activeConsent($employee->id);
        if ($consent === null) {
            return false;
        }
        DB::transaction(function () use ($consent, $employee, $actor, $channel): void {
            $consent->forceFill(['withdrawn_at' => CarbonImmutable::now('UTC'), 'withdrawn_by' => $actor->getKey(), 'withdrawal_channel' => $channel])->save();
            FaceEnrollment::query()->where('employee_id', $employee->id)->delete();
        });
        $this->audit->execute(AuditEventType::FaceConsentWithdrawn, $actor, $consent, $consent->organization_id,
            newValues: ['employee_id' => $employee->id, 'channel' => $channel, 'template_deleted' => true], request: $request);

        return true;
    }

    /**
     * @param  list<string>  $frames  raw image bytes, one per challenge step
     * @return array{ok: bool, reason: string|null, enrollment: FaceEnrollment|null}
     */
    public function enroll(Employee $employee, string $challengeToken, array $frames, string $channel, User $actor, ?Request $request = null): array
    {
        $organizationId = $this->organizationOf($employee);
        $context = ['type' => $channel === FaceEnrollment::CHANNEL_SELF ? 'my_portal' : 'officer', 'actor_user_id' => $actor->getKey(), 'ip' => $request?->ip()];
        $refuse = function (string $reason, string $result = FaceVerificationAttempt::RESULT_REJECTED) use ($employee, $organizationId, $context): array {
            $this->attempts->record($employee->id, $organizationId, FaceVerificationAttempt::PURPOSE_ENROLLMENT, $result, $reason, null, $context);

            return ['ok' => false, 'reason' => $reason, 'enrollment' => null];
        };

        if (! $this->settings->current()->enabled) {
            $this->challenges->take($challengeToken);

            return $refuse('disabled', FaceVerificationAttempt::RESULT_ERROR);
        }
        if (! $this->vault->configured()) {
            $this->challenges->take($challengeToken);

            return $refuse('not_configured', FaceVerificationAttempt::RESULT_ERROR);
        }
        $consent = $this->activeConsent($employee->id);
        if ($consent === null) {
            $this->challenges->take($challengeToken);

            return $refuse('no_consent');
        }
        $steps = $this->challenges->take($challengeToken);
        if ($steps === null) {
            return $refuse('challenge_invalid');
        }

        try {
            $capture = $this->analyzer->analyze($steps, $frames);
        } catch (FaceEngineUnavailable) {
            return $refuse('engine_unavailable', FaceVerificationAttempt::RESULT_ERROR);
        } catch (FaceVerificationNotConfigured) {
            return $refuse('not_configured', FaceVerificationAttempt::RESULT_ERROR);
        }
        if (! $capture->ok()) {
            return $refuse((string) $capture->reason);
        }

        $template = FaceMath::mean($capture->fronts);
        $model = $this->engine->featureModel();

        $duplicateOf = $this->enrolledLookalike($template, $model, $employee->id);
        if ($duplicateOf !== null) {
            $this->audit->execute(AuditEventType::FaceEnrollmentRefused, $actor, $employee, $organizationId,
                newValues: ['reason' => 'duplicate_face', 'matches_employee_id' => $duplicateOf], request: $request);

            return $refuse('duplicate_face');
        }

        $existing = FaceEnrollment::query()->where('employee_id', $employee->id)->first();
        $enrollment = $existing ?? new FaceEnrollment(['employee_id' => $employee->id]);
        $enrollment->fill([
            'organization_id' => $organizationId,
            'consent_id' => $consent->id,
            'template' => $this->vault->seal($model, $template),
            'feature_model' => $model,
            'channel' => $channel,
            'quality' => $capture->quality,
            'enrolled_by' => $actor->getKey(),
            'enrolled_at' => CarbonImmutable::now('UTC'),
            'last_verified_at' => null,
        ])->save();

        $this->attempts->record($employee->id, $organizationId, FaceVerificationAttempt::PURPOSE_ENROLLMENT, FaceVerificationAttempt::RESULT_VERIFIED, null, null, $context);
        $this->audit->execute(AuditEventType::FaceEnrolled, $actor, $enrollment, $organizationId,
            newValues: ['employee_id' => $employee->id, 'channel' => $channel, 'feature_model' => $model, 'replaced' => $existing !== null], request: $request);

        return ['ok' => true, 'reason' => null, 'enrollment' => $enrollment];
    }

    /** Deletes a template (an officer's decision, or separation). The consent stays as it is. */
    public function remove(FaceEnrollment $enrollment, ?User $actor, string $reason, ?Request $request = null): void
    {
        $employeeId = $enrollment->employee_id;
        $organizationId = $enrollment->organization_id;
        $enrollment->delete();
        $this->audit->execute(AuditEventType::FaceEnrollmentRemoved, $actor, $enrollment, $organizationId,
            newValues: ['employee_id' => $employeeId, 'reason' => mb_substr($reason, 0, 500)], request: $request);
    }

    /**
     * The id of another employee whose template matches this face, if any.
     *
     * @param  list<float>  $template
     */
    private function enrolledLookalike(array $template, string $model, string $employeeId): ?string
    {
        $threshold = $this->settings->current()->threshold();
        $found = null;
        FaceEnrollment::query()->where('feature_model', $model)->where('employee_id', '!=', $employeeId)
            ->select(['id', 'employee_id', 'template'])
            ->chunkById(500, function ($chunk) use ($template, $model, $threshold, &$found): bool {
                foreach ($chunk as $other) {
                    $opened = $this->vault->open($other->template);
                    if ($opened !== null && $opened['model'] === $model && FaceMath::similarity($template, $opened['feature']) >= $threshold) {
                        $found = $other->employee_id;

                        return false;
                    }
                }

                return true;
            });

        return $found;
    }

    private function organizationOf(Employee $employee): ?string
    {
        $employee->loadMissing('currentAssignment');

        return $employee->currentAssignment?->organization_id;
    }
}
