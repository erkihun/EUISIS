<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use Modules\IdCards\Application\Services\IdCardPngExporter;
use Modules\IdCards\Contracts\CardExports;

final class CardExportCapability implements CardExports
{
    public function __construct(private readonly IdCardPngExporter $png) {}

    public function pngAvailable(): bool
    {
        return $this->png->isAvailable();
    }
}
