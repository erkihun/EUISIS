<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Contracts\Data;

/**
 * The answer to one face check. `reason` is a stable code (see REASONS) the
 * caller translates; it is null only when verified.
 */
final readonly class FaceVerificationResult
{
    /** Why a check did not pass. Each caller shows its own words for these. */
    public const REASONS = [
        'disabled',             // face verification is switched off for the city
        'not_configured',       // the template key or engine key is missing
        'not_enrolled',         // no template (or no consent) for this employee
        'model_changed',        // the template was made by another feature model: enrol again
        'locked',               // too many failures: wait for the lockout to end
        'challenge_invalid',    // unknown, used or expired challenge
        'frames_invalid',       // wrong number of frames or not images
        'no_face',              // a frame has no usable face
        'several_faces',        // a frame has more than one face
        'poor_image',           // too small, dark, bright or blurred
        'liveness_failed',      // a turn was not done as asked, or the same picture was sent twice
        'not_same_person',      // the frames are not all of one person
        'no_match',             // the face is not the employee's
        'engine_unavailable',   // the face engine did not answer: not counted as a failure
    ];

    private function __construct(
        public bool $verified,
        public ?string $reason,
        public ?float $score,
        public ?string $attemptId,
    ) {}

    public static function passed(float $score, ?string $attemptId): self
    {
        return new self(true, null, $score, $attemptId);
    }

    public static function failed(string $reason, ?float $score = null, ?string $attemptId = null): self
    {
        return new self(false, $reason, $score, $attemptId);
    }
}
