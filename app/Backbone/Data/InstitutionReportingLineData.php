<?php

declare(strict_types=1);

namespace App\Backbone\Data;

/**
 * One reporting line that crosses from one institution to another: from an
 * office or work unit of the source institution to an institution, office or
 * unit of the target institution.
 */
final readonly class InstitutionReportingLineData
{
    public function __construct(
        public string $id,
        /** organization_unit | institution_office */
        public string $sourceType,
        public string $sourceId,
        public ?string $sourceCode,
        public ?string $sourceNameEn,
        public ?string $sourceNameAm,
        public string $sourceOrganizationUuid,
        /** reports_to, oversight, … (OrganizationRelationshipType) */
        public string $relationshipType,
        /** The type's name in the current language. */
        public string $relationshipLabel,
        /** organization | organization_unit | institution_office */
        public string $targetType,
        public string $targetId,
        public ?string $targetCode,
        public ?string $targetNameEn,
        public ?string $targetNameAm,
        public string $targetOrganizationUuid,
        public bool $isPrimary,
        public string $status = 'active',
        public ?string $effectiveFrom = null,
        public ?string $effectiveTo = null,
    ) {}

    public function crossesInstitutions(): bool
    {
        return $this->targetOrganizationUuid !== '' && $this->targetOrganizationUuid !== $this->sourceOrganizationUuid;
    }
}
