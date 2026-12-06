<?php

declare(strict_types=1);

namespace Modules\Transfer\Application\Actions;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\TransferStatus;
use App\Models\EmployeeTransfer;
use App\Models\User;
use App\Services\Positions\PositionCapacityService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Transfer\Application\Services\CanonicalTransferCreationService;
use Modules\Transfer\Contracts\Data\TransferApplicationStatus;
use Modules\Transfer\Domain\Enums\TransferApprovalStatus;
use Modules\Transfer\Domain\Enums\TransferApprovalType;
use Modules\Transfer\Domain\Models\TransferAnnouncement;
use Modules\Transfer\Domain\Models\TransferAnnouncementPosition;
use Modules\Transfer\Domain\Models\TransferApplication;
use Modules\Transfer\Domain\Models\TransferApproval;
use Modules\Transfer\Domain\Models\TransferScreeningReview;
use Modules\Transfer\Domain\Models\TransferSetting;

readonly class SelectTransferCandidateAction
{
    public function __construct(
        private WriteAuditLogAction $writeAuditLogAction,
        private CanonicalTransferCreationService $canonicalTransfers,
    ) {}

    public function execute(
        TransferApplication $application,
        User $actor,
        ?string $notes = null,
        ?string $effectiveDate = null,
    ): TransferApplication {
        if (! in_array($application->status, [
            TransferApplicationStatus::UnderReview,
            TransferApplicationStatus::Verified,
        ], true)) {
            throw new DomainException('Application must be under review or verified before selection.');
        }

        $settings = TransferSetting::current();

        return DB::transaction(function () use ($application, $actor, $notes, $settings, $effectiveDate): TransferApplication {
            $application = TransferApplication::query()->lockForUpdate()->findOrFail($application->id);
            if (! in_array($application->status, [
                TransferApplicationStatus::UnderReview,
                TransferApplicationStatus::Verified,
            ], true)) {
                throw new DomainException('Application must be under review or verified before selection.');
            }
            $this->assertCanBeSelected($application);

            $application->update([
                'status' => TransferApplicationStatus::Selected->value,
                'selected_at' => now(),
                'selected_by' => $actor->id,
                'effective_date' => $effectiveDate ?? $application->effective_date ?? now()->toDateString(),
            ]);

            TransferScreeningReview::query()->create([
                'transfer_application_id' => $application->id,
                'reviewer_id' => $actor->id,
                'action' => 'selected',
                'notes' => $notes,
            ]);

            // Determine next status based on required approvals
            $nextStatus = $this->determineApprovalChainEntry($settings);
            $application->update([
                'status' => $nextStatus->value,
                'approved_at' => $nextStatus === TransferApplicationStatus::Approved ? now() : null,
            ]);

            // Create pending approval records based on settings
            $this->createApprovalRecords($application, $settings);

            if ($nextStatus === TransferApplicationStatus::Approved) {
                $this->canonicalTransfers->create($application, $actor);
            }

            $this->writeAuditLogAction->execute(
                AuditEventType::TransferApplicationSelected,
                $actor,
                $application->fresh(),
                $application->releasing_organization_id,
                newValues: $application->fresh()->toArray(),
            );

            return $application->fresh();
        });
    }

    /**
     * Selection is the point where a candidate takes one of the advertised
     * seats, so the seat rules are enforced here rather than only at
     * implementation: the destination must be open for assignment (ADR 0055),
     * no more candidates than advertised vacancies, and one transfer at a time
     * per employee.
     */
    private function assertCanBeSelected(TransferApplication $application): void
    {
        $announcement = TransferAnnouncement::query()->lockForUpdate()->findOrFail($application->announcement_id);
        $line = $application->announcement_position_id === null
            ? null
            : TransferAnnouncementPosition::query()->find($application->announcement_position_id);
        $positionId = $line?->position_id ?? $announcement->position_id;

        if ($positionId !== null
            && app(PositionCapacityService::class)->placementRefusal($positionId) === 'validation.position_locked') {
            throw new DomainException(__('transfers.positionLocked'));
        }

        $vacancies = (int) ($line?->vacancy_count ?? $announcement->number_of_vacancies ?? 1);
        $taken = TransferApplication::query()
            ->where('announcement_id', $announcement->id)
            ->when(
                $line !== null,
                fn ($q) => $q->where('announcement_position_id', $line->id),
                fn ($q) => $q->whereNull('announcement_position_id'),
            )
            ->whereKeyNot($application->id)
            ->whereIn('status', self::seatHoldingStatuses())
            ->count();
        if ($taken >= max(1, $vacancies)) {
            throw new DomainException(__('transfers.noSlotsLeft'));
        }

        $otherApplication = TransferApplication::query()
            ->where('employee_id', $application->employee_id)
            ->whereKeyNot($application->id)
            ->whereIn('status', array_filter(
                self::seatHoldingStatuses(),
                fn (string $status) => $status !== TransferApplicationStatus::Transferred->value,
            ))
            ->exists();
        $otherTransfer = EmployeeTransfer::query()
            ->where('employee_id', $application->employee_id)
            ->where(fn ($q) => $q->whereNull('transfer_application_id')
                ->orWhere('transfer_application_id', '!=', $application->id))
            ->whereIn('status', [
                TransferStatus::Draft,
                TransferStatus::Submitted,
                TransferStatus::CurrentOrganizationConfirmed,
                TransferStatus::ReceivingOrganizationConfirmed,
                TransferStatus::Approved,
            ])
            ->exists();
        if ($otherApplication || $otherTransfer) {
            throw new DomainException(__('transfers.employeeHasActiveTransfer'));
        }
    }

    /** @return list<string> statuses in which an application holds an advertised seat */
    public static function seatHoldingStatuses(): array
    {
        return [
            TransferApplicationStatus::Selected->value,
            TransferApplicationStatus::ReleasePending->value,
            TransferApplicationStatus::ReceivingPending->value,
            TransferApplicationStatus::FinalApprovalPending->value,
            TransferApplicationStatus::Approved->value,
            TransferApplicationStatus::ImplementationFailed->value,
            TransferApplicationStatus::Transferred->value,
        ];
    }

    private function determineApprovalChainEntry(TransferSetting $settings): TransferApplicationStatus
    {
        if ($settings->releasing_consent_required) {
            return TransferApplicationStatus::ReleasePending;
        }
        if ($settings->receiving_consent_required) {
            return TransferApplicationStatus::ReceivingPending;
        }
        if ($settings->final_approval_required) {
            return TransferApplicationStatus::FinalApprovalPending;
        }

        return TransferApplicationStatus::Approved;
    }

    private function createApprovalRecords(TransferApplication $application, TransferSetting $settings): void
    {
        if ($settings->releasing_consent_required) {
            TransferApproval::query()->create([
                'transfer_application_id' => $application->id,
                'approval_type' => TransferApprovalType::Release->value,
                'status' => TransferApprovalStatus::Pending->value,
            ]);
        }
        if ($settings->receiving_consent_required) {
            TransferApproval::query()->create([
                'transfer_application_id' => $application->id,
                'approval_type' => TransferApprovalType::Receiving->value,
                'status' => TransferApprovalStatus::Pending->value,
            ]);
        }
        if ($settings->final_approval_required) {
            TransferApproval::query()->create([
                'transfer_application_id' => $application->id,
                'approval_type' => TransferApprovalType::Final->value,
                'status' => TransferApprovalStatus::Pending->value,
            ]);
        }
    }
}
