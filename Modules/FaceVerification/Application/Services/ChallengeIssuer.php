<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use DateTimeImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;
use Modules\FaceVerification\Contracts\Data\FaceChallenge;

/**
 * Head-turn challenges (ADR 0063 §5). A challenge is kept in the cache for its
 * lifetime and taken out on first use, so it can be answered once only.
 */
class ChallengeIssuer
{
    private const PREFIX = 'face-verification:challenge:';

    public function __construct(
        private readonly Cache $cache,
        private readonly int $ttlSeconds,
    ) {}

    public function issue(): FaceChallenge
    {
        $turns = random_int(0, 1) === 0 ? [FaceChallenge::LEFT, FaceChallenge::RIGHT] : [FaceChallenge::RIGHT, FaceChallenge::LEFT];
        $steps = [FaceChallenge::CENTER, ...$turns, FaceChallenge::CENTER];
        $token = Str::random(48);
        $this->cache->put(self::PREFIX.hash('sha256', $token), $steps, $this->ttlSeconds);

        return new FaceChallenge($token, $steps, new DateTimeImmutable('+'.$this->ttlSeconds.' seconds'));
    }

    /** @return list<string>|null the steps, or null when unknown, expired or already used */
    public function take(string $token): ?array
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }
        $key = self::PREFIX.hash('sha256', $token);
        // add() is atomic: of two requests racing with one token, only one gets past here.
        if (! $this->cache->add($key.':used', 1, $this->ttlSeconds)) {
            return null;
        }
        $steps = $this->cache->pull($key);

        return is_array($steps) ? array_values($steps) : null;
    }
}
