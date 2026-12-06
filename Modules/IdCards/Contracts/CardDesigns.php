<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

/** The card design in use, as the card components in the browser draw it. */
interface CardDesigns
{
    /**
     * The active template for an orientation (landscape, portrait), or the
     * active template of any orientation when none is named.
     *
     * @return array<string, mixed>|null
     */
    public function activePresentation(?string $orientation = null): ?array;
}
