<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

use Modules\IdCards\Contracts\Data\NewCardVerification;

/**
 * The record of every time a card was checked for a service (owner command).
 * The service that made the check writes its answer here; refusals too.
 */
interface CardVerificationLog
{
    public function record(NewCardVerification $verification): void;
}
