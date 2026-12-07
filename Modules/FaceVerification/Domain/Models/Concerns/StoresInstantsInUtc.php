<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Domain\Models\Concerns;

use Illuminate\Support\Facades\Date;

/**
 * Every moment is stored in UTC (ADR 0062). The application sets its runtime
 * timezone from a system setting (Africa/Addis_Ababa in production), and
 * Eloquent by default writes a date in whatever zone the object carries and
 * reads a stored value in the runtime zone: a check-in at 08:40 in Addis
 * Ababa would come back three hours off. These two methods pin both
 * directions; a date-only value is a civil date and is left as it is.
 */
trait StoresInstantsInUtc
{
    /** Anything but a bare civil date is converted to UTC before it is written. */
    public function fromDateTime($value)
    {
        if (empty($value) || (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1)) {
            return $value;
        }

        return $this->asDateTime($value)->setTimezone('UTC')->format($this->getDateFormat());
    }

    /** A stored value carries no zone: it is UTC, not the application's runtime timezone. */
    protected function asDateTime($value)
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2}(\.\d+)?)?$/', $value) === 1) {
            return Date::parse($value, 'UTC');
        }

        return parent::asDateTime($value);
    }
}
