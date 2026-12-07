<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use Modules\FaceVerification\Application\Data\FaceReading;
use Modules\FaceVerification\Application\Ports\FaceEngine;
use Modules\FaceVerification\Contracts\Data\FaceChallenge;

/**
 * Checks one answered challenge (ADR 0063 §5) and returns the front-facing
 * features, or the reason it fails. Used by enrolment and by verification, so
 * nobody can be enrolled from a photo either.
 *
 * Head turn is the engine's yaw ratio: the nose's sideways offset from the
 * middle of the eyes divided by the eye distance; positive is a turn to the
 * person's own left.
 */
class CaptureAnalyzer
{
    /** A front frame must look at the camera. */
    public const FRONT_MAX_YAW = 0.15;

    /** A turn must be at least this far, in the asked direction. */
    public const TURN_MIN_YAW = 0.20;

    /** The two front frames must be clearly the same face. */
    public const FRONTS_MIN_SIMILARITY = 0.50;

    /** A turned face looks less like the front face, but never like a stranger. */
    public const TURN_MIN_SIMILARITY = 0.30;

    private const MAX_FRAME_BYTES = 2 * 1024 * 1024;

    public function __construct(private readonly FaceEngine $engine) {}

    /**
     * @param  list<string>  $steps
     * @param  list<string>  $frames  raw image bytes, one per step
     *
     * @throws \Modules\FaceVerification\Application\Exceptions\FaceEngineUnavailable
     */
    public function analyze(array $steps, array $frames): CaptureOutcome
    {
        if (count($frames) !== count($steps) || $frames === []) {
            return CaptureOutcome::failed('frames_invalid');
        }
        foreach ($frames as $frame) {
            if (! self::isImage($frame)) {
                return CaptureOutcome::failed('frames_invalid');
            }
        }

        $readings = $this->engine->analyze($frames);

        foreach ($readings as $reading) {
            if ($reading->error !== null) {
                return CaptureOutcome::failed('frames_invalid');
            }
            if ($reading->faces === 0) {
                return CaptureOutcome::failed('no_face');
            }
            if ($reading->faces > 1) {
                return CaptureOutcome::failed('several_faces');
            }
            if ($reading->feature === null || $reading->yaw === null) {
                return CaptureOutcome::failed('no_face');
            }
        }

        // The same picture twice is not a live person.
        $fingerprints = array_map(static fn (FaceReading $r): string => $r->fingerprint, $readings);
        if (count(array_unique($fingerprints)) !== count($fingerprints)) {
            return CaptureOutcome::failed('liveness_failed');
        }

        $fronts = [];
        $turns = [];
        foreach ($steps as $i => $step) {
            $reading = $readings[$i];
            if ($step === FaceChallenge::CENTER) {
                if (array_intersect($reading->problems, ['face_too_small', 'too_dark', 'too_bright', 'blurred']) !== []) {
                    return CaptureOutcome::failed('poor_image');
                }
                if (abs($reading->yaw) > self::FRONT_MAX_YAW) {
                    return CaptureOutcome::failed('liveness_failed');
                }
                $fronts[] = $reading->feature;

                continue;
            }
            $turned = $step === FaceChallenge::LEFT ? $reading->yaw >= self::TURN_MIN_YAW : $reading->yaw <= -self::TURN_MIN_YAW;
            if (! $turned) {
                return CaptureOutcome::failed('liveness_failed');
            }
            $turns[] = $reading->feature;
        }
        if ($fronts === [] || $turns === []) {
            return CaptureOutcome::failed('frames_invalid');
        }

        // One person throughout: no swapping faces between steps.
        foreach ($fronts as $i => $front) {
            foreach (array_slice($fronts, $i + 1) as $other) {
                if (FaceMath::similarity($front, $other) < self::FRONTS_MIN_SIMILARITY) {
                    return CaptureOutcome::failed('not_same_person');
                }
            }
        }
        $reference = FaceMath::mean($fronts);
        foreach ($turns as $turn) {
            if (FaceMath::similarity($reference, $turn) < self::TURN_MIN_SIMILARITY) {
                return CaptureOutcome::failed('not_same_person');
            }
        }

        $quality = [];
        foreach ($steps as $i => $step) {
            if ($step === FaceChallenge::CENTER) {
                $quality[] = ['eye_distance' => $readings[$i]->eyeDistance, 'sharpness' => $readings[$i]->sharpness, 'brightness' => $readings[$i]->brightness];
            }
        }

        return CaptureOutcome::passed($fronts, $quality);
    }

    /** JPEG, PNG or WebP by their first bytes, and not too large. */
    public static function isImage(string $bytes): bool
    {
        $length = strlen($bytes);
        if ($length < 100 || $length > self::MAX_FRAME_BYTES) {
            return false;
        }

        return str_starts_with($bytes, "\xFF\xD8\xFF")
            || str_starts_with($bytes, "\x89PNG\r\n\x1A\n")
            || (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP');
    }
}
