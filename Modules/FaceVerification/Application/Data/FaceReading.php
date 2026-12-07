<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Data;

/**
 * What the engine saw in one image. `error` is set when the image could not
 * be read at all; otherwise `faces` says how many faces, and `feature` is set
 * only for exactly one face.
 */
final readonly class FaceReading
{
    /**
     * @param  list<float>|null  $feature  128 numbers, unit length
     * @param  list<string>  $problems  no_face, several_faces, face_too_small, too_dark, too_bright, blurred, no_feature
     */
    public function __construct(
        public ?string $error,
        public int $faces,
        public ?float $yaw,
        public ?array $feature,
        public array $problems,
        public string $fingerprint,
        public ?float $eyeDistance = null,
        public ?float $sharpness = null,
        public ?float $brightness = null,
    ) {}

    /** @param array<string, mixed> $row one reading of the engine's answer */
    public static function fromEngine(array $row): self
    {
        if (isset($row['error'])) {
            return new self((string) $row['error'], 0, null, null, [], '');
        }
        $feature = is_array($row['feature'] ?? null) ? array_values(array_map('floatval', $row['feature'])) : null;

        return new self(
            null,
            (int) ($row['faces'] ?? 0),
            isset($row['yaw']) ? (float) $row['yaw'] : null,
            $feature !== null && count($feature) === 128 ? $feature : null,
            array_values(array_map('strval', is_array($row['problems'] ?? null) ? $row['problems'] : [])),
            (string) ($row['fingerprint'] ?? ''),
            isset($row['eye_distance']) ? (float) $row['eye_distance'] : null,
            isset($row['sharpness']) ? (float) $row['sharpness'] : null,
            isset($row['brightness']) ? (float) $row['brightness'] : null,
        );
    }
}
