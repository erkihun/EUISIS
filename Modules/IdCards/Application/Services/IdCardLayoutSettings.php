<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Services;

use Modules\IdCards\Contracts\Data\IdCardTemplate;

/**
 * Validated, clamped layout settings for card rendering.
 * All color fields are safe hex strings; numeric fields are within safe ranges.
 */
final readonly class IdCardLayoutSettings
{
    public function __construct(
        public IdCardTemplate $template,

        // Front colors
        public string $frontBgFrom,
        public string $frontBgTo,
        public string $frontTextPrimary,
        public string $frontTextSecondary,

        // Back colors
        public string $backBgFrom,
        public string $backBgTo,
        public string $backTextColor,

        // Text labels (localized from system settings)
        public string $cityNameEn,
        public string $cityNameAm,
        public string $bureauNameEn,
        public string $bureauNameAm,
        public string $backNoticeAm,
        public string $backNoticeEn,
        public string $verificationUrl,
        public string $supportContact,

        // Feature flags. Which employee details print, the header logos and
        // the signature are chosen per template, not here.
        public bool $showMagneticStripe,
        public bool $showPhoto,
        public bool $showCardNumber,
        public bool $showQr,
        public bool $showReturnNotice,

        // Sizing
        public int $qrSize,        // pixels, 64–200
        public string $padding,    // 'compact' | 'normal' | 'spacious'

        // Font size labels
        public string $nameFontSize,   // 'xs' | 'sm' | 'base' | 'lg'
        public string $labelFontSize,  // 'xs' | 'sm'
    ) {}
}
