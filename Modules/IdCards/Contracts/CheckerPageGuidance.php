<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

/**
 * Extension point (ADR 0056): the administrator-written wording shown around
 * the public ID checker. The application binds it to the public site's
 * content, so this module does not depend on the Public site module.
 */
interface CheckerPageGuidance
{
    /**
     * The visible sections of the checker page, keyed by section key, in display order.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sections(): array;
}
