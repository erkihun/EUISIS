<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\FaceVerification\Domain\Models\FaceVerificationSetting;

/** The one city-wide settings row (ADR 0063 §7), created with safe defaults (off) on first read. */
class FaceSettings
{
    private ?FaceVerificationSetting $current = null;

    public function __construct(private readonly WriteAuditLogAction $audit) {}

    public function current(): FaceVerificationSetting
    {
        return $this->current ??= FaceVerificationSetting::query()->firstOrCreate(['scope_key' => FaceVerificationSetting::CITY]);
    }

    /** @param array{enabled: bool, match_threshold: float|string, max_failures: int, lockout_minutes: int, attempt_retention_days: int} $data */
    public function update(array $data, User $actor, ?Request $request = null): FaceVerificationSetting
    {
        $setting = $this->current();
        $before = $this->snapshot($setting);
        $setting->fill([
            'enabled' => (bool) $data['enabled'],
            'match_threshold' => number_format((float) $data['match_threshold'], 3, '.', ''),
            'max_failures' => (int) $data['max_failures'],
            'lockout_minutes' => (int) $data['lockout_minutes'],
            'attempt_retention_days' => (int) $data['attempt_retention_days'],
            'updated_by' => $actor->getKey(),
        ])->save();
        $after = $this->snapshot($setting);

        if ($before !== $after) {
            $this->audit->execute(AuditEventType::FaceSettingsChanged, $actor, $setting, null, oldValues: $before, newValues: $after, request: $request);
        }
        $this->current = $setting;

        return $setting;
    }

    /** @return array<string, mixed> */
    private function snapshot(FaceVerificationSetting $setting): array
    {
        return [
            'enabled' => (bool) $setting->enabled,
            'match_threshold' => number_format($setting->threshold(), 3, '.', ''),
            'max_failures' => (int) $setting->max_failures,
            'lockout_minutes' => (int) $setting->lockout_minutes,
            'attempt_retention_days' => (int) $setting->attempt_retention_days,
        ];
    }
}
