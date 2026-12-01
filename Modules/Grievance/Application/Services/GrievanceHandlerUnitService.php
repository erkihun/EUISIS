<?php

declare(strict_types=1);

namespace Modules\Grievance\Application\Services;

use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Legal\StatutoryCommitteeRules;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Grievance\Domain\Enums\GrievanceUnitEndReason;
use Modules\Grievance\Domain\Enums\GrievanceUnitResponsibility;
use Modules\Grievance\Domain\Models\GrievanceHandlerUnit;
use Modules\Grievance\Domain\Models\GrievanceHandlerUnitMember;

/**
 * Grievance Teams and Directorates (ADR 0029): designate an existing
 * organization unit, and name its members with their Regulation 201/2018
 * responsibility and a signature. Nothing in the organization structure is
 * created; terms are ended, never deleted.
 */
final class GrievanceHandlerUnitService
{
    public function __construct(
        private readonly GrievanceHandlerRegistry $handlers,
        private readonly GrievanceCaseAccessService $access,
        private readonly OrganizationScopeService $scope,
        private readonly GrievanceAudit $audit,
    ) {}

    // ── Designation ──────────────────────────────────────────────────────────

    /** @param  array{organization_unit_id: string, kind: string, description_en?: string|null, description_am?: string|null}  $data */
    public function designate(User $actor, array $data): GrievanceHandlerUnit
    {
        $unit = OrganizationUnit::query()->find($data['organization_unit_id']);
        if ($unit === null || ($unit->status?->value ?? $unit->status) !== 'active') {
            throw ValidationException::withMessages(['organization_unit_id' => __('grievances.errors.handler_inactive')]);
        }
        $this->assertManage($actor, (string) $unit->organization_id);
        if (! in_array($data['kind'], GrievanceHandlerUnit::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => __('validation.in', ['attribute' => 'kind'])]);
        }
        if (GrievanceHandlerUnit::query()->where('organization_unit_id', $unit->getKey())->exists()) {
            throw ValidationException::withMessages(['organization_unit_id' => __('grievances.errors.unit_already_designated')]);
        }
        $this->assertSingleOfKind($data['kind'], (string) $unit->organization_id, null);

        $designation = GrievanceHandlerUnit::query()->create([
            'organization_id' => $unit->organization_id,
            'organization_unit_id' => $unit->getKey(),
            'kind' => $data['kind'],
            'status' => 'active',
            'description_en' => $data['description_en'] ?? null,
            'description_am' => $data['description_am'] ?? null,
            'created_by' => $actor->getKey(),
        ]);
        $this->audit->record(AuditEventType::GrievanceHandlerUnitDesignated, $actor, $designation, ['organization_unit_id' => $unit->getKey(), 'kind' => $data['kind']]);

        return $designation;
    }

    /**
     * ADR 0047: an institution has one Bureau Head, so that level is set up by choosing
     * the institution and the person. No work unit is asked for; the designation still
     * needs one to hang on, and takes the institution's top work unit (else any free one).
     *
     * @param  array{organization_id: string, employee_id: string, effective_from: string, appointment_reference?: string|null, signature?: mixed, signature_path?: string|null}  $data
     */
    public function designateBureauHead(User $actor, array $data): GrievanceHandlerUnit
    {
        $organizationId = (string) $data['organization_id'];
        $this->assertManage($actor, $organizationId);

        return DB::transaction(function () use ($actor, $data, $organizationId): GrievanceHandlerUnit {
            if (GrievanceHandlerUnit::query()->where('organization_id', $organizationId)->where('kind', GrievanceHandlerUnit::BUREAU_HEAD)->exists()) {
                throw ValidationException::withMessages(['organization_id' => __('grievances.errors.bureau_head_already_set')]);
            }
            $employee = Employee::query()->find($data['employee_id']);
            if ($employee === null || $this->handlers->placementOf($employee)['organization_id'] !== $organizationId) {
                throw ValidationException::withMessages(['employee_id' => __('grievances.errors.bureau_head_outside_institution')]);
            }
            $anchor = OrganizationUnit::query()->where('organization_id', $organizationId)->where('status', 'active')
                ->whereNotIn('id', GrievanceHandlerUnit::query()->select('organization_unit_id'))
                ->orderByRaw('case when parent_unit_id is null then 0 else 1 end')->orderBy('created_at')->orderBy('id')->first();
            if ($anchor === null) {
                throw ValidationException::withMessages(['organization_id' => __('grievances.errors.bureau_head_no_unit')]);
            }

            $designation = $this->designate($actor, ['organization_unit_id' => $anchor->getKey(), 'kind' => GrievanceHandlerUnit::BUREAU_HEAD]);
            $this->addMember($designation, $actor, [
                'employee_id' => $employee->getKey(), 'responsibility' => GrievanceUnitResponsibility::Head->value,
                'effective_from' => $data['effective_from'], 'appointment_reference' => $data['appointment_reference'] ?? null,
                'signature' => $data['signature'] ?? null, 'signature_path' => $data['signature_path'] ?? null,
            ]);

            return $designation;
        });
    }

    /** @param  array{kind?: string, status?: string, description_en?: string|null, description_am?: string|null}  $data */
    public function update(GrievanceHandlerUnit $designation, User $actor, array $data): GrievanceHandlerUnit
    {
        $this->assertManage($actor, (string) $designation->organization_id);
        $changes = array_intersect_key($data, array_flip(['kind', 'status', 'description_en', 'description_am']));
        if (isset($changes['kind']) && ! in_array($changes['kind'], GrievanceHandlerUnit::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => __('validation.in', ['attribute' => 'kind'])]);
        }
        if (isset($changes['status']) && ! in_array($changes['status'], ['active', 'inactive'], true)) {
            throw ValidationException::withMessages(['status' => __('validation.in', ['attribute' => 'status'])]);
        }
        if (($changes['status'] ?? $designation->status) === 'active') {
            $this->assertSingleOfKind((string) ($changes['kind'] ?? $designation->kind), (string) $designation->organization_id, $designation);
        }
        $old = $designation->only(array_keys($changes));
        $designation->forceFill($changes)->save();
        $this->audit->record(AuditEventType::GrievanceHandlerUnitUpdated, $actor, $designation, $changes, $old);

        return $designation;
    }

    // ── Members ──────────────────────────────────────────────────────────────

    /** @param  array{employee_id: string, responsibility: string, effective_from: string, effective_to?: string|null, appointment_reference?: string|null, signature?: mixed, signature_path?: string|null}  $data */
    public function addMember(GrievanceHandlerUnit $designation, User $actor, array $data): GrievanceHandlerUnitMember
    {
        $this->assertManageMembers($actor, $designation);
        if (! $designation->isActive()) {
            throw ValidationException::withMessages(['employee_id' => __('grievances.errors.handler_inactive')]);
        }
        $responsibility = GrievanceUnitResponsibility::from($data['responsibility']);
        $from = Carbon::parse($data['effective_from'])->startOfDay();
        $to = filled($data['effective_to'] ?? null) ? Carbon::parse((string) $data['effective_to'])->startOfDay() : null;

        return DB::transaction(function () use ($designation, $actor, $data, $responsibility, $from, $to): GrievanceHandlerUnitMember {
            GrievanceHandlerUnit::query()->whereKey($designation->getKey())->lockForUpdate()->first();

            $employee = Employee::query()->find($data['employee_id']);
            if ($employee === null || ($employee->status?->value ?? $employee->status) !== 'active') {
                throw ValidationException::withMessages(['employee_id' => __('grievances.errors.employee_not_active')]);
            }
            // Members are the unit's own staff: placed in the unit or a unit beneath it. The
            // Bureau Head level takes anyone whose current assignment is in the institution.
            if (! $this->handlers->isPlacedIn($employee, (string) $designation->organization_unit_id)) {
                throw ValidationException::withMessages(['employee_id' => __($designation->kind === GrievanceHandlerUnit::BUREAU_HEAD ? 'grievances.errors.bureau_head_outside_institution' : 'grievances.errors.member_outside_unit')]);
            }
            // Regulation 201/2018 Art. 6(2), as for committee members.
            if (app(StatutoryCommitteeRules::class)->employeeEligibility((string) $employee->getKey(), $from)['problems'] !== []) {
                throw ValidationException::withMessages(['employee_id' => __('grievances.errors.member_disciplined')]);
            }
            // A head who has since left the unit or the post no longer blocks naming the next one.
            $this->endTermsOfThoseWhoLeft($designation);
            if ($designation->members()->servingOn($from)->where('employee_id', $employee->getKey())->exists()) {
                throw ValidationException::withMessages(['employee_id' => __('grievances.errors.already_member')]);
            }
            $this->assertOneHead($designation, $responsibility, $from, null);

            // ADR 0028/0029: registered together with the signature image.
            $path = $this->storeSignature($employee, $data['signature'] ?? null, $data['signature_path'] ?? null);
            $disk = Storage::disk('local');

            $member = GrievanceHandlerUnitMember::query()->create([
                'handler_unit_id' => $designation->getKey(),
                'employee_id' => $employee->getKey(),
                'responsibility' => $responsibility->value,
                // The post the term rests on: it ends by itself when the employee leaves it.
                'position_id' => $this->handlers->placementOf($employee)['position_id'],
                'effective_from' => $from->toDateString(),
                'effective_to' => $to?->toDateString(),
                'status' => 'active',
                'appointment_reference' => $data['appointment_reference'] ?? null,
                'appointed_by' => $actor->getKey(),
                'signature_path' => $path,
                'signature_sha256' => $disk->exists($path) ? hash('sha256', (string) $disk->get($path)) : null,
                'signature_recorded_at' => now(),
                'signature_recorded_by' => $actor->getKey(),
            ]);
            $this->audit->record(AuditEventType::GrievanceHandlerUnitMemberAdded, $actor, $designation, ['employee_id' => $employee->getKey(), 'responsibility' => $responsibility->value, 'effective_from' => $from->toDateString(), 'signature_sha256' => $member->signature_sha256]);

            return $member;
        });
    }

    /** @param  array{responsibility?: string, effective_from?: string, effective_to?: string|null, appointment_reference?: string|null, signature?: mixed}  $data */
    public function updateMember(GrievanceHandlerUnit $designation, GrievanceHandlerUnitMember $member, User $actor, array $data): GrievanceHandlerUnitMember
    {
        $this->assertManageMembers($actor, $designation);
        if ($member->handler_unit_id !== $designation->getKey()) {
            $this->access->authorize(false);
        }
        if (! $member->isActive()) {
            throw ValidationException::withMessages(['member' => __('grievances.errors.member_term_ended')]);
        }

        return DB::transaction(function () use ($designation, $member, $actor, $data): GrievanceHandlerUnitMember {
            GrievanceHandlerUnit::query()->whereKey($designation->getKey())->lockForUpdate()->first();
            $member = GrievanceHandlerUnitMember::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();

            $responsibility = isset($data['responsibility']) ? GrievanceUnitResponsibility::from((string) $data['responsibility']) : $member->responsibilityEnum();
            $from = Carbon::parse((string) ($data['effective_from'] ?? $member->effective_from))->startOfDay();
            $to = array_key_exists('effective_to', $data)
                ? (filled($data['effective_to']) ? Carbon::parse((string) $data['effective_to'])->startOfDay() : null)
                : ($member->effective_to ? Carbon::parse((string) $member->effective_to)->startOfDay() : null);
            if ($to !== null && $to->lte($from)) {
                throw ValidationException::withMessages(['effective_to' => __('validation.after', ['attribute' => 'effective_to', 'date' => $from->toDateString()])]);
            }
            $this->assertOneHead($designation, $responsibility, $from, $member);

            $changes = [
                'responsibility' => $responsibility->value,
                'effective_from' => $from->toDateString(),
                'effective_to' => $to?->toDateString(),
                'appointment_reference' => array_key_exists('appointment_reference', $data) ? ($data['appointment_reference'] ?: null) : $member->appointment_reference,
            ];
            $replaced = false;
            if (($data['signature'] ?? null) instanceof UploadedFile && $member->employee !== null) {
                $path = $this->storeSignature($member->employee, $data['signature'], null);
                $disk = Storage::disk('local');
                $changes += [
                    'signature_path' => $path,
                    'signature_sha256' => $disk->exists($path) ? hash('sha256', (string) $disk->get($path)) : null,
                    'signature_recorded_at' => now(),
                    'signature_recorded_by' => $actor->getKey(),
                ];
                $replaced = true;
            }
            $member->forceFill($changes)->save();
            $this->audit->record(AuditEventType::GrievanceHandlerUnitMemberUpdated, $actor, $designation, ['employee_id' => $member->employee_id, 'responsibility' => $responsibility->value, 'effective_from' => $from->toDateString(), 'effective_to' => $to?->toDateString(), 'signature_replaced' => $replaced]);

            return $member->refresh();
        });
    }

    /**
     * End a term with its reason: moved to another institution or unit,
     * retired, dismissed, or other (a note is then required).
     */
    public function endMember(GrievanceHandlerUnit $designation, GrievanceHandlerUnitMember $member, User $actor, GrievanceUnitEndReason $reason, ?string $note = null, ?string $on = null): GrievanceHandlerUnitMember
    {
        $this->assertManageMembers($actor, $designation);
        if ($member->handler_unit_id !== $designation->getKey()) {
            $this->access->authorize(false);
        }
        if ($reason === GrievanceUnitEndReason::Other && trim((string) $note) === '') {
            throw ValidationException::withMessages(['reason' => __('grievances.errors.reason_required')]);
        }
        $end = Carbon::parse($on ?? now())->startOfDay();
        $member->forceFill(['status' => 'inactive', 'effective_to' => $end->toDateString(), 'end_reason_code' => $reason->value, 'end_reason' => $note ?: null])->save();
        $this->audit->record(AuditEventType::GrievanceHandlerUnitMemberEnded, $actor, $designation, ['employee_id' => $member->employee_id, 'effective_to' => $end->toDateString(), 'end_reason_code' => $reason->value], null, $note);

        return $member;
    }

    /**
     * Owner decision (2026-12-01): these members are on the institution's regular
     * structure, so nobody ends their term by hand. It lasts while the employee stays
     * in the work unit (the institution, for the Bureau Head level) and in the job
     * position held when named, and is closed here, with the reason, once they have
     * left. Runs when the unit pages open, before a member is named and once a day.
     *
     * @return int terms ended
     */
    public function endTermsOfThoseWhoLeft(?GrievanceHandlerUnit $only = null): int
    {
        $ended = 0;
        $designations = $only !== null ? collect([$only]) : GrievanceHandlerUnit::query()->where('status', 'active')->get();
        foreach ($designations as $designation) {
            foreach ($designation->members()->servingOn(now())->with('employee')->get() as $member) {
                $reason = $this->handlers->leftPostReason($member, (string) $designation->organization_unit_id);
                if ($reason === null) {
                    continue;
                }
                $member->forceFill(['status' => 'inactive', 'effective_to' => now()->toDateString(), 'end_reason_code' => $reason->value])->save();
                $this->audit->record(AuditEventType::GrievanceHandlerUnitMemberEnded, null, $designation, ['employee_id' => $member->employee_id, 'effective_to' => now()->toDateString(), 'end_reason_code' => $reason->value, 'automatic' => true]);
                $ended++;
            }
        }

        return $ended;
    }

    // ── Reading ──────────────────────────────────────────────────────────────

    /**
     * What keeps a designated unit from working as intended (translation keys).
     *
     * @return list<string>
     */
    public function problems(GrievanceHandlerUnit $designation): array
    {
        if (! $designation->isActive()) {
            return ['grievances.errors.unit_designation_inactive'];
        }
        $serving = $designation->members()->servingOn(now())->with('employee')->get();
        $problems = [];
        $heads = $serving->where('responsibility', GrievanceUnitResponsibility::Head->value)->count();
        if ($designation->kind === GrievanceHandlerUnit::BUREAU_HEAD) {
            // ADR 0047: this level is one person; nobody else handles its cases meanwhile.
            if ($heads !== 1) {
                $problems[] = 'grievances.errors.bureau_head_not_named';
            }
        } else {
            if ($serving->isEmpty()) {
                $problems[] = 'grievances.errors.unit_has_no_members';
            }
            if ($heads !== 1) {
                $problems[] = 'grievances.errors.unit_needs_one_head';
            }
        }
        if ($serving->contains(fn (GrievanceHandlerUnitMember $m) => ! $m->hasSignature())) {
            $problems[] = 'grievances.errors.unit_signatures_missing';
        }

        return $problems;
    }

    /** @return Collection<int, GrievanceHandlerUnitMember> */
    public function servingMembers(GrievanceHandlerUnit $designation): Collection
    {
        return $designation->members()->servingOn(now())->get();
    }

    // ── Internals ────────────────────────────────────────────────────────────

    /**
     * ADR 0030 and 0047: the system has one Grievance Directorate and, above it, one
     * Bureau Head level — the head of the bureau the directorate belongs to.
     */
    private function assertSingleOfKind(string $kind, string $organizationId, ?GrievanceHandlerUnit $self): void
    {
        if (! in_array($kind, GrievanceHandlerUnit::SINGLE_KINDS, true)) {
            return;
        }
        $active = fn (string $of) => GrievanceHandlerUnit::query()->where('kind', $of)->where('status', 'active')
            ->when($self !== null, fn ($q) => $q->whereKeyNot($self->getKey()));
        if ($active($kind)->exists()) {
            throw ValidationException::withMessages(['kind' => __($kind === GrievanceHandlerUnit::BUREAU_HEAD ? 'grievances.errors.only_one_bureau_head' : 'grievances.errors.only_one_directorate')]);
        }
        $counterpart = $kind === GrievanceHandlerUnit::BUREAU_HEAD ? 'directorate' : GrievanceHandlerUnit::BUREAU_HEAD;
        $counterpartOrganization = $active($counterpart)->value('organization_id');
        if ($counterpartOrganization !== null && (string) $counterpartOrganization !== $organizationId) {
            throw ValidationException::withMessages(['kind' => __('grievances.errors.bureau_head_other_institution')]);
        }
    }

    private function assertOneHead(GrievanceHandlerUnit $designation, GrievanceUnitResponsibility $responsibility, Carbon $from, ?GrievanceHandlerUnitMember $self): void
    {
        if ($responsibility !== GrievanceUnitResponsibility::Head) {
            return;
        }
        $otherHead = $designation->members()->servingOn($from)->where('responsibility', GrievanceUnitResponsibility::Head->value)
            ->when($self !== null, fn ($q) => $q->whereKeyNot($self->getKey()))->exists();
        if ($otherHead) {
            throw ValidationException::withMessages(['responsibility' => __('grievances.errors.unit_already_has_head')]);
        }
    }

    private function storeSignature(Employee $employee, mixed $upload, ?string $storedPath): string
    {
        if ($upload instanceof UploadedFile) {
            $extension = strtolower($upload->getClientOriginalExtension() ?: ($upload->extension() ?: 'png'));
            $extension = $extension === 'jpeg' ? 'jpg' : $extension;
            $path = 'employee-signatures/'.Str::uuid().'.'.$extension;
            Storage::disk('local')->put($path, (string) file_get_contents($upload->getRealPath()));
            $employee->forceFill(['signature_path' => $path])->save();

            return $path;
        }
        if (is_string($storedPath) && $storedPath !== '') {
            if (! $employee->signature_path) {
                $employee->forceFill(['signature_path' => $storedPath])->save();
            }

            return $storedPath;
        }
        if ($employee->signature_path) {
            return $employee->signature_path;
        }

        throw ValidationException::withMessages(['signature' => __('grievances.errors.committee_member_signature_required')]);
    }

    private function assertManage(User $actor, string $organizationId): void
    {
        $this->access->authorize($actor->can('grievance_committees.manage') && $this->scope->canExercisePermission($actor, 'grievance_committees.manage', $organizationId));
    }

    private function assertManageMembers(User $actor, GrievanceHandlerUnit $designation): void
    {
        $this->access->authorize($actor->can('grievance_committee_members.manage') && $this->scope->canExercisePermission($actor, 'grievance_committee_members.manage', (string) $designation->organization_id));
    }
}
