<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use App\Models\Employee;
use Carbon\CarbonImmutable;
use Modules\FaceVerification\Application\Exceptions\FaceEngineUnavailable;
use Modules\FaceVerification\Application\Exceptions\FaceVerificationNotConfigured;
use Modules\FaceVerification\Application\Ports\FaceEngine;
use Modules\FaceVerification\Contracts\Data\FaceChallenge;
use Modules\FaceVerification\Contracts\Data\FaceVerificationResult;
use Modules\FaceVerification\Contracts\FaceVerifier;
use Modules\FaceVerification\Domain\Models\FaceConsent;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;

/**
 * One-to-one face verification (ADR 0063 §2, §5, §6). In order: switched on
 * and configured, enrolled with a live consent and the current model, not
 * locked out, a valid unused challenge, a live capture of one person, and the
 * front frames matching the template. Every call is logged.
 */
class FaceVerificationService implements FaceVerifier
{
    public function __construct(
        private readonly FaceSettings $settings,
        private readonly TemplateVault $vault,
        private readonly FaceEngine $engine,
        private readonly ChallengeIssuer $challenges,
        private readonly CaptureAnalyzer $analyzer,
        private readonly AttemptRecorder $attempts,
    ) {}

    public function available(): bool
    {
        return $this->settings->current()->enabled && $this->vault->configured();
    }

    public function isEnrolled(string $employeeId): bool
    {
        return $this->usableEnrollment($employeeId) !== null;
    }

    public function challenge(): FaceChallenge
    {
        return $this->challenges->issue();
    }

    public function verify(string $employeeId, string $challengeToken, array $frames, string $purpose, array $context = []): FaceVerificationResult
    {
        $purpose = in_array($purpose, FaceVerificationAttempt::PURPOSES, true) ? $purpose : FaceVerificationAttempt::PURPOSE_ATTENDANCE;
        $organizationId = Employee::query()->with('currentAssignment')->find($employeeId)?->currentAssignment?->organization_id;
        $fail = function (string $reason, ?float $score = null, string $result = FaceVerificationAttempt::RESULT_REJECTED) use ($employeeId, $organizationId, $purpose, $context): FaceVerificationResult {
            $attempt = $this->attempts->record($employeeId, $organizationId, $purpose, $result, $reason, $score, $context);

            return FaceVerificationResult::failed($reason, $score, $attempt->id);
        };

        $setting = $this->settings->current();
        if (! $setting->enabled) {
            // Taken out anyway, so a challenge never outlives a refused call.
            $this->challenges->take($challengeToken);

            return $fail('disabled', null, FaceVerificationAttempt::RESULT_ERROR);
        }
        if (! $this->vault->configured()) {
            $this->challenges->take($challengeToken);

            return $fail('not_configured', null, FaceVerificationAttempt::RESULT_ERROR);
        }

        $enrollment = $this->usableEnrollment($employeeId);
        if ($enrollment === null) {
            $this->challenges->take($challengeToken);

            return $fail('not_enrolled');
        }

        if ($this->attempts->recentFailures($employeeId, (int) $setting->lockout_minutes) >= (int) $setting->max_failures) {
            $this->challenges->take($challengeToken);

            return $fail('locked');
        }

        $steps = $this->challenges->take($challengeToken);
        if ($steps === null) {
            return $fail('challenge_invalid');
        }

        $template = $this->vault->open($enrollment->template);
        if ($template === null) {
            return $fail('not_configured', null, FaceVerificationAttempt::RESULT_ERROR);
        }
        if ($template['model'] !== $this->engine->featureModel() || $enrollment->feature_model !== $this->engine->featureModel()) {
            return $fail('model_changed');
        }

        try {
            $capture = $this->analyzer->analyze($steps, $frames);
        } catch (FaceEngineUnavailable) {
            return $fail('engine_unavailable', null, FaceVerificationAttempt::RESULT_ERROR);
        } catch (FaceVerificationNotConfigured) {
            return $fail('not_configured', null, FaceVerificationAttempt::RESULT_ERROR);
        }
        if (! $capture->ok()) {
            return $fail((string) $capture->reason);
        }

        // Every front frame must match on its own: no averaging a stranger into a pass.
        $scores = array_map(fn (array $front): float => FaceMath::similarity($front, $template['feature']), $capture->fronts);
        $score = min($scores);
        if ($score < $setting->threshold()) {
            return $fail('no_match', $score);
        }

        $enrollment->forceFill(['last_verified_at' => CarbonImmutable::now('UTC')])->saveQuietly();
        $attempt = $this->attempts->record($employeeId, $organizationId, $purpose, FaceVerificationAttempt::RESULT_VERIFIED, null, $score, $context);

        return FaceVerificationResult::passed($score, $attempt->id);
    }

    /** The enrolment, if its consent is still given. */
    private function usableEnrollment(string $employeeId): ?FaceEnrollment
    {
        $enrollment = FaceEnrollment::query()->where('employee_id', $employeeId)->first();
        if ($enrollment === null) {
            return null;
        }
        $consent = FaceConsent::query()->find($enrollment->consent_id);

        return $consent instanceof FaceConsent && $consent->isActive() ? $enrollment : null;
    }
}
