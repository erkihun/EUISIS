<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use Carbon\CarbonImmutable;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;

/** Writes the face check log (ADR 0063 §3): result, reason, score and where; never an image or a feature. */
class AttemptRecorder
{
    /** Failures that may be someone else trying: these count toward the lockout. */
    public const COUNTED_REASONS = ['no_match', 'liveness_failed', 'not_same_person'];

    /** @param array{type?: string, id?: string, actor_user_id?: int|null, ip?: string|null} $context */
    public function record(?string $employeeId, ?string $organizationId, string $purpose, string $result, ?string $reason, ?float $score, array $context): FaceVerificationAttempt
    {
        return FaceVerificationAttempt::query()->create([
            'employee_id' => $employeeId,
            'organization_id' => $organizationId,
            'purpose' => $purpose,
            'context_type' => isset($context['type']) ? mb_substr((string) $context['type'], 0, 32) : null,
            'context_id' => isset($context['id']) ? mb_substr((string) $context['id'], 0, 64) : null,
            'result' => $result,
            'reason' => $reason,
            'score' => $score === null ? null : number_format(max(-1.0, min(1.0, $score)), 4, '.', ''),
            'actor_user_id' => $context['actor_user_id'] ?? null,
            'ip' => isset($context['ip']) ? mb_substr((string) $context['ip'], 0, 45) : null,
            'attempted_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    /** Counted failures for the employee within the last $minutes. */
    public function recentFailures(string $employeeId, int $minutes): int
    {
        return FaceVerificationAttempt::query()
            ->where('employee_id', $employeeId)
            ->where('result', FaceVerificationAttempt::RESULT_REJECTED)
            ->whereIn('reason', self::COUNTED_REASONS)
            ->where('attempted_at', '>=', CarbonImmutable::now('UTC')->subMinutes($minutes))
            ->count();
    }
}
