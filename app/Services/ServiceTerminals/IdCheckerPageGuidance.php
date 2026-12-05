<?php

declare(strict_types=1);

namespace App\Services\ServiceTerminals;

use Modules\IdCards\Contracts\CheckerPageGuidance;
use Modules\PublicSite\Contracts\PublicSitePages;

/**
 * The public ID checker's guidance comes from Public Site Management → Verify.
 * This class is the one place that knows both modules (ADR 0056).
 */
final class IdCheckerPageGuidance implements CheckerPageGuidance
{
    public function __construct(private readonly PublicSitePages $pages) {}

    public function sections(): array
    {
        return $this->pages->sections(PublicSitePages::PAGE_VERIFY);
    }
}
