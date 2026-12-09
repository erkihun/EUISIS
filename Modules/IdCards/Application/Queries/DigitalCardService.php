<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use Modules\IdCards\Application\Services\CardQrPayloadService;
use Modules\IdCards\Application\Services\IdCardQrCodeRenderer;
use Modules\IdCards\Application\Services\IdCardRenderDataFactory;
use Modules\IdCards\Application\Services\IdCardSvgRenderer;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Contracts\Data\DigitalCard;
use Modules\IdCards\Contracts\DigitalCards;
use Modules\IdCards\Domain\Models\IdCard;

final class DigitalCardService implements DigitalCards
{
    public function __construct(
        private readonly IdCardRenderDataFactory $renderData,
        private readonly IdCardSvgRenderer $renderer,
        private readonly IdCardQrCodeRenderer $qr,
        private readonly CardQrPayloadService $qrPayload,
    ) {}

    public function forHolder(string $employeeId): ?DigitalCard
    {
        $card = IdCard::query()
            ->where('employee_id', $employeeId)
            ->where('is_current', true)
            ->with([
                'employee.currentAssignment.organization',
                'employee.currentAssignment.organizationUnit',
                'employee.currentAssignment.position',
            ])
            ->first();

        // Only a card that would pass a check is shown as one.
        if ($card === null || $card->status !== CardStatus::Active) {
            return null;
        }

        $data = $this->renderData->make($card);
        $url = $this->qrPayload->buildStableQrUrl($card);

        return new DigitalCard(
            cardNumber: (string) $card->card_number,
            orientation: $data->orientation,
            frontImage: self::dataUri($this->renderer->renderFront($data)),
            backImage: self::dataUri($this->renderer->renderBack($data)),
            qrImage: $this->qr->asSvgDataUri($url, 320),
            verificationUrl: $url,
        );
    }

    private static function dataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
