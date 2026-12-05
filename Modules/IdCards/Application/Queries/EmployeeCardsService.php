<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use App\Models\Employee;
use Modules\IdCards\Application\Services\IdCardFieldImpactService;
use Modules\IdCards\Application\Services\IdCardSnapshotComparisonService;
use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Contracts\Data\EmployeeCardSummary;
use Modules\IdCards\Contracts\EmployeeCards;
use Modules\IdCards\Domain\Models\CardRequest;
use Modules\IdCards\Domain\Models\IdCard;

final class EmployeeCardsService implements EmployeeCards
{
    public function __construct(
        private readonly IdCardFieldImpactService $impact,
        private readonly IdCardSnapshotComparisonService $comparison,
    ) {}

    public function current(string $employeeId): ?EmployeeCardSummary
    {
        $card = IdCard::query()->where('employee_id', $employeeId)->where('is_current', true)->first();
        if ($card === null) {
            return null;
        }
        $latest = $this->impact->latest($card);

        return new EmployeeCardSummary(
            cardNumber: (string) $card->card_number,
            status: $card->status?->value,
            isActive: $card->status === CardStatus::Active,
            issuedAt: $card->issued_at?->toDateString(),
            activatedAt: $card->activated_at?->toDateString(),
            expiresAt: $card->expires_at?->toDateString(),
            reprintRequired: (bool) $card->reprint_required,
            reprintReasons: array_values($card->reprint_reasons ?? []),
            printedFields: $latest?->rendered_fields ?? [],
            snapshotAvailable: $latest !== null,
        );
    }

    public function reviewPrintedDetails(string $employeeId): void
    {
        $employee = Employee::query()->find($employeeId);
        if ($employee !== null) {
            $this->comparison->evaluate($employee);
        }
    }

    public function requestReprint(string $employeeId, string $assignmentId, string $requestedByUserId, string $reason, bool $approved): void
    {
        CardRequest::query()->create([
            'employee_id' => $employeeId,
            'assignment_id' => $assignmentId,
            'requested_by' => $requestedByUserId,
            'reason' => $reason,
            // A requested reprint enters the card queue as submitted, the state the
            // card-request screens and dashboard count as awaiting verification.
            'status' => $approved ? CardRequestStatus::Approved : CardRequestStatus::Submitted,
        ]);
    }

    public function auditSubjects(string $employeeId): array
    {
        $ids = IdCard::query()->where('employee_id', $employeeId)->pluck('id')->map(fn ($id): string => (string) $id)->all();

        // Audit rows name the class as it was when they were written.
        return [
            IdCard::class => $ids,
            (new IdCard)->getMorphClass() => $ids,
        ];
    }
}
