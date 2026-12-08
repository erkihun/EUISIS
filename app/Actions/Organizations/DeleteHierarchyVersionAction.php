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
 * Removes a structure version that was archived and never held a relationship.
 * A version with relationships is history and stays; so does one an employee
 * assignment still points at.
 */
readonly class DeleteHierarchyVersionAction
{
    public function __construct(private WriteAuditLogAction $writeAuditLogAction) {}

    public static function isDeletable(HierarchyVersion $version): bool
    {
        return $version->status === HierarchyVersionStatus::Archived
            && ! $version->edges()->exists();
    }

    public function execute(HierarchyVersion $version, User $actor): void
    {
        if (! self::isDeletable($version)) {
            throw ValidationException::withMessages([
                'status' => __('hierarchy-versions.only_empty_archived_can_be_deleted'),
            ]);
        }

        if (DB::table('employee_assignments')->where('hierarchy_version_id', $version->getKey())->exists()) {
            throw ValidationException::withMessages([
                'status' => __('hierarchy-versions.delete_blocked_by_assignments'),
            ]);
        }

        DB::transaction(function () use ($version, $actor): void {
            $oldValues = $version->toArray();

            // No relationship means no path either; a stray row would block the delete.
            $version->closurePaths()->delete();

            $this->writeAuditLogAction->execute(
                AuditEventType::HierarchyVersionDeleted,
                $actor,
                $version,
                oldValues: $oldValues,
            );

            $version->delete();
        });
    }
}
