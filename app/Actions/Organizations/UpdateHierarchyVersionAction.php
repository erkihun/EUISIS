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

readonly class UpdateHierarchyVersionAction
{
    public function __construct(private WriteAuditLogAction $writeAuditLogAction) {}

    public function execute(array $attributes, HierarchyVersion $version, User $actor): HierarchyVersion
    {
        // A draft and the published version can be edited (ADR 0053).
        if (! $version->status->isEditable()) {
            throw ValidationException::withMessages([
                'status' => __('hierarchy-versions.archived_cannot_be_edited'),
            ]);
        }

        return DB::transaction(function () use ($attributes, $version, $actor): HierarchyVersion {
            $oldValues = $version->toArray();
            $replaced = $version->status === HierarchyVersionStatus::Published
                ? $this->replacedVersion($version)
                : null;

            $version->update([
                'version_name' => $attributes['version_name'],
                'notes' => $attributes['notes'] ?? null,
                'source_document' => $attributes['source_document'] ?? null,
                'effective_from' => $attributes['effective_from'],
                'effective_to' => $attributes['effective_to'] ?? null,
            ]);

            $this->keepReplacedVersionInStep($version, $replaced, $actor);

            $this->writeAuditLogAction->execute(
                AuditEventType::HierarchyVersionUpdated,
                $actor,
                $version,
                oldValues: $oldValues,
                newValues: $version->fresh()?->toArray(),
            );

            return $version->fresh();
        });
    }

    /**
     * The version the published one replaced was closed the day before it
     * took effect. When the published version's start date moves, that closing
     * date moves with it, so the two periods never overlap or leave a gap and
     * "return to draft" (ADR 0041) still finds the version to bring back.
     */
    private function keepReplacedVersionInStep(HierarchyVersion $version, ?HierarchyVersion $replaced, User $actor): void
    {
        if ($replaced === null || $version->effective_from === null) {
            return;
        }

        $closesOn = $version->effective_from->copy()->subDay();

        if ($replaced->effective_to?->toDateString() === $closesOn->toDateString()) {
            return;
        }

        if ($replaced->effective_from !== null && $closesOn->lt($replaced->effective_from)) {
            throw ValidationException::withMessages([
                'effective_from' => __('hierarchy-versions.effective_before_replaced_version', [
                    'date' => $replaced->effective_from->toDateString(),
                ]),
            ]);
        }

        $replacedOld = $replaced->toArray();
        $replaced->update(['effective_to' => $closesOn->toDateString()]);

        $this->writeAuditLogAction->execute(
            AuditEventType::HierarchyVersionUpdated,
            $actor,
            $replaced,
            oldValues: $replacedOld,
            newValues: $replaced->fresh()?->toArray(),
            reason: 'Closing date follows the new start date of version '.$version->version_name.'.',
        );
    }

    private function replacedVersion(HierarchyVersion $version): ?HierarchyVersion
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
