<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use App\Models\Employee;
use App\Models\Organization;
use Modules\FaceVerification\Application\Ports\FaceEngine;
use Modules\FaceVerification\Domain\Models\FaceConsent;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;
use Modules\FaceVerification\Domain\Models\FaceVerificationSetting;

/** What the module's pages receive. Never a template, a feature or an image. */
class FacePresenter
{
    public function __construct(private readonly FaceEngine $engine) {}

    /** @return array<string, mixed>|null */
    public function employee(?Employee $employee): ?array
    {
        if ($employee === null) {
            return null;
        }

        return [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'name_am' => $employee->full_name ?: $employee->name_en,
            'name_en' => $employee->name_en ?: $employee->full_name,
        ];
    }

    /** @return array{id: string, name_en: string|null, name_am: string|null}|null */
    public function organization(?Organization $organization): ?array
    {
        return $organization === null ? null : ['id' => $organization->id, 'name_en' => $organization->name_en, 'name_am' => $organization->name_am];
    }

    /** @return array<string, mixed>|null */
    public function consent(?FaceConsent $consent): ?array
    {
        return $consent === null ? null : [
            'id' => $consent->id,
            'channel' => $consent->channel,
            'document_reference' => $consent->document_reference,
            'notice_version' => $consent->notice_version,
            'given_at' => $consent->given_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function enrollment(?FaceEnrollment $enrollment): ?array
    {
        return $enrollment === null ? null : [
            'id' => $enrollment->id,
            'channel' => $enrollment->channel,
            'enrolled_at' => $enrollment->enrolled_at?->toIso8601String(),
            'last_verified_at' => $enrollment->last_verified_at?->toIso8601String(),
            'current_model' => $enrollment->feature_model === $this->engine->featureModel(),
        ];
    }

    /** @return array<string, mixed> */
    public function attempt(FaceVerificationAttempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'employee' => $this->employee($attempt->employee),
            'organization' => $this->organization($attempt->organization),
            'purpose' => $attempt->purpose,
            'context_type' => $attempt->context_type,
            'result' => $attempt->result,
            'reason' => $attempt->reason,
            'score' => $attempt->score === null ? null : round((float) $attempt->score, 3),
            'attempted_at' => $attempt->attempted_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function settings(FaceVerificationSetting $setting): array
    {
        return [
            'enabled' => (bool) $setting->enabled,
            'match_threshold' => round($setting->threshold(), 3),
            'max_failures' => (int) $setting->max_failures,
            'lockout_minutes' => (int) $setting->lockout_minutes,
            'attempt_retention_days' => (int) $setting->attempt_retention_days,
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];
    }
}
