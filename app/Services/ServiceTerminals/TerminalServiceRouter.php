<?php

declare(strict_types=1);

namespace App\Services\ServiceTerminals;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Cafeteria\Contracts\CafeteriaDirectory;
use Modules\Cafeteria\Contracts\CafeteriaTerminalScan;
use Modules\Entitlements\Contracts\CardServiceAuthorization;
use Modules\Entitlements\Contracts\ReadModels\ServicePointRecord;
use Modules\Entitlements\Contracts\ReadModels\ServiceTypeRecord;
use Modules\IdCards\Contracts\Data\TerminalServiceOutcome;
use Modules\IdCards\Contracts\Data\TerminalServiceRequest;
use Modules\IdCards\Contracts\TerminalServices;
use Ramsey\Uuid\Uuid;

/**
 * Sends a verified card at a terminal to the service the terminal stands in
 * front of, and names those services for the terminal registry (ADR 0056).
 *
 * This is the one place that knows both sides: the ID card module holds a
 * terminal's service point and cafeteria as ids, and the services (Entitlements,
 * Cafeteria) know nothing of terminals. Meals go to the Cafeteria; every other
 * service is an entitlement check and transaction.
 */
final class TerminalServiceRouter implements TerminalServices
{
    public function __construct(
        private readonly CafeteriaDirectory $cafeteriaDirectory,
        private readonly CafeteriaTerminalScan $cafeteriaScan,
        private readonly CardServiceAuthorization $authorization,
    ) {}

    public function servicePoints(): array
    {
        return ServicePointRecord::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (ServicePointRecord $point): array => ['id' => (string) $point->id, 'name' => (string) $point->name])->all();
    }

    public function cafeterias(): array
    {
        return array_map(fn (array $c): array => ['id' => (string) $c['id'], 'name_en' => (string) $c['name_en']], $this->cafeteriaDirectory->locations());
    }

    public function serviceTypeCodes(): array
    {
        return ServiceTypeRecord::query()->orderBy('code')->get(['code'])->pluck('code')->all();
    }

    public function servicePointsById(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return ServicePointRecord::query()->whereKey($ids)->get(['id', 'name'])
            ->mapWithKeys(fn (ServicePointRecord $point): array => [(string) $point->id => ['id' => (string) $point->id, 'name' => (string) $point->name]])->all();
    }

    public function cafeteriasById(array $ids): array
    {
        $found = [];
        foreach ($this->cafeterias() as $cafeteria) {
            if (in_array($cafeteria['id'], $ids, true)) {
                $found[$cafeteria['id']] = $cafeteria;
            }
        }

        return $found;
    }

    public function serve(TerminalServiceRequest $service, Request $request): TerminalServiceOutcome
    {
        $serviceType = ServiceTypeRecord::query()->where('code', $service->serviceTypeCode)->first();
        $point = $service->servicePointId === null ? null : ServicePointRecord::query()->whereKey($service->servicePointId)->lockForUpdate()->first();

        if (! $serviceType || ! $point || $point->status !== 'active' || $point->service_type_id !== $serviceType->id) {
            return TerminalServiceOutcome::notAllowed();
        }

        if ($serviceType->code === 'cafeteria') {
            // The cafeteria comes from the registered terminal, never from the
            // request. A terminal's meal_amount stays in the signed context
            // but is not money: the employee organization's policy prices it.
            $scan = $service->cafeteriaId === null ? null : $this->cafeteriaScan->scan($service->cardId, $service->cafeteriaId, (string) $point->id, [
                'usage_mode' => $service->usageMode,
                // Bound by secure challenge; one uuid per terminal + reference, so
                // a retried request finds the first transaction. scan_nonce is a
                // uuid column: a sha256 hex did not fit it on MySQL or PostgreSQL.
                'scan_nonce' => $service->reference !== null
                    ? Uuid::uuid5(Uuid::NAMESPACE_URL, 'urn:euisis:nfc-scan:'.$service->terminalId.':'.$service->reference)->toString()
                    : (string) Str::uuid(),
                'service_terminal_id' => $service->terminalId,
            ], $request, ! $service->record);

            if ($scan === null) {
                return TerminalServiceOutcome::notAllowed();
            }

            // Denials carry result_code 'rejected'; the specific cause lives in denial_reason.
            return new TerminalServiceOutcome($scan->allowed, (string) ($scan->denialReason ?? $scan->resultCode), (bool) $scan->duplicate, $scan->transactionNumber);
        }

        // The entitlement check and the transaction belong to Entitlements.
        $outcome = $this->authorization->authorizeCard($service->cardId, (string) $serviceType->id, (string) $point->id, $service->record, $service->reference, $request);

        return new TerminalServiceOutcome($outcome->allowed, (string) $outcome->resultCode, false, $outcome->transactionReference);
    }
}
