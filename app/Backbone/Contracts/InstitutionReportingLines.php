<?php

declare(strict_types=1);

namespace App\Backbone\Contracts;

use App\Backbone\Data\InstitutionReportingLineData;

/**
 * The reporting lines kept on the "Reporting lines" page (/reporting-lines):
 * a line runs from an institution office or a work unit to an institution, an
 * office or a unit, with a relationship type. This contract answers only for
 * the lines that cross from one institution to another.
 */
interface InstitutionReportingLines
{
    /**
     * Lines in force on the date (today when null) whose source belongs to one
     * of these institutions (every institution when null) and whose target
     * lies in a different institution.
     *
     * @param  list<string>|null  $organizationUuids
     * @return list<InstitutionReportingLineData>
     */
    public function crossing(?array $organizationUuids, ?string $onDate = null): array;
}
