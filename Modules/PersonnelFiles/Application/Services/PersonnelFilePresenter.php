<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Application\Services;

use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocument;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocumentType;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileMovement;

/**
 * Turns personnel files into page data, and answers "what needs doing"
 * (ADR 0059): files to send, to close, on their way, and still empty.
 */
class PersonnelFilePresenter
{
    public const DUTIES = ['to_send', 'to_close', 'in_transit', 'overdue', 'incomplete', 'empty'];

    public function __construct(private readonly PersonnelFileAccess $access) {}

    /** @return array{name_en: ?string, name_am: ?string}|null */
    public function organization(?Organization $organization): ?array
    {
        return $organization === null ? null : ['id' => (string) $organization->id, 'name_en' => $organization->name_en, 'name_am' => $organization->name_am];
    }

    /** @return array{id: string, name_en: ?string, name_am: ?string}|null */
    public function unit(?OrganizationUnit $unit): ?array
    {
        return $unit === null ? null : ['id' => (string) $unit->id, 'name_en' => $unit->name_en, 'name_am' => $unit->name_am];
    }

    /** Narrows a file query to one duty. */
    public function applyDuty(Builder $query, string $duty): Builder
    {
        $separated = array_map(static fn ($status): string => $status->value, PersonnelFileService::SEPARATED);
        $inTransit = fn ($q) => $q->select(DB::raw(1))->from('personnel_file_movements')
            ->whereColumn('personnel_file_movements.personnel_file_id', 'personnel_files.id')
            ->where('personnel_file_movements.status', PersonnelFileStatus::IN_TRANSIT);

        return match ($duty) {
            'to_send' => $query->where('personnel_files.status', PersonnelFileStatus::ACTIVE)
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('employees')
                    ->join('employee_assignments', 'employee_assignments.id', '=', 'employees.current_assignment_id')
                    ->whereColumn('employees.id', 'personnel_files.employee_id')
                    ->whereColumn('employee_assignments.organization_id', '!=', 'personnel_files.custodian_organization_id')
                    ->whereNotIn('employees.status', $separated))
                ->whereNotExists($inTransit),
            'to_close' => $query->where('personnel_files.status', PersonnelFileStatus::ACTIVE)
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('employees')
                    ->whereColumn('employees.id', 'personnel_files.employee_id')
                    ->whereIn('employees.status', $separated))
                ->whereNotExists($inTransit),
            'in_transit' => $query->whereExists($inTransit),
            'overdue' => $query->whereExists(fn ($q) => $inTransit($q)
                ->where('personnel_file_movements.sent_at', '<', now()->subDays($this->access->settings()->transit_overdue_days))),
            // Active files lacking a document of a required type in use.
            'incomplete' => $query->where('personnel_files.status', PersonnelFileStatus::ACTIVE)
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('personnel_file_document_types')
                    ->where('personnel_file_document_types.is_required', true)->where('personnel_file_document_types.is_active', true)
                    ->whereNotExists(fn ($d) => $d->select(DB::raw(1))->from('personnel_file_documents')
                        ->whereColumn('personnel_file_documents.personnel_file_id', 'personnel_files.id')
                        ->whereColumn('personnel_file_documents.document_type_id', 'personnel_file_document_types.id')
                        ->whereNull('personnel_file_documents.superseded_by_id')->whereNull('personnel_file_documents.removed_at'))),
            'empty' => $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('personnel_file_documents')
                ->whereColumn('personnel_file_documents.personnel_file_id', 'personnel_files.id')
                ->whereNull('personnel_file_documents.superseded_by_id')->whereNull('personnel_file_documents.removed_at')),
            default => $query,
        };
    }

    /** @return array<string, mixed> one row of the file list */
    public function row(PersonnelFile $file): array
    {
        $employee = $file->employee;
        $current = $employee?->currentAssignment?->organization;
        $movement = $file->openMovement();
        $separated = $employee !== null && in_array($employee->status, PersonnelFileService::SEPARATED, true);

        return [
            'id' => (string) $file->id,
            'file_number' => $file->file_number,
            'holder_name' => $file->holder_name,
            'holder_name_en' => $file->holder_name_en,
            'employee_number' => $employee?->employee_number ?? $file->holder_employee_number,
            'employee_id' => $employee?->id,
            'status' => $file->status,
            'closure_reason' => $file->closure_reason,
            'custodian' => $this->organization($file->custodian),
            'serving_at' => $this->organization($current),
            'documents_count' => (int) ($file->documents_count ?? 0),
            'in_transit' => $movement === null ? null : [
                'kind' => $movement->kind,
                'to' => $this->organization($movement->toOrganization),
            ],
            'to_send' => $movement === null && $file->isActive() && $current !== null && ! $separated
                && (string) $current->id !== (string) $file->custodian_organization_id,
            'to_close' => $movement === null && $file->isActive() && $separated,
        ];
    }

    /** @return array<string, mixed> the whole file for its page */
    public function file(PersonnelFile $file, User $user, bool $withHistory): array
    {
        $file->loadMissing(['custodian', 'lastOrganization', 'employee.currentAssignment.organization', 'employee.currentAssignment.position']);
        $employee = $file->employee;
        $movement = $file->openMovement();

        $documents = PersonnelFileDocument::query()->where('personnel_file_id', $file->id)
            ->when(! $withHistory, fn (Builder $q) => $q->current())
            ->with(['type:id,code,name_en,name_am,is_confidential', 'uploader:id,name', 'remover:id,name'])
            ->orderByRaw('document_date is null')->orderByDesc('document_date')->orderByDesc('created_at')
            ->get();

        $movements = PersonnelFileMovement::query()->where('personnel_file_id', $file->id)
            ->with(['fromOrganization:id,name_en,name_am', 'toOrganization:id,name_en,name_am', 'sender:id,name', 'receiver:id,name'])
            ->orderByDesc('sent_at')->get();

        return [
            ...$this->row($file->loadCount(['documents as documents_count' => fn (Builder $q) => $q->current()])),
            'opened_on' => $file->opened_on?->format('Y-m-d'),
            'closed_on' => $file->closed_on?->format('Y-m-d'),
            'closure_note' => $file->closure_note,
            'last_organization' => $this->organization($file->lastOrganization),
            'location' => ['room' => $file->location_room, 'shelf' => $file->location_shelf, 'box' => $file->location_box],
            'note' => $file->note,
            'employee' => $employee === null ? null : [
                'id' => (string) $employee->id,
                'status' => $employee->status?->value,
                'position' => $employee->currentAssignment?->position === null ? null
                    : ['name_en' => $employee->currentAssignment->position->title_en, 'name_am' => $employee->currentAssignment->position->title_am],
            ],
            'open_movement' => $movement === null ? null : $this->movement($movement->loadMissing(['fromOrganization', 'toOrganization', 'sender:id,name'])),
            'documents' => $documents->map(fn (PersonnelFileDocument $document): array => [
                ...$this->document($document),
                'can_open' => $this->access->canOpenDocument($user, $file, $document),
            ])->all(),
            'missing_required' => $file->isActive()
                ? $file->missingRequiredTypes()->map(fn (PersonnelFileDocumentType $t): array => ['id' => (string) $t->id, 'name_en' => $t->name_en, 'name_am' => $t->name_am])->all()
                : [],
            'movements' => $movements->map(fn (PersonnelFileMovement $m): array => $this->movement($m))->all(),
            'can' => [
                'edit' => $this->access->canEdit($user, $file),
                'send' => $this->access->canSend($user, $file) && $this->row($file)['to_send'],
                'close' => $this->access->canClose($user, $file),
                'send_to_archive' => ! $file->isActive() && $movement === null && $this->access->canEdit($user, $file)
                    && $this->access->centralOrganizationId() !== null && (string) $file->custodian_organization_id !== $this->access->centralOrganizationId(),
                'locate' => $this->access->canLocate($user, $file),
                'receive' => $movement !== null && $this->access->canReceive($user, $movement),
                'cancel' => $movement !== null && $this->access->canCancel($user, $movement),
                'history' => $user->can('personnel_files.manage') || $this->access->seesAll($user),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function document(PersonnelFileDocument $document): array
    {
        return [
            'id' => (string) $document->id,
            'type' => $document->type === null ? null : ['id' => (string) $document->type->id, 'code' => $document->type->code, 'name_en' => $document->type->name_en, 'name_am' => $document->type->name_am],
            'confidential' => (bool) $document->type?->is_confidential,
            'title' => $document->title,
            'reference_number' => $document->reference_number,
            'document_date' => $document->document_date?->format('Y-m-d'),
            'page_count' => $document->page_count,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'size_bytes' => (int) $document->size_bytes,
            'note' => $document->note,
            'uploaded_by' => $document->uploader?->name,
            'uploaded_at' => $document->created_at?->toIso8601String(),
            'state' => $document->removed_at !== null ? 'removed' : ($document->superseded_by_id !== null ? 'replaced' : 'current'),
            'removed_by' => $document->remover?->name,
            'removal_reason' => $document->removal_reason,
        ];
    }

    /** @return array<string, mixed> */
    public function movement(PersonnelFileMovement $movement): array
    {
        return [
            'id' => (string) $movement->id,
            'kind' => $movement->kind,
            'status' => $movement->status,
            'from' => $this->organization($movement->fromOrganization),
            'to' => $this->organization($movement->toOrganization),
            'dispatch_reference' => $movement->dispatch_reference,
            'note' => $movement->note,
            'sent_at' => $movement->sent_at?->toIso8601String(),
            'sent_by' => $movement->sender?->name,
            'received_at' => $movement->received_at?->toIso8601String(),
            'received_by' => $movement->receiver?->name,
            'receive_note' => $movement->receive_note,
            'cancelled_at' => $movement->cancelled_at?->toIso8601String(),
            'overdue' => $movement->isOverdue($this->access->settings()->transit_overdue_days),
        ];
    }

    /** @return array<int, array<string, mixed>> the active document types, for forms */
    public function documentTypes(bool $includeInactive = false): array
    {
        return PersonnelFileDocumentType::query()
            ->when(! $includeInactive, fn (Builder $q) => $q->where('is_active', true))
            ->orderBy('sort_order')->orderBy('name_en')->get()
            ->map(fn (PersonnelFileDocumentType $type): array => [
                'id' => (string) $type->id, 'code' => $type->code, 'name_en' => $type->name_en, 'name_am' => $type->name_am,
                'sort_order' => $type->sort_order, 'is_active' => $type->is_active, 'is_required' => $type->is_required,
                'is_confidential' => $type->is_confidential, 'requires_reference' => $type->requires_reference, 'requires_date' => $type->requires_date,
            ])->all();
    }
}
