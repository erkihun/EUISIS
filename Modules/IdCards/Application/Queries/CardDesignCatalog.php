<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use Modules\IdCards\Application\Services\IdCardTemplateService;
use Modules\IdCards\Contracts\CardDesigns;

final class CardDesignCatalog implements CardDesigns
{
    public function __construct(private readonly IdCardTemplateService $templates) {}

    public function activePresentation(?string $orientation = null): ?array
    {
        $template = $this->templates->active($orientation);

        return $template === null ? null : $this->templates->presentation($template);
    }
}
