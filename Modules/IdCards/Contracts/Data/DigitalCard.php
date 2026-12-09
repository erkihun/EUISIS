<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\Data;

/**
 * The holder's own card as pictures for their screen: both faces as they are
 * printed, and the card's QR large enough to scan from a phone.
 */
final readonly class DigitalCard
{
    public function __construct(
        public string $cardNumber,
        public string $orientation,
        public string $frontImage,
        public string $backImage,
        public string $qrImage,
        public string $verificationUrl,
    ) {}
}
