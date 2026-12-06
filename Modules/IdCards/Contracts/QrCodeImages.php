<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

/**
 * QR symbols for links other modules print or show (feedback QR pages, the
 * employee profile). The card's own QR, with its payload rules, stays inside
 * the module.
 */
interface QrCodeImages
{
    /** An SVG data URI of the symbol for this URL. */
    public function svgDataUri(string $url, int $pixelSize = 96): string;

    /** The symbol as PNG bytes, for downloads. */
    public function pngBytes(string $url, int $scale = 10): string;
}
