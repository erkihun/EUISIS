<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use Modules\IdCards\Application\Services\IdCardQrCodeRenderer;
use Modules\IdCards\Contracts\QrCodeImages;

final class QrCodeImageRenderer implements QrCodeImages
{
    public function __construct(private readonly IdCardQrCodeRenderer $renderer) {}

    public function svgDataUri(string $url, int $pixelSize = 96): string
    {
        return $this->renderer->asSvgDataUri($url, $pixelSize);
    }

    public function pngBytes(string $url, int $scale = 10): string
    {
        return $this->renderer->asPngBytes($url, $scale);
    }
}
