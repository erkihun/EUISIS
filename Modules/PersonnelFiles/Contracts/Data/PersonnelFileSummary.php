<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Contracts\Data;

/** What the employee page shows of an employee's personnel file. */
final readonly class PersonnelFileSummary
{
    public function __construct(
        public string $id,
        public string $fileNumber,
        public string $status,
        public int $documentCount,
        public bool $inTransit,
        public ?string $custodianNameEn,
        public ?string $custodianNameAm,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'file_number' => $this->fileNumber,
            'status' => $this->status,
            'document_count' => $this->documentCount,
            'in_transit' => $this->inTransit,
            'custodian' => ['name_en' => $this->custodianNameEn, 'name_am' => $this->custodianNameAm],
        ];
    }
}
