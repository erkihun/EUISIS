<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

/** The result of checking one answered challenge: the front features, or why it failed. */
final readonly class CaptureOutcome
{
    /**
     * @param  list<list<float>>  $fronts
     * @param  list<array<string, float|null>>  $quality
     */
    private function __construct(
        public ?string $reason,
        public array $fronts,
        public array $quality,
    ) {}

    /**
     * @param  list<list<float>>  $fronts
     * @param  list<array<string, float|null>>  $quality
     */
    public static function passed(array $fronts, array $quality): self
    {
        return new self(null, $fronts, $quality);
    }

    public static function failed(string $reason): self
    {
        return new self($reason, [], []);
    }

    public function ok(): bool
    {
        return $this->reason === null;
    }
}
