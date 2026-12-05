<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use Modules\IdCards\Contracts\CardVerificationLog;
use Modules\IdCards\Contracts\Data\NewCardVerification;
use Modules\IdCards\Domain\Models\CardVerification;

final class CardVerificationRecorder implements CardVerificationLog
{
    public function record(NewCardVerification $verification): void
    {
        CardVerification::query()->create([
            'id_card_id' => $verification->cardId,
            'service_type_id' => $verification->serviceTypeId,
            'service_provider_id' => $verification->servicePointId,
            'result_code' => $verification->resultCode,
            'allowed' => $verification->allowed,
            'request_ip' => $verification->requestIp,
            'request_user_agent' => $verification->requestUserAgent,
            'response_payload' => $verification->responsePayload,
        ]);
    }
}
