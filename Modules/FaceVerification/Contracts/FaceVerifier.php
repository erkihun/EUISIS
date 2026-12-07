<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Contracts;

use Modules\FaceVerification\Contracts\Data\FaceChallenge;
use Modules\FaceVerification\Contracts\Data\FaceVerificationResult;

/**
 * Confirms that the live person in front of a camera is a given employee
 * (ADR 0063). One-to-one only: the caller says who; the face is compared with
 * that employee's template. Every call to verify() is logged by the module.
 */
interface FaceVerifier
{
    /** Whether the city has face verification switched on and the deployment is configured. */
    public function available(): bool;

    /** Whether the employee has an active consent and a usable template. */
    public function isEnrolled(string $employeeId): bool;

    /** A new single-use head-turn challenge. */
    public function challenge(): FaceChallenge;

    /**
     * @param  list<string>  $frames  one image (raw JPEG/PNG/WebP bytes) per challenge step, in order
     * @param  string  $purpose  what the check is for: attendance, self_test
     * @param  array{type?: string, id?: string, actor_user_id?: int|null, ip?: string|null}  $context  where it happened, for the log
     */
    public function verify(string $employeeId, string $challengeToken, array $frames, string $purpose, array $context = []): FaceVerificationResult;
}
