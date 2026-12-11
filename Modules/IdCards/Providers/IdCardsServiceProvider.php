<?php

declare(strict_types=1);

namespace Modules\IdCards\Providers;

use App\Backbone\Contracts\CardCredentialStatus;
use App\Backbone\Contracts\CredentialLookup;
use App\Backbone\Contracts\CredentialVerification;
use App\Backbone\Contracts\ServiceEligibility;
use App\Enums\CodeRuleEntityType;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\Position;
use App\Services\CodeGeneration\CodeRuleTargetRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\IdCards\Application\Adapters\BackboneCredentialVerification;
use Modules\IdCards\Application\Adapters\CardBasedServiceEligibility;
use Modules\IdCards\Application\Adapters\IdCardCredentialLookup;
use Modules\IdCards\Application\Adapters\IdCardCredentialStatus;
use Modules\IdCards\Application\Observers\EmployeeAssignmentCardImpactObserver;
use Modules\IdCards\Application\Observers\EmployeeCardImpactObserver;
use Modules\IdCards\Application\Policies\CardPrintBatchPolicy;
use Modules\IdCards\Application\Policies\CardRequestPolicy;
use Modules\IdCards\Application\Policies\IdCardPolicy;
use Modules\IdCards\Application\Queries\CardDesignCatalog;
use Modules\IdCards\Application\Queries\CardExportCapability;
use Modules\IdCards\Application\Queries\CardVerificationRecorder;
use Modules\IdCards\Application\Queries\DigitalCardService;
use Modules\IdCards\Application\Queries\EmployeeCardsService;
use Modules\IdCards\Application\Queries\MistakenRegistrationCardsService;
use Modules\IdCards\Application\Queries\NfcCardScanResolver;
use Modules\IdCards\Application\Queries\QrCodeImageRenderer;
use Modules\IdCards\Application\Services\QrPayloadSecurityValidator;
use Modules\IdCards\Contracts\CardDesigns;
use Modules\IdCards\Contracts\CardExports;
use Modules\IdCards\Contracts\CardVerificationLog;
use Modules\IdCards\Contracts\DigitalCards;
use Modules\IdCards\Contracts\EmployeeCards;
use Modules\IdCards\Contracts\MistakenRegistrationCards;
use Modules\IdCards\Contracts\NfcCardScans;
use Modules\IdCards\Contracts\QrCodeImages;
use Modules\IdCards\Domain\Models\CardIssuance;
use Modules\IdCards\Domain\Models\CardPrintBatch;
use Modules\IdCards\Domain\Models\CardPrintBatchItem;
use Modules\IdCards\Domain\Models\CardPrinterProfile;
use Modules\IdCards\Domain\Models\CardReplacement;
use Modules\IdCards\Domain\Models\CardRequest;
use Modules\IdCards\Domain\Models\CardVerification;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Domain\Models\IdCardPrintSnapshot;
use Modules\IdCards\Domain\Models\IdCardTemplate;
use Modules\IdCards\Domain\Models\NfcCredential;
use Modules\IdCards\Domain\Models\NfcVerificationLog;
use Modules\IdCards\Domain\Models\PublicIdCheckOtp;
use Modules\IdCards\Domain\Models\ServiceTerminal;
use Modules\IdCards\Infrastructure\Console\AuditCardReplacementLinks;
use Modules\IdCards\Infrastructure\Console\BackfillCardPublicUuids;
use Modules\IdCards\Infrastructure\Console\BackfillIdCardQrPayloads;
use Modules\IdCards\Infrastructure\Console\ExpireIdCards;
use Modules\IdCards\Infrastructure\Console\FreezeIssuedQrPayloads;
use Modules\IdCards\Infrastructure\Console\GenerateQrSigningKey;
use Modules\IdCards\Infrastructure\Console\PruneNfcChallenges;

/**
 * Everything the application needs to know about the ID card module (ADR 0056):
 * cards, card requests, printing and templates, the public ID checker, NFC
 * credentials and terminals.
 *
 * It fills the Core's credential contracts (App\Backbone), so services that
 * only need "is this card valid, and whose is it" never see a card record. Its
 * own contracts serve the rest: My Portal, the feedback QR pages, transfers.
 * The services a terminal stands in front of come to it through the
 * TerminalServices extension point, bound by the application. Its routes stay
 * in routes/web.php and routes/api.php, which name its controllers.
 */
final class IdCardsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The Core's credential contracts.
        // One instance per request: it remembers the addresses of kept QR texts (ADR 0073).
        $this->app->scoped(QrPayloadSecurityValidator::class);
        $this->app->singleton(CardCredentialStatus::class, IdCardCredentialStatus::class);
        $this->app->singleton(CredentialLookup::class, IdCardCredentialLookup::class);
        $this->app->singleton(CredentialVerification::class, BackboneCredentialVerification::class);
        $this->app->singleton(ServiceEligibility::class, CardBasedServiceEligibility::class);

        $this->app->bind(QrCodeImages::class, QrCodeImageRenderer::class);
        $this->app->bind(NfcCardScans::class, NfcCardScanResolver::class);
        $this->app->bind(EmployeeCards::class, EmployeeCardsService::class);
        $this->app->bind(DigitalCards::class, DigitalCardService::class);
        $this->app->bind(MistakenRegistrationCards::class, MistakenRegistrationCardsService::class);
        $this->app->bind(CardDesigns::class, CardDesignCatalog::class);
        $this->app->bind(CardExports::class, CardExportCapability::class);
        $this->app->bind(CardVerificationLog::class, CardVerificationRecorder::class);
    }

    public function boot(): void
    {
        // Moved models keep their old class names in the database (audit logs, documents, notifications).
        Relation::morphMap([
            'App\Models\CardIssuance' => CardIssuance::class,
            'App\Models\CardPrintBatch' => CardPrintBatch::class,
            'App\Models\CardPrintBatchItem' => CardPrintBatchItem::class,
            'App\Models\CardPrinterProfile' => CardPrinterProfile::class,
            'App\Models\CardReplacement' => CardReplacement::class,
            'App\Models\CardRequest' => CardRequest::class,
            'App\Models\CardVerification' => CardVerification::class,
            'App\Models\IdCard' => IdCard::class,
            'App\Models\IdCardPrintSnapshot' => IdCardPrintSnapshot::class,
            'App\Models\IdCardTemplate' => IdCardTemplate::class,
            'App\Models\NfcCredential' => NfcCredential::class,
            'App\Models\NfcVerificationLog' => NfcVerificationLog::class,
            'App\Models\PublicIdCheckOtp' => PublicIdCheckOtp::class,
            'App\Models\ServiceTerminal' => ServiceTerminal::class,
        ]);

        Gate::policy(IdCard::class, IdCardPolicy::class);
        Gate::policy(CardRequest::class, CardRequestPolicy::class);
        Gate::policy(CardPrintBatch::class, CardPrintBatchPolicy::class);

        // A change to what is printed on a card marks the card for reprint.
        Employee::observe(EmployeeCardImpactObserver::class);
        EmployeeAssignment::observe(EmployeeAssignmentCardImpactObserver::class);
        Organization::observe(EmployeeAssignmentCardImpactObserver::class);
        Position::observe(EmployeeAssignmentCardImpactObserver::class);

        // Numbers the module's records take from code rules.
        CodeRuleTargetRegistry::registerTarget(CodeRuleEntityType::IdCard, [
            'model' => IdCard::class,
            'table' => 'id_cards',
            'code_column' => 'card_number',
            'label' => 'ID Card Number',
            'immutable_after_create' => true,
        ]);
        CodeRuleTargetRegistry::registerCollisionCheck(CodeRuleEntityType::IdCard, IdCard::class, 'card_number');
        CodeRuleTargetRegistry::registerCollisionCheck(CodeRuleEntityType::CardPrintBatch, CardPrintBatch::class, 'batch_number');

        /*
         * Public ID Checker. Keyed on card + IP so one abusive client cannot
         * spend another card's budget, and so a single card cannot be used to
         * spam its holder with codes from many addresses.
         */
        RateLimiter::for('id-checker-send-otp', fn (Request $request): array => [
            Limit::perMinutes(10, 3)->by('pic-send:'.$request->route('cardUuid').'|'.$request->ip()),
            // Second ceiling: one IP may not farm codes across many cards.
            Limit::perMinutes(10, 10)->by('pic-send-ip:'.$request->ip()),
            // Third and fourth: one card, whoever asks. Every code is a message
            // to the holder's own phone, so many callers — or one behind many
            // addresses — may not bury a holder in them (ADR 0074).
            Limit::perHour(self::otpCeiling('hour', 6))->by('pic-send-card-hour:'.$request->route('cardUuid')),
            Limit::perDay(self::otpCeiling('day', 20))->by('pic-send-card-day:'.$request->route('cardUuid')),
        ]);
        RateLimiter::for('id-checker-verify-otp', fn (Request $request): array => [
            Limit::perMinute(5)->by('pic-verify:'.$request->route('cardUuid').'|'.$request->ip()),
        ]);

        $this->commands([
            AuditCardReplacementLinks::class,
            BackfillCardPublicUuids::class,
            BackfillIdCardQrPayloads::class,
            ExpireIdCards::class,
            FreezeIssuedQrPayloads::class,
            GenerateQrSigningKey::class,
            PruneNfcChallenges::class,
        ]);
    }

    /** Codes one card may be sent per hour or day (config id_cards.otp_sends_per_card), never below one. */
    private static function otpCeiling(string $window, int $default): int
    {
        $ceiling = config('id_cards.otp_sends_per_card.'.$window);

        return is_numeric($ceiling) && (int) $ceiling >= 1 ? (int) $ceiling : $default;
    }
}
