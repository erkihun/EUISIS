<?php

declare(strict_types=1);

namespace Modules\Entitlements\Application\Actions\ServiceTransactions;

use App\Actions\Audit\WriteAuditLogAction;
use App\Backbone\Contracts\CredentialLookup;
use App\Backbone\Contracts\ServiceEligibility;
use App\Backbone\Data\CredentialFormat;
use App\Enums\AuditEventType;
use App\Models\ExternalApplication;
use App\Models\User;
use App\Services\Integration\IntegrationAccessService;
use Illuminate\Http\Request;
use Modules\Entitlements\Contracts\Data\EntitlementStatus;
use Modules\Entitlements\Domain\Models\Entitlement;
use Modules\Entitlements\Domain\Models\ServiceProvider;
use Modules\Entitlements\Domain\Models\ServiceType;
use Modules\IdCards\Contracts\CardVerificationLog;
use Modules\IdCards\Contracts\Data\NewCardVerification;
use Modules\IdCards\Contracts\ReadModels\IdCardRecord;

readonly class VerifyCardForServiceAction
{
    public function __construct(
        private WriteAuditLogAction $writeAuditLogAction,
        private ServiceEligibility $serviceEligibility,
        private CredentialLookup $credentials,
        private IntegrationAccessService $integrationAccess,
    ) {}

    public function execute(string $token, ServiceType $serviceType, ?ServiceProvider $provider, ?User $actor = null, ?Request $request = null): array
    {
        // Token format "<card id>|<raw token>" (no PII), parsed and checked against
        // the stored SHA-256 hash by the backbone credential lookup.
        $credential = $this->credentials->resolveScan($token, CredentialFormat::Token);
        $card = $credential === null ? null : IdCardRecord::query()
            ->with('employee.currentAssignment')
            ->find($credential->cardRecordUuid);

        if ($card === null) {
            return $this->deny('invalid_token', null, $serviceType, $provider, $actor, $request);
        }

        return $this->verifyResolvedCard($card, $serviceType, $provider, $actor, $request);
    }

    public function verifyResolvedCard(IdCardRecord $card, ServiceType $serviceType, ?ServiceProvider $provider, ?User $actor = null, ?Request $request = null): array
    {
        $serviceEligibility = $this->serviceEligibility->checkCard(
            (string) $card->getKey(),
            $serviceType->code,
            null,
            $actor,
            $provider === null ? null : (string) $provider->id,
            $request,
        );

        if (! $serviceEligibility->eligible) {
            return $this->deny((string) $serviceEligibility->reasonCode, $card, $serviceType, $provider, $actor, $request);
        }

        if ($card->employee->currentAssignment === null) {
            return $this->deny('no_active_assignment', $card, $serviceType, $provider, $actor, $request);
        }

        // Organization scope = WHERE: a registered application serves only the
        // organizations it is granted (organization_access and grants), as on the
        // integration routes. The card's state is withheld from an out-of-scope caller.
        $principal = $request?->user();
        if ($principal instanceof ExternalApplication && ! $this->integrationAccess->principalCanAccessOrganization(
            $principal,
            (string) $card->employee->currentAssignment->organization_id,
        )) {
            return $this->deny('outside_organization_scope', $card, $serviceType, $provider, $actor, $request, withholdStatus: true);
        }

        if ($provider !== null && $provider->service_type_id !== $serviceType->id) {
            return $this->deny('service_not_allowed', $card, $serviceType, $provider, $actor, $request);
        }

        if ($provider !== null && $provider->status !== 'active') {
            return $this->deny('provider_inactive', $card, $serviceType, $provider, $actor, $request);
        }

        if (
            $provider !== null
            && $actor !== null
            && $actor->hasRole(['Service Provider User', 'Settlement Officer'])
            && ! $actor->hasRole(['Super Admin', 'City Admin'])
        ) {
            $allowedForProvider = $actor->organizationScopes->contains(
                fn ($scope) => ($scope->service_provider_id === null || $scope->service_provider_id === $provider->id)
                    && ($scope->service_type_id === null || $scope->service_type_id === $serviceType->id)
            );

            if (! $allowedForProvider) {
                return $this->deny('provider_scope_denied', $card, $serviceType, $provider, $actor, $request);
            }
        }

        $entitlement = Entitlement::query()
            ->where('employee_id', $card->employee_id)
            ->where('service_type_id', $serviceType->id)
            ->when($provider !== null, fn ($query) => $query->where(function ($nested) use ($provider): void {
                $nested->whereNull('service_provider_id')->orWhere('service_provider_id', $provider->id);
            }))
            ->where('status', EntitlementStatus::Active->value)
            ->where(function ($query): void {
                $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', now()->toDateString());
            })
            ->where(function ($query): void {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->toDateString());
            })
            ->first();

        if ($entitlement === null) {
            return $this->deny('entitlement_missing', $card, $serviceType, $provider, $actor, $request);
        }

        if ($entitlement->quota_limit !== null && $entitlement->quota_used >= $entitlement->quota_limit) {
            return $this->deny('quota_exhausted', $card, $serviceType, $provider, $actor, $request);
        }

        $response = [
            'allowed' => true,
            'result_code' => 'verified',
            'card_status' => $card->status->value,
            'employee_status' => $card->employee->status->value,
            'service_type' => $serviceType->code,
            'quota_remaining' => $entitlement->quota_limit !== null ? max(0, $entitlement->quota_limit - $entitlement->quota_used) : null,
        ];

        // The verification record belongs to the ID card module.
        app(CardVerificationLog::class)->record(new NewCardVerification(
            cardId: (string) $card->id,
            serviceTypeId: (string) $serviceType->id,
            servicePointId: $provider === null ? null : (string) $provider->id,
            resultCode: 'verified',
            allowed: true,
            requestIp: $request?->ip(),
            requestUserAgent: $request?->userAgent(),
            responsePayload: $response,
        ));

        $this->writeAuditLogAction->execute(
            AuditEventType::VerificationPerformed,
            $actor,
            $card,
            $card->employee->currentAssignment?->organization_id,
            newValues: $response,
            request: $request,
        );

        return $response;
    }

    private function deny(string $resultCode, ?IdCardRecord $card, ServiceType $serviceType, ?ServiceProvider $provider, ?User $actor, ?Request $request, bool $withholdStatus = false): array
    {
        $messageKey = "service-eligibility.reasons.{$resultCode}";
        $localizedMessage = __($messageKey);
        $response = [
            'allowed' => false,
            'result_code' => $resultCode,
            'denial_reason' => $localizedMessage === $messageKey
                ? str_replace('_', ' ', $resultCode)
                : $localizedMessage,
            'card_status' => $withholdStatus ? null : $card?->status?->value,
            'employee_status' => $withholdStatus ? null : $card?->employee?->status?->value,
            'service_type' => $serviceType->code,
        ];

        app(CardVerificationLog::class)->record(new NewCardVerification(
            cardId: $card === null ? null : (string) $card->id,
            serviceTypeId: (string) $serviceType->id,
            servicePointId: $provider === null ? null : (string) $provider->id,
            resultCode: $resultCode,
            allowed: false,
            requestIp: $request?->ip(),
            requestUserAgent: $request?->userAgent(),
            responsePayload: $response,
        ));

        $this->writeAuditLogAction->execute(
            AuditEventType::VerificationPerformed,
            $actor,
            $card,
            $card?->employee?->currentAssignment?->organization_id,
            newValues: $response,
            request: $request,
        );

        return $response;
    }
}
