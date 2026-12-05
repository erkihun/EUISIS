<?php

namespace Modules\IdCards\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Modules\IdCards\Http\Resources\NfcVerificationResource;
use Modules\IdCards\Application\Services\CredentialVerificationService;
use Modules\IdCards\Application\Services\Nfc\NfcAudit;
use Modules\IdCards\Application\Services\Nfc\NfcPayloadParser;
use Modules\IdCards\Application\Services\Nfc\NfcVerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\IdCards\Contracts\Data\TerminalServiceRequest;
use Modules\IdCards\Contracts\TerminalServices;

class NfcController extends Controller
{
    public function challenge(Request $request, NfcPayloadParser $parser, NfcVerificationService $service)
    {
        $result = $service->challenge($parser->parse($request), $request);

        return response()->json($result, isset($result['challenge']) ? 200 : 403);
    }

    public function verify(Request $request)
    {
        return $this->run($request, 'verify');
    }

    public function eligibility(Request $request)
    {
        return $this->run($request, 'eligibility');
    }

    public function record(Request $request)
    {
        return $this->run($request, 'record');
    }

    private function run(Request $request, string $purpose)
    {
        $payload = app(NfcPayloadParser::class)->parse($request);
        if ($purpose !== 'verify') {
            $request->validate(['service_type' => 'required|string|max:64']);
        }
        if ($purpose === 'record') {
            $request->validate(['reference' => 'required|uuid']);
        }
        $result = DB::transaction(function () use ($request, $payload, $purpose) {
            $result = app(CredentialVerificationService::class)->verify('nfc', $payload, $request, $purpose);
            if (! $result['valid'] || $purpose === 'verify') {
                return $result;
            }
            $terminal = $result['terminal'];
            $card = $result['card'];
            // Which service this is, and whether it is allowed, is the service's own answer.
            $outcome = app(TerminalServices::class)->serve(new TerminalServiceRequest(
                cardId: (string) $card->getKey(),
                terminalId: (string) $terminal->id,
                servicePointId: $terminal->provider_id === null ? null : (string) $terminal->provider_id,
                cafeteriaId: $terminal->cafeteria_provider_id === null ? null : (string) $terminal->cafeteria_provider_id,
                serviceTypeCode: (string) $payload['service_type'],
                record: $purpose === 'record',
                reference: $payload['reference'] ?? null,
                usageMode: (string) ($payload['usage_mode'] ?? 'single_day'),
            ), $request);
            $allowed = $outcome->allowed;
            $reason = $outcome->duplicate ? 'ALREADY_SERVED' : $this->reason($outcome->reason);
            $transactionReference = $outcome->transactionReference;

            $result['eligible'] = $allowed;
            $result['reason_code'] = $allowed ? null : $reason;
            $result['transaction_reference'] = $transactionReference;
            app(NfcAudit::class)->record($purpose === 'record' ? 'service_transaction' : 'service_eligibility', $allowed, $result['reason_code'], $result['credential_model'], $terminal, $request);

            return $result;
        });

        return response()->json((new NfcVerificationResource($result))->resolve(), $result['valid'] && $result['eligible'] !== false ? 200 : 403);
    }

    private function reason(string $reason): string
    {
        return match ($reason) {
            'already_scanned_today', 'no_available_subsidy', 'duplicate_transaction', 'entitlement_already_consumed' => 'ALREADY_SERVED',
            'employee_inactive' => 'EMPLOYEE_INACTIVE',
            'id_card_expired' => 'CARD_EXPIRED', 'id_card_lost' => 'CARD_LOST',
            'id_card_replaced' => 'CARD_REPLACED', 'id_card_revoked' => 'CARD_REVOKED',
            'no_active_id_card', 'id_card_not_active', 'id_card_suspended', 'id_card_pending' => 'CARD_INACTIVE',
            default => 'SERVICE_NOT_ALLOWED',
        };
    }
}
