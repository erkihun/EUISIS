<?php

declare(strict_types=1);

namespace App\Actions\Organizations;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\HierarchyVersionStatus;
use App\Models\HierarchyVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends the published structure version back to draft (ADR 0041), a Super
 * Admin correction for a version published by mistake or too early.
 *
 * Publishing archived the version that was in force before; that version is
 * put back in force, so the structure people work under never becomes a draft
 * someone is still editing. With no earlier version the structure falls back
 * to the latest draft, as it did before anything was published.
 */
readonly class ReturnHierarchyVersionToDraftAction
{
    public function __construct(
        private WriteAuditLogAction $writeAuditLogAction,
    ) {}

    public function execute(HierarchyVersion $version, User $actor): HierarchyVersion
    {
        if (! $actor->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'status' => __('hierarchy-versions.return_to_draft_super_admin_only'),
            ]);
        }

        if ($version->status !== HierarchyVersionStatus::Published) {
            throw ValidationException::withMessages([
                'status' => __('hierarchy-versions.only_published_can_return_to_draft'),
            ]);
        }

        return DB::transaction(function () use ($version, $actor): HierarchyVersion {
            $oldValues = $version->toArray();

            $restored = $this->previousVersion($version);

            if ($restored !== null) {
                $restoredOld = $restored->toArray();
                $restored->update(['status' => HierarchyVersionStatus::Published, 'effective_to' => null]);

                $this->writeAuditLogAction->execute(
                    AuditEventType::HierarchyVersionUpdated,
                    $actor,
                    $restored,
                    oldValues: $restoredOld,
                    newValues: $restored->fresh()?->toArray(),
                    reason: 'Back in force: version '.$version->version_name.' was returned to draft.',
                );
            }

            $version->update([
                'status' => HierarchyVersionStatus::Draft,
                'approved_by' => null,
                'approval_date' => null,
            ]);

            $this->writeAuditLogAction->execute(
                AuditEventType::HierarchyVersionReturnedToDraft,
                $actor,
                $version,
                oldValues: $oldValues,
                newValues: $version->fresh()?->toArray(),
                reason: $restored !== null ? 'Version '.$restored->version_name.' is back in force.' : null,
            );

            return $version->fresh();
        });
    }

    /**
     * The version this one replaced: published before it (it has an approval
     * date, which a draft archived by hand never has) and closed the day
     * before this one took effect.
     */
    private function previousVersion(HierarchyVersion $version): ?HierarchyVersion
    {
        if ($version->effective_from === null) {
            return null;
        }

        return HierarchyVersion::query()
            ->whereKeyNot($version->id)
            ->where('status', HierarchyVersionStatus::Archived)
            ->whereNotNull('approval_date')
            ->whereDate('effective_to', $version->effective_from->copy()->subDay()->toDateString())
            ->latest('approval_date')
            ->first();
    }
}
