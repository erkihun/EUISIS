<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

/** What the server can export cards as (production readiness check). */
interface CardExports
{
    public function pngAvailable(): bool;
}
