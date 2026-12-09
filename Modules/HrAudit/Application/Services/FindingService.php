<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\User;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\HrAudit\Application\Support\NumberSeries;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditAttachment;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementCheck;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditFindingEvent;
use Modules\HrAudit\Domain\Models\HrAuditObservation;
use Throwable;

/**
 * The life of a finding (ADR 0070):
 *
 *   draft ──issue──▶ issued ──answer──▶ responded ──accept plan──▶ action ──report done──▶ implemented ──confirm──▶ closed
 *                      ▲                    │                        ▲                          │
 *                      └──── send back ─────┘                        └────── send back ─────────┘
 *   issued / responded / action / implemented ──withdraw──▶ withdrawn
 *
 * The auditors write, review and confirm; the institution answers and
 * corrects. Every step moves the state with a guarded update, so two people
 * acting at once cannot both win, and every step is kept as an event and in
 * the audit log.
 */
class FindingService
{
    public const DISK = 'local';

    /** @var array<string, string> real content type => stored extension */
    public const ALLOWED_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public const MAX_FILES_PER_STEP = 5;

    public const MAX_FILES_PER_FINDING = 40;

    public function __construct(
        private readonly HrAuditAccess $access,
        private readonly WriteAuditLogAction $audit,
        private readonly HrAuditNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function draft(User $actor, HrAuditEngagement $engagement, array $data, array $files = [], ?HrAuditObservation $observation = null): HrAuditFinding
    {
        $this->must($this->access->canWorkOn($actor, $engagement), 'finding', 'not_allowed');
        if (! $engagement->isRunning()) {
            $this->fail('finding', 'engagement_not_running');
        }
        $values = $this->findingValues($actor, $engagement, $data);
        $this->checkFiles($files, 0);

        $finding = DB::transaction(function () use ($actor, $engagement, $values, $files, $observation): HrAuditFinding {
            $finding = NumberSeries::create(HrAuditFinding::class, 'HF', [
                ...$values, 'engagement_id' => $engagement->id, 'organization_id' => $engagement->organization_id,
                'status' => HrAuditStatus::FINDING_DRAFT, 'created_by' => $actor->id, 'updated_by' => $actor->id,
                'repeat_of_id' => $this->earlierFinding($engagement, $values['source_code'] ?? null),
            ]);
            $this->event($finding, 'drafted', null, HrAuditStatus::FINDING_DRAFT, HrAuditStatus::SIDE_AUDITOR, $actor);
            if ($observation !== null) {
                $changed = HrAuditObservation::query()->whereKey($observation->id)->where('status', HrAuditStatus::OBSERVATION_OPEN)->update([
                    'status' => HrAuditStatus::OBSERVATION_CONVERTED, 'finding_id' => $finding->id, 'decided_by' => $actor->id, 'decided_at' => now(), 'updated_at' => now(),
                ]);
                if ($changed === 0) {
                    $this->fail('observation', 'observation_not_open');
                }
            }
            // Last: nothing after this can fail and leave files behind.
            $this->store($actor, $finding, HrAuditStatus::SIDE_AUDITOR, $files);

            return $finding;
        });
        $this->audit->execute(AuditEventType::HrAuditFindingDrafted, $actor, $finding, (string) $finding->organization_id, null, [
            'number' => $finding->number, 'engagement' => $engagement->number, 'severity' => $finding->severity, 'area' => $finding->area,
        ]);
        if ($observation !== null) {
            $this->audit->execute(AuditEventType::HrAuditObservationConverted, $actor, $observation, (string) $finding->organization_id, null, [
                'rule' => $observation->rule_code, 'finding' => $finding->number,
            ]);
        }

        return $finding;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function redraft(User $actor, HrAuditFinding $finding, array $data, array $files = []): HrAuditFinding
    {
        $this->must($this->access->canAuditFinding($actor, $finding), 'finding', 'not_allowed');
        if (! $finding->isDraft()) {
            $this->fail('finding', 'finding_not_draft');
        }
        $values = $this->findingValues($actor, $finding->engagement, $data);
        $this->checkFiles($files, $finding->attachments()->count());

        DB::transaction(function () use ($actor, $finding, $values, $files): void {
            $changed = HrAuditFinding::query()->whereKey($finding->id)->where('status', HrAuditStatus::FINDING_DRAFT)
                ->update([...$values, 'repeat_of_id' => $this->earlierFinding($finding->engagement, $values['source_code'] ?? null), 'updated_by' => $actor->id, 'updated_at' => now()]);
            if ($changed === 0) {
                $this->fail('finding', 'finding_not_draft');
            }
            $this->store($actor, $finding, HrAuditStatus::SIDE_AUDITOR, $files);
        });
        $finding->refresh();
        $this->audit->execute(AuditEventType::HrAuditFindingChanged, $actor, $finding, (string) $finding->organization_id, null, [
            'number' => $finding->number, 'severity' => $finding->severity,
        ]);

        return $finding;
    }

    /** A draft written by mistake is thrown away; an issued finding never is (it is withdrawn, with a reason). */
    public function discard(User $actor, HrAuditFinding $finding): void
    {
        $this->must($this->access->canAuditFinding($actor, $finding), 'finding', 'not_allowed');
        $paths = $finding->attachments()->get(['disk', 'path']);

        DB::transaction(function () use ($finding): void {
            // An observation that became this draft is an observation again.
            HrAuditObservation::query()->where('finding_id', $finding->id)->where('status', HrAuditStatus::OBSERVATION_CONVERTED)->update([
                'status' => HrAuditStatus::OBSERVATION_OPEN, 'finding_id' => null, 'decided_by' => null, 'decided_at' => null, 'updated_at' => now(),
            ]);
            $deleted = HrAuditFinding::query()->whereKey($finding->id)->where('status', HrAuditStatus::FINDING_DRAFT)->delete();
            if ($deleted === 0) {
                $this->fail('finding', 'finding_not_draft');
            }
        });
        foreach ($paths as $file) {
            Storage::disk($file->disk)->delete($file->path);
        }
        $this->audit->execute(AuditEventType::HrAuditFindingDiscarded, $actor, null, (string) $finding->organization_id, null, [
            'number' => $finding->number, 'title' => $finding->title,
        ]);
    }

    /** A finding written after the audit was reported goes to the institution on its own. */
    public function issue(User $actor, HrAuditFinding $finding, string $responseDueOn): HrAuditFinding
    {
        $engagement = $finding->engagement;
        $this->must($engagement !== null && $this->access->canLead($actor, $engagement) && ! $this->access->isSubject($actor, $finding), 'finding', 'not_allowed');
        if (! $engagement->isReported()) {
            $this->fail('finding', 'issue_needs_report');
        }
        if ($responseDueOn <= $this->today()) {
            $this->fail('response_due_on', 'due_date_must_be_future');
        }
        $this->move($finding, [HrAuditStatus::FINDING_DRAFT], HrAuditStatus::FINDING_ISSUED, [
            'issued_at' => now(), 'response_due_on' => $responseDueOn, 'updated_by' => $actor->id,
        ], 'issued', HrAuditStatus::SIDE_AUDITOR, $actor, null);
        $this->audit->execute(AuditEventType::HrAuditFindingIssued, $actor, $finding, (string) $finding->organization_id, null, [
            'number' => $finding->number, 'response_due_on' => $responseDueOn,
        ]);
        $this->notifier->toInstitution($finding, 'finding_issued');

        return $finding;
    }

    /**
     * The institution answers: it accepts the finding and gives its
     * correction plan, or disputes it and says why.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function respond(User $actor, HrAuditFinding $finding, array $data, array $files = []): HrAuditFinding
    {
        $this->must($this->access->canRespond($actor, $finding), 'finding', 'not_allowed');
        $accepted = $data['response_decision'] === HrAuditStatus::RESPONSE_ACCEPTED;
        if ($accepted) {
            foreach (['action_plan', 'action_owner', 'action_due_on'] as $field) {
                if (trim((string) ($data[$field] ?? '')) === '') {
                    $this->fail($field, 'action_plan_required');
                }
            }
            if ($data['action_due_on'] < $this->today()) {
                $this->fail('action_due_on', 'action_due_past');
            }
        }
        $this->checkFiles($files, $finding->attachments()->count());

        DB::transaction(function () use ($actor, $finding, $data, $accepted, $files): void {
            $this->move($finding, [HrAuditStatus::FINDING_ISSUED], HrAuditStatus::FINDING_RESPONDED, [
                'response_decision' => $data['response_decision'], 'response_text' => $data['response_text'],
                'action_plan' => $accepted ? $data['action_plan'] : null,
                'action_owner' => $accepted ? $data['action_owner'] : null,
                'action_due_on' => $accepted ? $data['action_due_on'] : null,
                'responded_by' => $actor->id, 'responded_at' => now(), 'updated_by' => $actor->id,
            ], 'responded', HrAuditStatus::SIDE_INSTITUTION, $actor, $data['response_text']);
            $this->store($actor, $finding, HrAuditStatus::SIDE_INSTITUTION, $files);
        });
        $this->audit->execute(AuditEventType::HrAuditFindingResponded, $actor, $finding, (string) $finding->organization_id, null, [
            'number' => $finding->number, 'decision' => $data['response_decision'],
        ]);
        $this->notifier->toAuditTeam($finding, 'finding_responded');

        return $finding;
    }

    /**
     * The auditors read the answer: accept the correction plan, send the
     * answer back, or withdraw the finding because the dispute holds.
     *
     * @param  array{outcome: string, note?: ?string}  $data
     */
    public function reviewResponse(User $actor, HrAuditFinding $finding, array $data): HrAuditFinding
    {
        $this->must($this->access->canAuditFinding($actor, $finding), 'finding', 'not_allowed');
        $note = trim((string) ($data['note'] ?? ''));
        $outcome = $data['outcome'];

        if ($outcome === 'accept') {
            if ($finding->response_decision !== HrAuditStatus::RESPONSE_ACCEPTED) {
                $this->fail('outcome', 'accept_needs_plan');
            }
            $this->move($finding, [HrAuditStatus::FINDING_RESPONDED], HrAuditStatus::FINDING_ACTION, [
                'review_note' => $note === '' ? null : $note, 'updated_by' => $actor->id,
            ], 'plan_accepted', HrAuditStatus::SIDE_AUDITOR, $actor, $note === '' ? null : $note);
            $kind = 'plan_accepted';
        } elseif ($outcome === 'return') {
            if ($note === '') {
                $this->fail('note', 'note_required');
            }
            $this->move($finding, [HrAuditStatus::FINDING_RESPONDED], HrAuditStatus::FINDING_ISSUED, [
                'review_note' => $note, 'response_due_on' => $this->daysFromToday($this->access->settings()->response_days), 'updated_by' => $actor->id,
            ], 'response_returned', HrAuditStatus::SIDE_AUDITOR, $actor, $note);
            $kind = 'response_returned';
        } else {
            return $this->withdraw($actor, $finding, $note);
        }
        $this->audit->execute(AuditEventType::HrAuditFindingResponseReviewed, $actor, $finding, (string) $finding->organization_id, null, [
            'number' => $finding->number, 'outcome' => $outcome,
        ]);
        $this->notifier->toInstitution($finding, $kind);

        return $finding;
    }

    /**
     * The institution reports the correction done, with what it did.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function implement(User $actor, HrAuditFinding $finding, string $note, array $files = []): HrAuditFinding
    {
        $this->must($this->access->canRespond($actor, $finding), 'finding', 'not_allowed');
        $this->checkFiles($files, $finding->attachments()->count());

        DB::transaction(function () use ($actor, $finding, $note, $files): void {
            $this->move($finding, [HrAuditStatus::FINDING_ACTION], HrAuditStatus::FINDING_IMPLEMENTED, [
                'implementation_note' => $note, 'implemented_by' => $actor->id, 'implemented_at' => now(), 'updated_by' => $actor->id,
            ], 'implemented', HrAuditStatus::SIDE_INSTITUTION, $actor, $note);
            $this->store($actor, $finding, HrAuditStatus::SIDE_INSTITUTION, $files);
        });
        $this->audit->execute(AuditEventType::HrAuditFindingImplemented, $actor, $finding, (string) $finding->organization_id, null, ['number' => $finding->number]);
        $this->notifier->toAuditTeam($finding, 'finding_implemented');

        return $finding;
    }

    /**
     * The auditors look at the correction: confirm it and close the finding,
     * or send it back with what is still missing and a new date.
     *
     * @param  array{outcome: string, note?: ?string, action_due_on?: ?string}  $data
     */
    public function verify(User $actor, HrAuditFinding $finding, array $data): HrAuditFinding
    {
        $this->must($this->access->canAuditFinding($actor, $finding), 'finding', 'not_allowed');
        // Whoever reported the correction for the institution does not also confirm it.
        if ($finding->implemented_by !== null && (int) $finding->implemented_by === (int) $actor->id) {
            $this->fail('finding', 'verify_own_report');
        }
        $note = trim((string) ($data['note'] ?? ''));

        if ($data['outcome'] === 'confirm') {
            $this->move($finding, [HrAuditStatus::FINDING_IMPLEMENTED], HrAuditStatus::FINDING_CLOSED, [
                'closure_note' => $note === '' ? null : $note, 'closed_by' => $actor->id, 'closed_at' => now(), 'updated_by' => $actor->id,
            ], 'closed', HrAuditStatus::SIDE_AUDITOR, $actor, $note === '' ? null : $note);
            $kind = 'finding_closed';
        } else {
            if ($note === '') {
                $this->fail('note', 'note_required');
            }
            $due = (string) ($data['action_due_on'] ?? '');
            if ($due === '' || $due < $this->today()) {
                $this->fail('action_due_on', 'action_due_past');
            }
            $this->move($finding, [HrAuditStatus::FINDING_IMPLEMENTED], HrAuditStatus::FINDING_ACTION, [
                'review_note' => $note, 'action_due_on' => $due, 'updated_by' => $actor->id,
            ], 'correction_returned', HrAuditStatus::SIDE_AUDITOR, $actor, $note);
            $kind = 'correction_returned';
        }
        $this->audit->execute(AuditEventType::HrAuditFindingVerified, $actor, $finding, (string) $finding->organization_id, null, [
            'number' => $finding->number, 'outcome' => $data['outcome'],
        ]);
        $this->notifier->toInstitution($finding, $kind);

        return $finding;
    }

    /** An issued finding that should not stand is withdrawn with the reason; it stays on record. */
    public function withdraw(User $actor, HrAuditFinding $finding, string $reason): HrAuditFinding
    {
        $engagement = $finding->engagement;
        $this->must($engagement !== null && $this->access->canLead($actor, $engagement) && ! $this->access->isSubject($actor, $finding), 'finding', 'withdraw_needs_lead');
        if (trim($reason) === '') {
            $this->fail('note', 'note_required');
        }
        $this->move($finding, HrAuditStatus::FINDING_OPEN, HrAuditStatus::FINDING_WITHDRAWN, [
            'closure_note' => $reason, 'closed_by' => $actor->id, 'closed_at' => now(), 'updated_by' => $actor->id,
        ], 'withdrawn', HrAuditStatus::SIDE_AUDITOR, $actor, $reason);
        $this->audit->execute(AuditEventType::HrAuditFindingWithdrawn, $actor, $finding, (string) $finding->organization_id, null, [
            'number' => $finding->number,
        ], $reason);
        $this->notifier->toInstitution($finding, 'finding_withdrawn');

        return $finding;
    }

    /** The side of a finding the user stands on when opening an attachment. */
    public function recordAttachmentView(User $actor, HrAuditAttachment $attachment): void
    {
        $this->audit->execute(AuditEventType::HrAuditAttachmentViewed, $actor, $attachment, (string) $attachment->finding?->organization_id, null, [
            'finding' => $attachment->finding?->number, 'name' => $attachment->original_name,
        ]);
    }

    public function today(): string
    {
        return now('Africa/Addis_Ababa')->toDateString();
    }

    public function daysFromToday(int $days): string
    {
        return now('Africa/Addis_Ababa')->addDays($days)->toDateString();
    }

    /**
     * Moves a finding from one of the states it must be in to the next, and
     * writes the event. Refuses when someone else moved it first.
     *
     * @param  array<int, string>  $from
     * @param  array<string, mixed>  $values
     */
    private function move(HrAuditFinding $finding, array $from, string $to, array $values, string $event, string $side, User $actor, ?string $note): void
    {
        $before = $finding->status;
        DB::transaction(function () use ($finding, $from, $to, $values, $event, $side, $actor, $note, $before): void {
            $changed = HrAuditFinding::query()->whereKey($finding->id)->whereIn('status', $from)
                ->update([...$values, 'status' => $to, 'updated_at' => now()]);
            if ($changed === 0) {
                $this->fail('finding', 'finding_state_changed');
            }
            $this->event($finding, $event, $before, $to, $side, $actor, $note);
        });
        $finding->refresh();
    }

    private function event(HrAuditFinding $finding, string $event, ?string $from, ?string $to, string $side, User $actor, ?string $note = null): void
    {
        HrAuditFindingEvent::query()->create([
            'finding_id' => $finding->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'note' => $note,
            'side' => $side, 'actor_id' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function findingValues(User $actor, HrAuditEngagement $engagement, array $data): array
    {
        $employee = null;
        if (($data['employee_id'] ?? null) !== null) {
            $employee = Employee::query()->find($data['employee_id']);
            if ($employee === null || ! $this->access->employeeBelongsTo((string) $employee->id, (string) $engagement->organization_id)) {
                $this->fail('employee_id', 'employee_not_of_institution');
            }
            if ($actor->employee_id !== null && (string) $actor->employee_id === (string) $employee->id) {
                $this->fail('employee_id', 'own_record');
            }
        }
        $check = null;
        if (($data['check_id'] ?? null) !== null) {
            $check = HrAuditEngagementCheck::query()->whereKey($data['check_id'])->where('engagement_id', $engagement->id)->first();
            if ($check === null) {
                $this->fail('check_id', 'check_not_of_engagement');
            }
        }

        return [
            'area' => $data['area'], 'severity' => $data['severity'], 'title' => $data['title'], 'condition' => $data['condition'],
            'criteria' => $data['criteria'] ?? null, 'cause' => $data['cause'] ?? null, 'effect' => $data['effect'] ?? null,
            'recommendation' => $data['recommendation'],
            'employee_id' => $employee?->id,
            'employee_number' => $employee?->employee_number,
            'employee_name' => $employee === null ? null : (string) ($employee->full_name ?: $employee->name_en ?: $employee->employee_number),
            'check_id' => $check?->id,
            'source_code' => $check?->code ?? (isset($data['source_code']) && $data['source_code'] !== '' ? (string) $data['source_code'] : null),
        ];
    }

    /**
     * The same thing found before in the same institution, in an earlier
     * audit: the finding it repeats (the latest), or null.
     */
    private function earlierFinding(?HrAuditEngagement $engagement, ?string $sourceCode): ?string
    {
        if ($engagement === null || $sourceCode === null) {
            return null;
        }
        $id = HrAuditFinding::query()->where('organization_id', $engagement->organization_id)->where('source_code', $sourceCode)
            ->where('engagement_id', '!=', $engagement->id)
            ->whereNotIn('status', [HrAuditStatus::FINDING_DRAFT, HrAuditStatus::FINDING_WITHDRAWN])
            ->orderByDesc('issued_at')->value('id');

        return $id === null ? null : (string) $id;
    }

    /** @param array<int, UploadedFile> $files */
    private function checkFiles(array $files, int $held): void
    {
        if ($files === []) {
            return;
        }
        if (count($files) > self::MAX_FILES_PER_STEP) {
            throw ValidationException::withMessages(['files' => __('hr_audit::messages.errors.too_many_files', ['max' => self::MAX_FILES_PER_STEP])]);
        }
        if ($held + count($files) > self::MAX_FILES_PER_FINDING) {
            throw ValidationException::withMessages(['files' => __('hr_audit::messages.errors.finding_files_full', ['max' => self::MAX_FILES_PER_FINDING])]);
        }
        $maxBytes = $this->access->settings()->max_upload_mb * 1048576;
        foreach ($files as $file) {
            // The content decides the type, never the name or what the browser said.
            if (! $file->isValid() || ! isset(self::ALLOWED_TYPES[$this->realType($file)])) {
                $this->fail('files', 'file_type');
            }
            if ($file->getSize() > $maxBytes || $file->getSize() < 1) {
                throw ValidationException::withMessages(['files' => __('hr_audit::messages.errors.file_size', ['max' => $this->access->settings()->max_upload_mb])]);
            }
        }
    }

    /**
     * Stores the files on the private disk under a name the server makes.
     * Called inside the caller's transaction: if a later step fails, the
     * files already written are removed again.
     *
     * @param  array<int, UploadedFile>  $files
     */
    private function store(User $actor, HrAuditFinding $finding, string $side, array $files): void
    {
        $written = [];
        try {
            foreach ($files as $file) {
                $mime = $this->realType($file);
                $path = sprintf('hr-audit/%s/%s.%s', $finding->id, Str::uuid(), self::ALLOWED_TYPES[$mime]);
                Storage::disk(self::DISK)->put($path, (string) file_get_contents($file->getRealPath()));
                $written[] = $path;
                $attachment = HrAuditAttachment::query()->create([
                    'finding_id' => $finding->id, 'side' => $side, 'disk' => self::DISK, 'path' => $path,
                    'original_name' => Str::limit(basename((string) $file->getClientOriginalName()), 250, ''), 'mime_type' => $mime,
                    'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'uploaded_by' => $actor->id,
                ]);
                $this->audit->execute(AuditEventType::HrAuditAttachmentAdded, $actor, $attachment, (string) $finding->organization_id, null, [
                    'finding' => $finding->number, 'name' => $attachment->original_name, 'side' => $side,
                ]);
            }
        } catch (Throwable $exception) {
            foreach ($written as $path) {
                Storage::disk(self::DISK)->delete($path);
            }
            throw $exception;
        }
    }

    /** The type the bytes of the file say it is: never its name, never what the browser sent. */
    private function realType(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        return $path === false ? '' : (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
    }

    private function must(bool $allowed, string $field, string $error): void
    {
        if (! $allowed) {
            $this->fail($field, $error);
        }
    }

    private function fail(string $field, string $error): never
    {
        throw ValidationException::withMessages([$field => __("hr_audit::messages.errors.{$error}")]);
    }
}
