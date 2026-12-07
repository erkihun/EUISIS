<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Backbone\Contracts\CredentialLookup;
use App\Backbone\Data\CredentialFormat;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Domain\Models\AttendanceDevice;
use Modules\Attendance\Domain\Models\AttendancePunch;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Contracts\NfcCardScans;
use Modules\IdCards\Contracts\ReadModels\IdCardRecord;
use Throwable;

/**
 * Check-ins posted by a device (ADR 0062). Each one is accepted, recognised
 * as already stored (the same device event id), or refused with a reason the
 * device can log. Nothing biometric is read or kept: the device names the
 * employee by employee number, by the ID card's NFC credential, or by the
 * value read from the QR code printed on the ID card.
 */
class PunchIntake
{
    public const MAX_BATCH = 500;

    /** A device clock this far ahead is wrong, not early. */
    public const FUTURE_TOLERANCE_MINUTES = 5;

    /** An offline device may catch up this far back. */
    public const MAX_AGE_DAYS = 35;

    public const NFC_REFERENCE = '/\Anfc_[a-f0-9]{64}\z/';

    /** Cards that are in the holder's hand and valid. */
    private const USABLE_CARD = [CardStatus::Active, CardStatus::Issued];

    public function __construct(
        private readonly NfcCardScans $cards,
        private readonly CredentialLookup $credentials,
        private readonly AttendanceDayCalculator $calculator,
        private readonly AttendanceClock $clock,
    ) {}

    /**
     * @param  list<array{event_id: string, method: string, punched_at: string, employee_number?: string|null, card?: string|null, direction?: string|null}>  $items
     * @return list<array{event_id: string, result: string, reason?: string, employee?: array{employee_number: string|null, name_am: string|null, name_en: string|null}}>
     */
    public function ingest(AttendanceDevice $device, array $items): array
    {
        return $this->store($device, $items, false);
    }

    /**
     * One face_check check-in, called only after Modules\FaceVerification
     * confirmed the face (ADR 0063 §8). The time is the server's.
     *
     * @return array{event_id: string, result: string, reason?: string, employee?: array{employee_number: string|null, name_am: string|null, name_en: string|null}}
     */
    public function recordFaceCheck(AttendanceDevice $device, string $employeeNumber, string $eventId, ?string $direction): array
    {
        return $this->store($device, [[
            'event_id' => $eventId,
            'method' => AttendanceDevice::FACE_CHECK,
            'punched_at' => $this->clock->now()->toIso8601String(),
            'employee_number' => $employeeNumber,
            'direction' => $direction,
        ]], true)[0];
    }

    /** The active employee with this number, or the reason there is none (employee_not_found, employee_not_active). */
    public function activeEmployeeByNumber(string $number): Employee|string
    {
        return $this->employeeByNumber($number);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{event_id: string, result: string, reason?: string, employee?: array{employee_number: string|null, name_am: string|null, name_en: string|null}}>
     */
    private function store(AttendanceDevice $device, array $items, bool $faceVerified): array
    {
        $results = [];
        $touched = [];
        $now = $this->clock->now();

        foreach ($items as $item) {
            $eventId = (string) $item['event_id'];
            $outcome = $this->one($device, $item, $now, $faceVerified);
            $results[] = ['event_id' => $eventId, ...$outcome['result']];
            if (isset($outcome['touched'])) {
                [$employeeId, $date] = $outcome['touched'];
                $touched[$date][$employeeId] = true;
            }
        }

        foreach ($touched as $date => $employees) {
            try {
                $this->calculator->compute(array_keys($employees), (string) $date);
            } catch (Throwable $exception) {
                // The check-ins are stored; the nightly run will calculate the day.
                report($exception);
            }
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{result: array{result: string, reason?: string, employee?: array<string, string|null>}, touched?: array{0: string, 1: string}}
     */
    private function one(AttendanceDevice $device, array $item, CarbonImmutable $now, bool $faceVerified = false): array
    {
        $method = (string) $item['method'];
        if (! $device->accepts($method)) {
            return $this->refused('method_not_allowed');
        }
        // A face_check check-in exists only after the platform checked the face (ADR 0063 §8).
        if ($method === AttendanceDevice::FACE_CHECK && ! $faceVerified) {
            return $this->refused('method_not_allowed');
        }

        try {
            $at = CarbonImmutable::parse((string) $item['punched_at'])->utc();
        } catch (Throwable) {
            return $this->refused('invalid_time');
        }
        if ($at->greaterThan($now->addMinutes(self::FUTURE_TOLERANCE_MINUTES))) {
            return $this->refused('clock_ahead');
        }
        if ($at->lessThan($now->subDays(self::MAX_AGE_DAYS))) {
            return $this->refused('too_old');
        }

        $eventId = (string) $item['event_id'];
        if (AttendancePunch::query()->where('device_id', $device->id)->where('device_event_id', $eventId)->exists()) {
            return ['result' => ['result' => 'duplicate']];
        }

        $employee = match ($method) {
            'card' => $this->employeeByCard((string) ($item['card'] ?? '')),
            'qr' => $this->employeeByQr((string) ($item['qr'] ?? '')),
            default => $this->employeeByNumber((string) ($item['employee_number'] ?? '')),
        };
        if (is_string($employee)) {
            return $this->refused($employee);
        }

        $direction = $item['direction'] ?? null;
        $workDate = $this->clock->workDateOf($at);

        try {
            DB::transaction(function () use ($device, $employee, $method, $direction, $at, $workDate, $eventId): void {
                AttendancePunch::query()->create([
                    'employee_id' => $employee->id,
                    'organization_id' => $employee->currentAssignment?->organization_id,
                    'device_id' => $device->id,
                    'source' => AttendancePunch::SOURCE_DEVICE,
                    'method' => $method,
                    'direction' => in_array($direction, ['in', 'out'], true) ? $direction : null,
                    'punched_at' => $at,
                    'work_date' => $workDate,
                    'device_event_id' => $eventId,
                    'received_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            // Two copies of one batch arriving at once: the unique key keeps one.
            if (AttendancePunch::query()->where('device_id', $device->id)->where('device_event_id', $eventId)->exists()) {
                return ['result' => ['result' => 'duplicate']];
            }
            throw $exception;
        }

        // Named back so a kiosk or reader screen shows whom it recorded.
        return ['result' => ['result' => 'accepted', 'employee' => [
            'employee_number' => $employee->employee_number,
            'name_am' => $employee->full_name ?: $employee->name_en,
            'name_en' => $employee->name_en ?: $employee->full_name,
        ]], 'touched' => [$employee->id, $workDate]];
    }

    private function employeeByNumber(string $number): Employee|string
    {
        $number = trim($number);
        if ($number === '' || mb_strlen($number) > 64) {
            return 'employee_not_found';
        }
        $employee = Employee::query()->with('currentAssignment')->where('employee_number', $number)->first();

        return $this->usable($employee);
    }

    private function employeeByCard(string $reference): Employee|string
    {
        $reference = trim($reference);
        if (preg_match(self::NFC_REFERENCE, $reference) !== 1) {
            return 'card_not_found';
        }
        $resolved = $this->cards->resolveForAttendedScan($reference);
        if ($resolved->publicCardUuid === null) {
            return 'card_not_found';
        }
        $card = IdCardRecord::query()->where('public_card_uuid', $resolved->publicCardUuid)->first(['id', 'employee_id', 'status']);
        if ($card === null) {
            return 'card_not_found';
        }
        if (! in_array($card->status, self::USABLE_CARD, true)) {
            return 'card_not_valid';
        }
        $employee = Employee::query()->with('currentAssignment')->find($card->employee_id);

        return $this->usable($employee);
    }

    /**
     * The QR code printed on the ID card, parsed by the backbone as every
     * service does (stable card URL or bare card UUID, "<card id>|<token>", and
     * the legacy card-id URL only while id_cards.accept_legacy_qr is on). Only
     * a valid card counts: active, current, not expired, its QR not revoked.
     */
    private function employeeByQr(string $value): Employee|string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 500) {
            return 'card_not_found';
        }
        $credential = $this->credentials->resolveScan($value, CredentialFormat::PublicReference, CredentialFormat::Token, CredentialFormat::LegacyCardId);
        if ($credential === null) {
            return 'card_not_found';
        }
        if (! $credential->valid) {
            return 'card_not_valid';
        }

        return $this->usable(Employee::query()->with('currentAssignment')->find($credential->employeeUuid));
    }

    private function usable(?Employee $employee): Employee|string
    {
        if ($employee === null) {
            return 'employee_not_found';
        }
        $status = $employee->status instanceof EmployeeStatus ? $employee->status : EmployeeStatus::tryFrom((string) $employee->status);

        return $status === EmployeeStatus::Active ? $employee : 'employee_not_active';
    }

    /** @return array{result: array{result: string, reason: string}} */
    private function refused(string $reason): array
    {
        return ['result' => ['result' => 'rejected', 'reason' => $reason]];
    }
}
