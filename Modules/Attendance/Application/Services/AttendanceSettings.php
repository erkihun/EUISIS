<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Domain\Models\AttendanceSetting;

/**
 * The attendance rules (ADR 0062): one city-wide setting that every
 * institution follows, and an institution's own settings where its work
 * practice differs. An institution with its own settings follows only them;
 * removing them returns it to the city-wide setting. Nothing is tracked until
 * a setting is switched on with a start date.
 */
class AttendanceSettings
{
    public function __construct(private readonly WriteAuditLogAction $audit) {}

    /** The rules an institution follows, read fresh: its own, else the city-wide ones. */
    public function for(?string $organizationId): AttendanceSetting
    {
        if ($organizationId !== null) {
            $own = $this->own($organizationId);
            if ($own !== null) {
                return $own;
            }
        }

        return $this->city();
    }

    /** The city-wide setting, or unsaved defaults (switched off). */
    public function city(): AttendanceSetting
    {
        return AttendanceSetting::query()->where('scope_key', AttendanceSetting::CITY)->first()
            ?? new AttendanceSetting(['scope_key' => AttendanceSetting::CITY]);
    }

    public function own(string $organizationId): ?AttendanceSetting
    {
        return AttendanceSetting::query()->where('organization_id', $organizationId)->first();
    }

    /** @return list<string> institutions whose rules are switched on with a start date */
    public function trackedOrganizationIds(): array
    {
        $own = AttendanceSetting::query()->whereNotNull('organization_id')->get(['organization_id', 'enabled', 'starts_on']);
        $ownOn = $own->filter(fn (AttendanceSetting $setting): bool => $setting->isOn())->pluck('organization_id');

        if (! $this->city()->isOn()) {
            return $ownOn->map(fn ($id): string => (string) $id)->values()->all();
        }

        $ownOff = $own->reject(fn (AttendanceSetting $setting): bool => $setting->isOn())->pluck('organization_id')->all();

        return Organization::query()->when($ownOff !== [], fn ($q) => $q->whereNotIn('id', $ownOff))
            ->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();
    }

    /** @param  array<string, mixed>  $rules */
    public function saveCity(array $rules, User $actor, ?Request $request = null): AttendanceSetting
    {
        return $this->store(AttendanceSetting::CITY, null, $rules, null, $actor, $request);
    }

    /** @param  array<string, mixed>  $rules */
    public function saveOwn(string $organizationId, array $rules, string $reason, User $actor, ?Request $request = null): AttendanceSetting
    {
        return $this->store($organizationId, $organizationId, $rules, $reason, $actor, $request);
    }

    /** The institution follows the city-wide setting again. */
    public function removeOwn(string $organizationId, User $actor, ?Request $request = null): void
    {
        $own = $this->own($organizationId);
        if ($own === null) {
            return;
        }
        $old = $this->snapshot($own);
        $own->delete();

        $this->audit->execute(AuditEventType::AttendanceSettingsChanged, $actor, null, $organizationId,
            oldValues: $old, newValues: ['follows' => AttendanceSetting::CITY], request: $request);
    }

    /** @param  array<string, mixed>  $rules */
    private function store(string $scopeKey, ?string $organizationId, array $rules, ?string $reason, User $actor, ?Request $request): AttendanceSetting
    {
        return DB::transaction(function () use ($scopeKey, $organizationId, $rules, $reason, $actor, $request): AttendanceSetting {
            $setting = AttendanceSetting::query()->where('scope_key', $scopeKey)->lockForUpdate()->first()
                ?? new AttendanceSetting(['scope_key' => $scopeKey, 'organization_id' => $organizationId]);
            $old = $setting->exists ? $this->snapshot($setting) : null;
            $setting->fill([...$rules, 'reason' => $reason, 'updated_by' => $actor->getKey()])->save();

            $this->audit->execute(AuditEventType::AttendanceSettingsChanged, $actor, $setting, $organizationId,
                oldValues: $old, newValues: $this->snapshot($setting), request: $request);

            return $setting;
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(AttendanceSetting $setting): array
    {
        return [
            ...$setting->only(AttendanceSetting::RULES),
            'starts_on' => $setting->starts_on?->toDateString(),
            'reason' => $setting->reason,
        ];
    }
}
