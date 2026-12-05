<?php

declare(strict_types=1);

namespace Modules\Transfer\Application\Actions;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Transfer\Application\Services\CanonicalTransferCreationService;
use Modules\Transfer\Contracts\Data\TransferApplicationStatus;
use Modules\Transfer\Domain\Enums\TransferApprovalStatus;
use Modules\Transfer\Domain\Enums\TransferApprovalType;
use Modules\Transfer\Domain\Models\TransferApplication;
use Modules\Transfer\Domain\Models\TransferApproval;

readonly class ApproveTransferApprovalAction
{
    public function __construct(
        private WriteAuditLogAction $writeAuditLogAction,
        private CanonicalTransferCreationService $canonicalTransfers,
    ) {}

    public function execute(TransferApproval $approval, User $actor): TransferApproval
    {
        if (! $approval->isPending()) {
            throw new DomainException('This approval has already been decided.');
        }

        return DB::transaction(function () use ($approval, $actor): TransferApproval {
            $approval = TransferApproval::query()->lockForUpdate()->findOrFail($approval->id);
            if (! $approval->isPending()) {
                throw new DomainException('This approval has already been decided.');
            }
            // The application must still be waiting at this approval's stage.
            RejectTransferApprovalAction::assertAtStage(
                $approval,
                $approval->transferApplication()->lockForUpdate()->firstOrFail(),
            );

            $approval->update([
                'status' => TransferApprovalStatus::Approved->value,
                'approver_id' => $actor->id,
                'decided_at' => now(),
            ]);

            $application = $approval->transferApplication()->lockForUpdate()->firstOrFail();

            $auditEvent = match ($approval->approval_type) {
                TransferApprovalType::Release => AuditEventType::TransferReleaseApproved,
                TransferApprovalType::Receiving => AuditEventType::TransferReceivingApproved,
                TransferApprovalType::Final => AuditEventType::TransferFinalApproved,
            };

            $this->writeAuditLogAction->execute(
                $auditEvent,
                $actor,
                $application,
                $actor->organizationScopes()->first()?->organization_id,
                newValues: $approval->toArray(),
            );

            // Advance application status based on what's next in the chain
            $nextStatus = self::nextStatus($application);
            $application->update(['status' => $nextStatus->value]);

            // Approval is not implementation.  Capacity and assignment state are
            // rechecked by the separately authorized implementation operation.
            if ($nextStatus === TransferApplicationStatus::Approved) {
                $application->update(['approved_at' => now()]);
                $this->createCanonicalTransfer($application, $actor);
            }

            return $approval->fresh();
        });
    }

    /**
     * The next stage comes from the approval rows created when the candidate
     * was selected, never from the settings as they are today: a settings
     * change mid-way would otherwise send the application to a stage with no
     * approval row (stuck for good) or skip a row that stays pending.
     */
    public static function nextStatus(TransferApplication $application): TransferApplicationStatus
    {
        $pending = TransferApproval::query()
            ->where('transfer_application_id', $application->id)
            ->where('status', TransferApprovalStatus::Pending->value)
            ->pluck('approval_type')
            ->map(fn ($type) => $type instanceof TransferApprovalType ? $type : TransferApprovalType::from($type));

        foreach ([
            TransferApprovalType::Release->value => TransferApplicationStatus::ReleasePending,
            TransferApprovalType::Receiving->value => TransferApplicationStatus::ReceivingPending,
            TransferApprovalType::Final->value => TransferApplicationStatus::FinalApprovalPending,
        ] as $type => $status) {
            if ($pending->contains(fn (TransferApprovalType $p) => $p->value === $type)) {
                return $status;
            }
        }

        return TransferApplicationStatus::Approved;
    }

    /**
     * Selection/approval creates the HR movement record, never an assignment.
     * The unique transfer_application_id constraint makes retries idempotent.
     */
    private function createCanonicalTransfer(TransferApplication $application, User $actor): void
    {
        $this->canonicalTransfers->create($application, $actor);
    }
}
