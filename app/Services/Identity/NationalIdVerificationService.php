<?php

declare(strict_types=1);

namespace App\Services\Identity;

use App\Actions\Audit\WriteAuditLogAction;
use App\Contracts\Identity\NationalIdentityException;
use App\Contracts\Identity\VerifiedIdentity;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\User;
use App\Support\Identity\NationalId;
use App\Support\Security\NationalIdHash;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Records that an employee's identity was confirmed by Fayda (ADR 0058).
 *
 * The Fayda subject is linked to the employee. When the employee has no
 * national ID yet and Fayda sent one, it is filled in. Nothing else on the
 * record is changed: names, birth date and gender that differ from Fayda's
 * answer are returned (and audited) for HR to correct through the usual
 * master-data edit.
 */
final class NationalIdVerificationService
{
    public function __construct(private readonly WriteAuditLogAction $audit) {}

    /**
     * @return array<string, array{record: ?string, fayda: ?string}> the fields that differ
     *
     * @throws NationalIdentityException when the identity belongs to another employee or another number
     */
    public function verify(Employee $employee, VerifiedIdentity $identity, ?User $actor, ?Request $request = null): array
    {
        $subjectHash = NationalIdHash::of($identity->subject);

        $takenBy = Employee::query()->where('fayda_sub_hash', $subjectHash)->whereKeyNot($employee->getKey())->exists();
        if ($takenBy) {
            $this->fail($employee, $actor, $request, 'subject_linked_to_another_employee');
        }

        $faydaNumber = NationalId::normalize($identity->individualId);
        $recordNumber = NationalId::normalize($employee->national_id);
        if ($faydaNumber !== null && $recordNumber !== null
            && NationalId::type($faydaNumber) !== null
            && NationalId::type($faydaNumber) === NationalId::type($recordNumber)
            && $faydaNumber !== $recordNumber) {
            $this->fail($employee, $actor, $request, 'national_id_differs');
        }

        $differences = $this->differences($employee, $identity);

        DB::transaction(function () use ($employee, $identity, $actor, $request, $subjectHash, $faydaNumber, $recordNumber, $differences): void {
            if ($recordNumber === null && NationalId::isValid($faydaNumber)) {
                $employee->national_id = $faydaNumber;
            }

            $employee->forceFill([
                'fayda_sub' => $identity->subject,
                'fayda_sub_hash' => $subjectHash,
                'national_id_verified_at' => now(),
                'national_id_verified_method' => $identity->method ?? 'fayda',
                'national_id_verified_by' => $actor?->getKey(),
            ])->save();

            $this->audit->execute(
                AuditEventType::NationalIdVerified,
                $actor,
                $employee,
                $employee->currentAssignment?->organization_id,
                newValues: [
                    'method' => $identity->method ?? 'fayda',
                    'national_id_filled' => $recordNumber === null && NationalId::isValid($faydaNumber),
                    'differing_fields' => array_keys($differences),
                ],
                request: $request,
            );
        });

        return $differences;
    }

    /** Mark a national ID as checked by hand (paper card seen by HR). */
    public function verifyManually(Employee $employee, User $actor, ?Request $request = null): void
    {
        if ($employee->national_id === null) {
            throw new NationalIdentityException('There is no national ID to verify.');
        }

        $employee->forceFill([
            'national_id_verified_at' => now(),
            'national_id_verified_method' => 'manual',
            'national_id_verified_by' => $actor->getKey(),
        ])->save();

        $this->audit->execute(AuditEventType::NationalIdVerified, $actor, $employee, $employee->currentAssignment?->organization_id,
            newValues: ['method' => 'manual'], request: $request);
    }

    /** @return array<string, array{record: ?string, fayda: ?string}> */
    public function differences(Employee $employee, VerifiedIdentity $identity): array
    {
        $differences = [];
        foreach ((array) config('fayda.compare') as $claim => $field) {
            $fayda = match ($claim) {
                'name' => $identity->name,
                'birthdate' => $identity->birthdate,
                'gender' => $identity->gender,
                default => isset($identity->claims[$claim]) && is_scalar($identity->claims[$claim]) ? (string) $identity->claims[$claim] : null,
            };
            if ($fayda === null) {
                continue;
            }

            $record = $employee->getAttribute($field);
            $record = $record instanceof \DateTimeInterface ? $record->format('Y-m-d') : ($record instanceof \BackedEnum ? (string) $record->value : ($record !== null ? (string) $record : null));

            if (self::comparable($claim, $record) !== self::comparable($claim, $fayda)) {
                $differences[$field] = ['record' => $record, 'fayda' => $fayda];
            }
        }

        return $differences;
    }

    private static function comparable(string $claim, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($claim) {
            'birthdate' => self::date($value),
            'gender' => match (mb_strtolower(trim($value))) {
                'm', 'male', 'ወንድ' => 'male',
                'f', 'female', 'ሴት' => 'female',
                default => mb_strtolower(trim($value)),
            },
            default => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($value))),
        };
    }

    private static function date(string $value): ?string
    {
        try {
            return CarbonImmutable::parse(str_replace('/', '-', $value))->format('Y-m-d');
        } catch (Throwable) {
            return $value;
        }
    }

    private function fail(Employee $employee, ?User $actor, ?Request $request, string $reason): never
    {
        $this->audit->execute(AuditEventType::NationalIdVerificationFailed, $actor, $employee,
            $employee->currentAssignment?->organization_id, newValues: ['reason' => $reason], request: $request);

        throw new NationalIdentityException($reason);
    }
}
