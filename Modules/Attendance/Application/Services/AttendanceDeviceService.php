<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Attendance\Domain\Models\AttendanceDevice;

/**
 * The device registry (ADR 0062). A device gets its own bearer credential at
 * registration (shown once, stored hashed). Each device is suspended, renewed
 * or revoked on its own, without touching any other device.
 */
class AttendanceDeviceService
{
    public function __construct(private readonly WriteAuditLogAction $audit) {}

    /**
     * @param  array{organization_id: string, name: string, location?: string|null, methods: list<string>}  $data
     * @return array{device: AttendanceDevice, credential: string} the plain credential is returned once and never stored
     */
    public function register(array $data, User $actor, ?Request $request = null): array
    {
        $plain = $this->newCredential();
        $device = new AttendanceDevice([
            'organization_id' => $data['organization_id'],
            'device_code' => $this->newCode(),
            'name' => $data['name'],
            'location' => $data['location'] ?? null,
            'methods' => array_values(array_intersect(AttendanceDevice::METHODS, $data['methods'])),
        ]);
        $device->forceFill([
            'status' => AttendanceDevice::STATUS_ACTIVE,
            'credential_hash' => AttendanceDevice::hashCredential($plain),
            'credential_prefix' => substr($plain, 0, 12),
            'registered_by' => $actor->getKey(),
        ])->save();

        $this->audit->execute(AuditEventType::AttendanceDeviceRegistered, $actor, $device, $device->organization_id,
            newValues: ['device_code' => $device->device_code, 'name' => $device->name, 'methods' => $device->methods], request: $request);

        return ['device' => $device, 'credential' => $plain];
    }

    /** @param array{name: string, location?: string|null, methods: list<string>} $data */
    public function update(AttendanceDevice $device, array $data, User $actor, ?Request $request = null): AttendanceDevice
    {
        $old = $device->only(['name', 'location', 'methods']);
        $device->fill([
            'name' => $data['name'],
            'location' => $data['location'] ?? null,
            'methods' => array_values(array_intersect(AttendanceDevice::METHODS, $data['methods'])),
        ])->save();
        $this->forget($device);

        $this->audit->execute(AuditEventType::AttendanceDeviceChanged, $actor, $device, $device->organization_id,
            oldValues: $old, newValues: $device->only(['name', 'location', 'methods']), request: $request);

        return $device;
    }

    /** A new credential for the same device; the old one stops working at once. @return array{device: AttendanceDevice, credential: string} */
    public function rotate(AttendanceDevice $device, User $actor, ?Request $request = null): array
    {
        $plain = $this->newCredential();
        $device->forceFill(['credential_hash' => AttendanceDevice::hashCredential($plain), 'credential_prefix' => substr($plain, 0, 12)])->save();
        $this->forget($device);

        $this->audit->execute(AuditEventType::AttendanceDeviceChanged, $actor, $device, $device->organization_id,
            newValues: ['credential_renewed' => true, 'device_code' => $device->device_code], request: $request);

        return ['device' => $device, 'credential' => $plain];
    }

    /** Suspend or resume. A revoked device stays revoked. */
    public function setActive(AttendanceDevice $device, bool $active, User $actor, ?Request $request = null): AttendanceDevice
    {
        if ($device->status === AttendanceDevice::STATUS_REVOKED) {
            return $device;
        }
        $old = $device->status;
        $device->forceFill(['status' => $active ? AttendanceDevice::STATUS_ACTIVE : AttendanceDevice::STATUS_SUSPENDED])->save();
        $this->forget($device);

        $this->audit->execute(AuditEventType::AttendanceDeviceChanged, $actor, $device, $device->organization_id,
            oldValues: ['status' => $old], newValues: ['status' => $device->status], request: $request);

        return $device;
    }

    public function revoke(AttendanceDevice $device, string $reason, User $actor, ?Request $request = null): AttendanceDevice
    {
        $device->forceFill([
            'status' => AttendanceDevice::STATUS_REVOKED,
            'revoked_at' => now(),
            'revoked_by' => $actor->getKey(),
            'revocation_reason' => $reason,
        ])->save();
        $this->forget($device);

        $this->audit->execute(AuditEventType::AttendanceDeviceRevoked, $actor, $device, $device->organization_id,
            newValues: ['device_code' => $device->device_code], reason: $reason, request: $request);

        return $device;
    }

    /** The active device a bearer credential names. */
    public function resolve(string $plain): ?AttendanceDevice
    {
        if (! str_starts_with($plain, AttendanceDevice::CREDENTIAL_PREFIX) || strlen($plain) > 80) {
            return null;
        }
        $device = AttendanceDevice::query()->where('credential_hash', AttendanceDevice::hashCredential($plain))->first();

        return $device !== null && $device->isActive() ? $device : null;
    }

    /** Last-seen bookkeeping, at most once a minute per device. */
    public function touch(AttendanceDevice $device, ?string $ip, ?string $softwareVersion = null): void
    {
        $key = 'attendance:device-seen:'.$device->id;
        if (Cache::has($key)) {
            return;
        }
        Cache::put($key, true, 60);

        $device->forceFill(array_filter([
            'last_seen_at' => now(),
            'last_ip' => $ip,
            'software_version' => $softwareVersion === null ? null : mb_substr($softwareVersion, 0, 64),
        ], fn ($value) => $value !== null))->saveQuietly();
    }

    private function forget(AttendanceDevice $device): void
    {
        Cache::forget('attendance:device-seen:'.$device->id);
    }

    private function newCredential(): string
    {
        return AttendanceDevice::CREDENTIAL_PREFIX.Str::random(48);
    }

    private function newCode(): string
    {
        do {
            $code = 'ATD-'.Str::upper(Str::random(8));
        } while (AttendanceDevice::query()->where('device_code', $code)->exists());

        return $code;
    }
}
