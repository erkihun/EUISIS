<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocument;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocumentType;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileMovement;
use Throwable;

/**
 * The records work on personnel files (ADR 0059): opening files, scanning
 * documents, moving the paper between institutions and closing files. Every
 * step is checked against PersonnelFileAccess by the caller and checked again
 * here where the state decides, and written to the audit log.
 */
class PersonnelFileService
{
    public const DISK = 'local';

    /** @var array<string, string> real MIME type => stored extension (the settings choose which are accepted) */
    public const ALLOWED_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** Employee statuses that mean the person has separated. */
    public const SEPARATED = [EmployeeStatus::Retired, EmployeeStatus::Terminated, EmployeeStatus::Deceased, EmployeeStatus::Transferred];

    public function __construct(
        private readonly PersonnelFileAccess $access,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function open(User $actor, Employee $employee): PersonnelFile
    {
        if (! $this->access->canOpenFor($actor, $employee)) {
            throw ValidationException::withMessages(['employee' => __('personnel_files::messages.errors.cannot_open')]);
        }
        $existing = PersonnelFile::query()->where('employee_id', $employee->id)->first();
        if ($existing !== null) {
            return $existing;
        }
        $custodian = $this->access->currentOrganizationOf($employee) ?? $this->access->lastOrganizationOf($employee);
        if ($custodian === null) {
            throw ValidationException::withMessages(['employee' => __('personnel_files::messages.errors.no_institution')]);
        }

        $file = $this->createNumbered([
            'employee_id' => $employee->id,
            'holder_name' => (string) ($employee->full_name ?: $employee->name_en ?: $employee->employee_number),
            'holder_name_en' => $employee->name_en,
            'holder_employee_number' => $employee->employee_number,
            'status' => PersonnelFileStatus::ACTIVE,
            'custodian_organization_id' => $custodian,
            'last_organization_id' => $custodian,
            'opened_on' => now('Africa/Addis_Ababa')->toDateString(),
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
        $this->audit->execute(AuditEventType::PersonnelFileOpened, $actor, $file, $custodian, null, [
            'file_number' => $file->file_number, 'employee_id' => $employee->id,
        ]);

        return $file;
    }

    /**
     * Opens a file for every employee in the user's scope who has none yet
     * (serving and separated alike, drafts excepted). Returns how many opened.
     */
    /** How many files one click opens: a web request stays short; the rest wait for the next click or the command. */
    public const OPEN_MISSING_PER_REQUEST = 300;

    /**
     * Opens a file for each employee in the actor's scope who has none, at
     * most $limit of them (null: all, for the console command).
     */
    public function openMissing(User $actor, ?int $limit = null): int
    {
        $opened = 0;
        $query = $this->access->constrainEmployees(Employee::query(), $actor)
            ->where('employees.status', '!=', EmployeeStatus::Draft->value)
            ->whereNotIn('employees.id', PersonnelFile::query()->select('employee_id')->whereNotNull('employee_id'))
            ->with('currentAssignment:id,organization_id')
            ->orderBy('employees.id');
        $openEach = function ($employees) use ($actor, $limit, &$opened): bool {
            foreach ($employees as $employee) {
                if ($limit !== null && $opened >= $limit) {
                    return false;
                }
                if (! $this->access->canOpenFor($actor, $employee)) {
                    continue;
                }
                try {
                    $this->open($actor, $employee);
                    $opened++;
                } catch (ValidationException) {
                    // No institution to keep it: left for the records officer to see.
                }
            }

            return true;
        };

        // Returning false from the callback stops the walk once the limit is reached.
        $query->chunkById(200, $openEach, 'employees.id', 'id');

        return $opened;
    }

    /**
     * Registers the file of a person who left before the system existed (or
     * whose paper reached the central unit closed). It starts closed, held by
     * the central unit.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerArchive(User $actor, array $data): PersonnelFile
    {
        $central = $this->access->centralOrganizationId();
        if ($central === null) {
            throw ValidationException::withMessages(['holder_name' => __('personnel_files::messages.errors.no_central')]);
        }
        if (! $this->access->canRegisterArchive($actor)) {
            throw ValidationException::withMessages(['holder_name' => __('personnel_files::messages.errors.forbidden')]);
        }
        $employeeId = $data['employee_id'] ?? null;
        if ($employeeId !== null && PersonnelFile::query()->where('employee_id', $employeeId)->exists()) {
            throw ValidationException::withMessages(['employee_id' => __('personnel_files::messages.errors.already_has_file')]);
        }

        $file = $this->createNumbered([
            'employee_id' => $employeeId,
            'holder_name' => $data['holder_name'],
            'holder_name_en' => $data['holder_name_en'] ?? null,
            'holder_employee_number' => $data['holder_employee_number'] ?? null,
            'status' => PersonnelFileStatus::CLOSED,
            'custodian_organization_id' => $central,
            'last_organization_id' => $data['last_organization_id'] ?? null,
            'opened_on' => now('Africa/Addis_Ababa')->toDateString(),
            'closure_reason' => $data['closure_reason'],
            'closed_on' => $data['closed_on'] ?? null,
            'closure_note' => $data['closure_note'] ?? null,
            'closed_by' => $actor->id,
            'location_room' => $data['location_room'] ?? null,
            'location_shelf' => $data['location_shelf'] ?? null,
            'location_box' => $data['location_box'] ?? null,
            'note' => $data['note'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
        $this->audit->execute(AuditEventType::PersonnelFileArchiveRegistered, $actor, $file, $central, null, [
            'file_number' => $file->file_number, 'holder_name' => $file->holder_name, 'closure_reason' => $file->closure_reason,
        ]);

        return $file;
    }

    /**
     * Stores scanned documents in the file, one row per upload.
     *
     * @param  array<int, UploadedFile>  $uploads
     * @param  array<string, mixed>  $meta  document_type_id, title, reference_number, document_date, page_count, note
     * @return array<int, PersonnelFileDocument>
     */
    public function addDocuments(User $actor, PersonnelFile $file, array $uploads, array $meta): array
    {
        $this->assertEditable($actor, $file);
        $this->assertDocumentRules(PersonnelFileDocumentType::query()->find($meta['document_type_id'] ?? null), $meta);
        $this->assertNoDuplicates($file, $uploads);
        $stored = [];
        $documents = [];
        try {
            DB::transaction(function () use ($actor, $file, $uploads, $meta, &$stored, &$documents): void {
                foreach ($uploads as $upload) {
                    [$path, $row] = $this->store($file, $upload);
                    $stored[] = $path;
                    $documents[] = PersonnelFileDocument::query()->create([
                        ...$row,
                        'personnel_file_id' => $file->id,
                        'document_type_id' => $meta['document_type_id'],
                        // Several files at once each keep their own name as the title when none was given.
                        'title' => ($meta['title'] ?? null) ?: (count($uploads) > 1 ? pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME) : null),
                        'reference_number' => $meta['reference_number'] ?? null,
                        'document_date' => $meta['document_date'] ?? null,
                        'page_count' => $meta['page_count'] ?? null,
                        'note' => $meta['note'] ?? null,
                        'organization_id' => $file->custodian_organization_id,
                        'uploaded_by' => $actor->id,
                    ]);
                }
                $file->forceFill(['updated_by' => $actor->id])->save();
            });
        } catch (Throwable $e) {
            $this->discard($stored);
            throw $e;
        }
        foreach ($documents as $document) {
            $this->audit->execute(AuditEventType::PersonnelFileDocumentAdded, $actor, $document, (string) $file->custodian_organization_id, null, [
                'file_number' => $file->file_number, 'document_type_id' => $document->document_type_id,
                'original_name' => $document->original_name, 'sha256' => $document->sha256,
            ]);
        }

        return $documents;
    }

    /** @param  array<string, mixed>  $meta */
    public function replaceDocument(User $actor, PersonnelFileDocument $old, UploadedFile $upload, array $meta, string $reason): PersonnelFileDocument
    {
        $file = $old->file()->firstOrFail();
        $this->assertEditable($actor, $file);
        if (! $old->isCurrent()) {
            throw ValidationException::withMessages(['file' => __('personnel_files::messages.errors.not_current')]);
        }
        // The rules apply to the document as it will stand: what the form gives, else what the old one had.
        $this->assertDocumentRules(PersonnelFileDocumentType::query()->find(($meta['document_type_id'] ?? null) ?: $old->document_type_id), [
            'reference_number' => ($meta['reference_number'] ?? null) ?: $old->reference_number,
            'document_date' => ($meta['document_date'] ?? null) ?: $old->document_date?->format('Y-m-d'),
            'page_count' => ($meta['page_count'] ?? null) ?: $old->page_count,
        ]);
        $this->assertNoDuplicates($file, [$upload], 'file');
        [$path, $row] = $this->store($file, $upload);
        try {
            $new = DB::transaction(function () use ($actor, $old, $file, $row, $meta, $reason): PersonnelFileDocument {
                $locked = PersonnelFileDocument::query()->whereKey($old->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isCurrent()) {
                    throw ValidationException::withMessages(['file' => __('personnel_files::messages.errors.not_current')]);
                }
                $new = PersonnelFileDocument::query()->create([
                    ...$row,
                    'personnel_file_id' => $file->id,
                    'document_type_id' => $meta['document_type_id'] ?? $locked->document_type_id,
                    'title' => $meta['title'] ?? $locked->title,
                    'reference_number' => $meta['reference_number'] ?? $locked->reference_number,
                    'document_date' => $meta['document_date'] ?? $locked->document_date?->format('Y-m-d'),
                    'page_count' => $meta['page_count'] ?? $locked->page_count,
                    'note' => $reason,
                    'organization_id' => $file->custodian_organization_id,
                    'uploaded_by' => $actor->id,
                ]);
                $locked->forceFill(['superseded_by_id' => $new->id, 'superseded_at' => now()])->save();

                return $new;
            });
        } catch (Throwable $e) {
            $this->discard([$path]);
            throw $e;
        }
        $this->audit->execute(AuditEventType::PersonnelFileDocumentReplaced, $actor, $new, (string) $file->custodian_organization_id,
            ['document_id' => $old->id, 'sha256' => $old->sha256], ['document_id' => $new->id, 'sha256' => $new->sha256], $reason);

        return $new;
    }

    public function removeDocument(User $actor, PersonnelFileDocument $document, string $reason): void
    {
        $file = $document->file()->firstOrFail();
        $this->assertEditable($actor, $file);
        if (! $document->isCurrent()) {
            throw ValidationException::withMessages(['reason' => __('personnel_files::messages.errors.not_current')]);
        }
        $document->forceFill(['removed_at' => now(), 'removed_by' => $actor->id, 'removal_reason' => $reason])->save();
        $this->audit->execute(AuditEventType::PersonnelFileDocumentRemoved, $actor, $document, (string) $file->custodian_organization_id,
            null, ['file_number' => $file->file_number, 'original_name' => $document->original_name], $reason);
    }

    /** Sends the active file to the institution the employee serves now. */
    public function send(User $actor, PersonnelFile $file, ?string $dispatchReference, ?string $note): PersonnelFileMovement
    {
        if (! $this->access->canSend($actor, $file)) {
            throw ValidationException::withMessages(['file' => __('personnel_files::messages.errors.forbidden')]);
        }
        $destination = $this->access->currentOrganizationOf($file->employee);
        if ($destination === null || $destination === (string) $file->custodian_organization_id) {
            throw ValidationException::withMessages(['file' => __('personnel_files::messages.errors.nothing_to_send')]);
        }

        $movement = $this->startMovement($actor, $file, PersonnelFileStatus::MOVEMENT_TRANSFER, $destination, $dispatchReference, $note);
        $this->audit->execute(AuditEventType::PersonnelFileSent, $actor, $movement, (string) $file->custodian_organization_id, null, [
            'file_number' => $file->file_number, 'to_organization_id' => $destination, 'kind' => $movement->kind,
        ]);

        return $movement;
    }

    /**
     * Closes the file. At the central institution it stays there; anywhere
     * else the paper is sent to the central unit.
     *
     * @param  array{closure_reason: string, closed_on: string, closure_note?: ?string, dispatch_reference?: ?string}  $data
     */
    public function close(User $actor, PersonnelFile $file, array $data): ?PersonnelFileMovement
    {
        if (! $this->access->canClose($actor, $file)) {
            throw ValidationException::withMessages(['closure_reason' => __('personnel_files::messages.errors.forbidden')]);
        }
        $central = $this->access->centralOrganizationId();
        if ($central === null) {
            throw ValidationException::withMessages(['closure_reason' => __('personnel_files::messages.errors.no_central')]);
        }
        $this->assertClosable($file, $data, (string) $file->custodian_organization_id !== $central);

        $movement = DB::transaction(function () use ($actor, $file, $data, $central): ?PersonnelFileMovement {
            $locked = PersonnelFile::query()->whereKey($file->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isActive()) {
                throw ValidationException::withMessages(['closure_reason' => __('personnel_files::messages.errors.already_closed')]);
            }
            $locked->forceFill([
                'status' => PersonnelFileStatus::CLOSED,
                'closure_reason' => $data['closure_reason'],
                'closed_on' => $data['closed_on'],
                'closure_note' => $data['closure_note'] ?? null,
                'closed_by' => $actor->id,
                'last_organization_id' => $locked->custodian_organization_id,
                'updated_by' => $actor->id,
            ])->save();
            $file->setRawAttributes($locked->getAttributes(), true);

            return (string) $locked->custodian_organization_id === $central
                ? null
                : $this->startMovement($actor, $locked, PersonnelFileStatus::MOVEMENT_ARCHIVE, $central, $data['dispatch_reference'] ?? null, $data['closure_note'] ?? null);
        });

        $this->audit->execute(AuditEventType::PersonnelFileClosed, $actor, $file, (string) $file->last_organization_id, null, [
            'file_number' => $file->file_number, 'closure_reason' => $file->closure_reason, 'closed_on' => $data['closed_on'],
            'sent_to_central' => $movement !== null,
        ], $data['closure_note'] ?? null);

        return $movement;
    }

    /** @param  array{receive_note?: ?string, location_room?: ?string, location_shelf?: ?string, location_box?: ?string}  $data */
    public function receive(User $actor, PersonnelFileMovement $movement, array $data): void
    {
        if (! $this->access->canReceive($actor, $movement)) {
            throw ValidationException::withMessages(['movement' => __('personnel_files::messages.errors.forbidden')]);
        }
        DB::transaction(function () use ($actor, $movement, $data): void {
            $locked = PersonnelFileMovement::query()->whereKey($movement->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PersonnelFileStatus::IN_TRANSIT) {
                throw ValidationException::withMessages(['movement' => __('personnel_files::messages.errors.not_in_transit')]);
            }
            $locked->forceFill([
                'status' => PersonnelFileStatus::RECEIVED, 'received_at' => now(), 'received_by' => $actor->id,
                'receive_note' => $data['receive_note'] ?? null,
            ])->save();
            PersonnelFile::query()->whereKey($locked->personnel_file_id)->lockForUpdate()->firstOrFail()->forceFill([
                'custodian_organization_id' => $locked->to_organization_id,
                // The paper is on a new shelf now; the old institution's place no longer applies.
                'location_room' => $data['location_room'] ?? null,
                'location_shelf' => $data['location_shelf'] ?? null,
                'location_box' => $data['location_box'] ?? null,
                'updated_by' => $actor->id,
            ])->save();
            $movement->setRawAttributes($locked->getAttributes(), true);
        });
        $this->audit->execute(AuditEventType::PersonnelFileReceived, $actor, $movement, (string) $movement->to_organization_id, null, [
            'personnel_file_id' => $movement->personnel_file_id, 'kind' => $movement->kind, 'from_organization_id' => $movement->from_organization_id,
        ], $data['receive_note'] ?? null);
    }

    /**
     * The sender takes the paper back. A cancelled archive movement leaves the
     * file closed and held by the sender, who sends it again or keeps it.
     */
    public function cancel(User $actor, PersonnelFileMovement $movement, ?string $reason): void
    {
        if (! $this->access->canCancel($actor, $movement)) {
            throw ValidationException::withMessages(['movement' => __('personnel_files::messages.errors.forbidden')]);
        }
        DB::transaction(function () use ($actor, $movement): void {
            $locked = PersonnelFileMovement::query()->whereKey($movement->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PersonnelFileStatus::IN_TRANSIT) {
                throw ValidationException::withMessages(['movement' => __('personnel_files::messages.errors.not_in_transit')]);
            }
            $locked->forceFill(['status' => PersonnelFileStatus::CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => $actor->id])->save();
            $movement->setRawAttributes($locked->getAttributes(), true);
        });
        $this->audit->execute(AuditEventType::PersonnelFileMovementCancelled, $actor, $movement, (string) $movement->from_organization_id, null, [
            'personnel_file_id' => $movement->personnel_file_id, 'kind' => $movement->kind, 'to_organization_id' => $movement->to_organization_id,
        ], $reason);
    }

    /**
     * A closed file whose archive movement was cancelled is sent to the
     * central unit again.
     */
    public function sendToArchive(User $actor, PersonnelFile $file, ?string $dispatchReference, ?string $note): PersonnelFileMovement
    {
        $central = $this->access->centralOrganizationId();
        if ($file->isActive() || ! $this->access->canEdit($actor, $file) || $central === null || (string) $file->custodian_organization_id === $central) {
            throw ValidationException::withMessages(['file' => __('personnel_files::messages.errors.nothing_to_send')]);
        }
        $movement = $this->startMovement($actor, $file, PersonnelFileStatus::MOVEMENT_ARCHIVE, $central, $dispatchReference, $note);
        $this->audit->execute(AuditEventType::PersonnelFileSent, $actor, $movement, (string) $file->custodian_organization_id, null, [
            'file_number' => $file->file_number, 'to_organization_id' => $central, 'kind' => $movement->kind,
        ]);

        return $movement;
    }

    /** @param  array{location_room?: ?string, location_shelf?: ?string, location_box?: ?string, note?: ?string}  $data */
    public function updateDetails(User $actor, PersonnelFile $file, array $data): void
    {
        if (! $this->access->canLocate($actor, $file)) {
            throw ValidationException::withMessages(['location_room' => __('personnel_files::messages.errors.forbidden')]);
        }
        $fields = ['location_room', 'location_shelf', 'location_box', 'note'];
        $before = $file->only($fields);
        $file->forceFill([...array_intersect_key($data, array_flip($fields)), 'updated_by' => $actor->id])->save();
        $this->audit->execute(AuditEventType::PersonnelFileDetailsChanged, $actor, $file, (string) $file->custodian_organization_id, $before, $file->only($fields));
    }

    public function recordView(User $actor, PersonnelFileDocument $document, PersonnelFile $file, bool $download): void
    {
        $this->audit->execute(AuditEventType::PersonnelFileDocumentViewed, $actor, $document, (string) $file->custodian_organization_id, null, [
            'file_number' => $file->file_number, 'document_id' => $document->id, 'download' => $download,
        ]);
    }

    private function assertEditable(User $actor, PersonnelFile $file): void
    {
        if (! $this->access->canEdit($actor, $file)) {
            throw ValidationException::withMessages(['files' => __('personnel_files::messages.errors.forbidden')]);
        }
    }

    private function startMovement(User $actor, PersonnelFile $file, string $kind, string $to, ?string $dispatchReference, ?string $note): PersonnelFileMovement
    {
        if ($this->access->settings()->require_dispatch_reference && trim((string) $dispatchReference) === '') {
            throw ValidationException::withMessages(['dispatch_reference' => __('personnel_files::messages.errors.dispatch_reference_required')]);
        }

        return DB::transaction(function () use ($actor, $file, $kind, $to, $dispatchReference, $note): PersonnelFileMovement {
            PersonnelFile::query()->whereKey($file->id)->lockForUpdate()->firstOrFail();
            if (PersonnelFileMovement::query()->where('personnel_file_id', $file->id)->where('status', PersonnelFileStatus::IN_TRANSIT)->exists()) {
                throw ValidationException::withMessages(['file' => __('personnel_files::messages.errors.already_in_transit')]);
            }

            return PersonnelFileMovement::query()->create([
                'personnel_file_id' => $file->id,
                'kind' => $kind,
                'from_organization_id' => $file->custodian_organization_id,
                'to_organization_id' => $to,
                'status' => PersonnelFileStatus::IN_TRANSIT,
                'dispatch_reference' => $dispatchReference,
                'note' => $note,
                'sent_at' => now(),
                'sent_by' => $actor->id,
            ]);
        });
    }

    /**
     * Checks the upload's real content type and stores it on the private disk.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function store(PersonnelFile $file, UploadedFile $upload): array
    {
        $mime = (string) $upload->getMimeType();
        $extension = in_array($mime, $this->access->settings()->acceptedMimes(), true) ? (self::ALLOWED_TYPES[$mime] ?? null) : null;
        if ($extension === null || ! $upload->isValid()) {
            throw ValidationException::withMessages(['files' => __('personnel_files::messages.errors.bad_type', [
                'name' => $upload->getClientOriginalName(),
                'formats' => strtoupper(implode(', ', $this->access->settings()->formats())),
            ])]);
        }
        $hash = $this->hashOf($upload);
        $path = $upload->storeAs('personnel-files/'.$file->id, Str::uuid()->toString().'.'.$extension, self::DISK);
        if ($path === false || $hash === '') {
            throw ValidationException::withMessages(['files' => __('personnel_files::messages.errors.store_failed')]);
        }

        return [$path, [
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => Str::limit($upload->getClientOriginalName(), 250, ''),
            'mime_type' => $mime,
            'size_bytes' => (int) $upload->getSize(),
            'sha256' => $hash,
        ]];
    }

    /**
     * What the settings and the document type ask of a scanned document.
     *
     * @param  array<string, mixed>  $meta
     */
    private function assertDocumentRules(?PersonnelFileDocumentType $type, array $meta): void
    {
        $errors = [];
        if ($type?->requires_reference && trim((string) ($meta['reference_number'] ?? '')) === '') {
            $errors['reference_number'] = __('personnel_files::messages.errors.reference_required', ['type' => $this->typeName($type)]);
        }
        if ($type?->requires_date && empty($meta['document_date'])) {
            $errors['document_date'] = __('personnel_files::messages.errors.date_required', ['type' => $this->typeName($type)]);
        }
        if ($this->access->settings()->require_page_count && empty($meta['page_count'])) {
            $errors['page_count'] = __('personnel_files::messages.errors.page_count_required');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Refuses a scan the file already holds (same content), or one given
     * twice in the same upload, when the settings say so.
     *
     * @param  array<int, UploadedFile>  $uploads
     */
    private function assertNoDuplicates(PersonnelFile $file, array $uploads, string $field = 'files'): void
    {
        if (! $this->access->settings()->reject_duplicate_scans) {
            return;
        }
        $seen = PersonnelFileDocument::query()->where('personnel_file_id', $file->id)->current()->pluck('sha256')->flip()->all();
        foreach ($uploads as $upload) {
            $hash = $this->hashOf($upload);
            if ($hash !== '' && isset($seen[$hash])) {
                throw ValidationException::withMessages([$field => __('personnel_files::messages.errors.duplicate_scan', ['name' => $upload->getClientOriginalName()])]);
            }
            $seen[$hash] = true;
        }
    }

    /**
     * What a file needs before it is closed: a note when the reason is
     * "other", a dispatch letter when the paper leaves, and the documents the
     * settings ask for.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertClosable(PersonnelFile $file, array $data, bool $paperLeaves): void
    {
        $settings = $this->access->settings();
        $errors = [];
        if (($data['closure_reason'] ?? null) === 'other' && trim((string) ($data['closure_note'] ?? '')) === '') {
            $errors['closure_note'] = __('personnel_files::messages.errors.closure_note_required');
        }
        if ($paperLeaves && $settings->require_dispatch_reference && trim((string) ($data['dispatch_reference'] ?? '')) === '') {
            $errors['dispatch_reference'] = __('personnel_files::messages.errors.dispatch_reference_required');
        }
        if (! empty($data['closed_on']) && $file->employee?->service_start_date !== null && $data['closed_on'] < $file->employee->service_start_date->format('Y-m-d')) {
            $errors['closed_on'] = __('personnel_files::messages.errors.closed_before_hire');
        }
        if ($settings->require_documents_to_close && ! PersonnelFileDocument::query()->where('personnel_file_id', $file->id)->current()->exists()) {
            $errors['closure_reason'] = __('personnel_files::messages.errors.empty_file_cannot_close');
        } elseif ($settings->require_required_types_to_close && ($missing = $file->missingRequiredTypes())->isNotEmpty()) {
            $errors['closure_reason'] = __('personnel_files::messages.errors.required_documents_missing', [
                'types' => $missing->map(fn (PersonnelFileDocumentType $t): string => $this->typeName($t))->implode('፣ '),
            ]);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function typeName(PersonnelFileDocumentType $type): string
    {
        return (string) (app()->getLocale() === 'am' ? ($type->name_am ?: $type->name_en) : ($type->name_en ?: $type->name_am));
    }

    private function hashOf(UploadedFile $upload): string
    {
        $path = (string) $upload->getRealPath();

        return $path !== '' && is_file($path) ? (string) hash_file('sha256', $path) : '';
    }

    /** @param  array<int, string>  $paths */
    private function discard(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /** @param  array<string, mixed>  $attributes */
    private function createNumbered(array $attributes): PersonnelFile
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($attributes): PersonnelFile {
                    $last = PersonnelFile::query()->lockForUpdate()->max('file_number');
                    $next = $last === null ? 1 : ((int) substr((string) $last, 3)) + 1;

                    return PersonnelFile::query()->create([...$attributes, 'file_number' => sprintf('PF-%06d', $next)]);
                });
            } catch (UniqueConstraintViolationException $e) {
                // Two files opened at once took the same number, or the employee got a file meanwhile.
                if ($attempt >= 5 || (isset($attributes['employee_id']) && PersonnelFile::query()->where('employee_id', $attributes['employee_id'])->exists())) {
                    if (isset($attributes['employee_id']) && ($existing = PersonnelFile::query()->where('employee_id', $attributes['employee_id'])->first()) !== null) {
                        return $existing;
                    }
                    throw $e;
                }
            }
        }
    }
}
