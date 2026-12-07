<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Contracts\Data;

use DateTimeImmutable;

/**
 * A single-use head-turn challenge (ADR 0063 §5). The caller shows the steps
 * in order and sends one frame per step with the token.
 */
final readonly class FaceChallenge
{
    public const CENTER = 'center';

    public const LEFT = 'left';

    public const RIGHT = 'right';

    /** @param list<string> $steps center, then left/right in a random order, then center */
    public function __construct(
        public string $token,
        public array $steps,
        public DateTimeImmutable $expiresAt,
    ) {}

    /** @return array{token: string, steps: list<string>, expires_at: string} */
    public function toArray(): array
    {
        return ['token' => $this->token, 'steps' => $this->steps, 'expires_at' => $this->expiresAt->format(DATE_ATOM)];
    }
}
