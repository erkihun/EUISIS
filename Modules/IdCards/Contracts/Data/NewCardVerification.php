<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\Data;

/** One answer given for a card at a point of service. */
final readonly class NewCardVerification
{
    /** @param  array<string, mixed>  $responsePayload */
    public function __construct(
        public ?string $cardId,
        public string $serviceTypeId,
        public ?string $servicePointId,
        public string $resultCode,
        public bool $allowed,
        public ?string $requestIp,
        public ?string $requestUserAgent,
        public array $responsePayload,
    ) {}
}
