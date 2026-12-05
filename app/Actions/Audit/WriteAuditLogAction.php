<?php

declare(strict_types=1);

namespace App\Actions\Audit;

use App\Enums\AuditEventType;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use App\Support\Database\ReadOnlyModel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WriteAuditLogAction
{
    /**
     * Keys whose values must never appear in the audit log, regardless of caller.
     * Values are replaced with the string '[REDACTED]'.
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'default_password_hash',
        'default_password_hash_confirmation',
        'current_password',
        'national_id',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'phone_number',
        'remember_token',
        'qr_token',
        'qr_hash',
        'token_hash',
        'secret',
        'api_key',
        // One-time codes and bearer credentials (defense in depth: callers
        // should never pass these, but the log must not keep them if they do).
        'otp',
        'otp_code',
        'otp_hash',
        'code_hash',
        'recovery_code',
        'recovery_codes',
        'access_token',
        'refresh_token',
        'plain_text_token',
        'client_secret',
        'authorization',
        'two_factor_recovery_codes',
        // Password lifecycle (docs/password-security-policy.md).
        'new_password',
        'temporary_password',
        'user_password',
        'password_hash',
        'reset_token',
        'token',
    ];

    /**
     * The class an audit row names. A published read model (ADR 0017) stands for
     * its owner's record, so the row names that record's model, as the owner's
     * own audit rows do.
     */
    private function auditableType(Model $auditable): string
    {
        if ($auditable instanceof ReadOnlyModel) {
            return Relation::getMorphedModel($auditable->getMorphClass()) ?? $auditable::class;
        }

        return $auditable::class;
    }

    public function execute(
        AuditEventType $eventType,
        ?User $actor,
        ?Model $auditable = null,
        ?string $organizationId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?Request $request = null,
    ): AuditLog {
        $organizationId = $this->validOrganizationId($organizationId);
        // Core actions are called without the request; inside an HTTP request (the
        // correlation middleware has run) its IP and user agent still belong on the row.
        if ($request === null && app()->bound('request') && app('request')->attributes->has('correlation_id')) {
            $request = app('request');
        }

        return AuditLog::query()->create([
            'actor_user_id' => $actor?->getKey(),
            'actor_type' => $actor ? $actor::class : null,
            'event_type' => $eventType,
            'auditable_type' => $auditable ? $this->auditableType($auditable) : null,
            'auditable_id' => $auditable?->getKey(),
            'organization_id' => $organizationId,
            'old_values' => $this->redact($oldValues),
            'new_values' => $this->redact($newValues),
            'reason' => $reason,
            'request_id' => $this->correlationId(),
            'request_ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * The request's correlation id (RequestCorrelationId, also on the response
     * header, error bodies and api_request_logs), so audit rows can be joined
     * to the request that wrote them. The column is a uuid on PostgreSQL, so a
     * client-sent id that is not a UUID (allowed by RequestCorrelationId) is
     * never written: outside a request, or for such an id, a fresh id is used.
     */
    private function correlationId(): string
    {
        $id = app()->bound('correlation_id') ? (string) app('correlation_id') : '';

        return Str::isUuid($id) ? $id : (string) Str::uuid7();
    }

    /** Strip sensitive fields from value arrays before persisting to the audit log. */
    private function redact(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $redacted = [];

        foreach ($values as $key => $value) {
            $redacted[$key] = match (true) {
                in_array(strtolower((string) $key), self::REDACTED_KEYS, true) => '[REDACTED]',
                // Nested payloads (item lists, settings groups) are redacted too.
                is_array($value) => $this->redact($value),
                default => $value,
            };
        }

        return $redacted;
    }

    private function validOrganizationId(?string $organizationId): ?string
    {
        if ($organizationId === null) {
            return null;
        }

        return Organization::query()->whereKey($organizationId)->exists()
            ? $organizationId
            : null;
    }
}
