<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Modules\IdCards\Application\Services\CardQrPayloadService;
use Modules\IdCards\Application\Services\CardQrSigner;
use Modules\IdCards\Application\Services\IdCardRenderDataFactory;
use Modules\IdCards\Application\Services\IdCardSvgRenderer;
use Modules\IdCards\Application\Services\QrPayloadContainsPiiException;
use Modules\IdCards\Application\Services\QrPayloadParser;
use Modules\IdCards\Application\Services\QrPayloadSecurityValidator;
use Modules\IdCards\Contracts\Data\CardStatus;

require_once __DIR__.'/IdCardFrontHelpers.php';

/*
 * ADR 0073: a QR that has been handed out does not change. A card in
 * circulation keeps the exact text its QR carries through every later change
 * of settings, and the addresses printed on cards, feedback sheets and letters
 * stay reachable. A test here that fails means a printed QR would stop working
 * or come out different: change the code, not the test.
 */

function stabilityService(): CardQrPayloadService
{
    return app(CardQrPayloadService::class);
}

it('keeps an issued card\'s QR text when the site address changes', function (): void {
    config()->set('app.url', 'https://first.example.test');
    $card = frontCard();
    $issued = stabilityService()->buildStableQrUrl($card);

    config()->set('app.url', 'https://second.example.test');

    expect($issued)->toStartWith('https://first.example.test/id-checker/')
        ->and(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($issued);
});

it('still prints an issued card after its address is no longer the configured one', function (): void {
    // An address whose words would otherwise be read as field names.
    config()->set('app.url', 'https://service.transport-bureau.example.org');
    $card = frontCard();
    $issued = stabilityService()->buildStableQrUrl($card);

    config()->set('app.url', 'https://new.example.test');
    $this->app->forgetScopedInstances();

    $svg = app(IdCardSvgRenderer::class)->renderBack(app(IdCardRenderDataFactory::class)->make($card->fresh()));

    expect($svg)->toContain('<svg')
        ->and(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($issued);

    // The allowance covers the kept address only: employee data behind it is still refused.
    expect(fn () => app(QrPayloadSecurityValidator::class)->assertSafe('https://service.transport-bureau.example.org/id-checker/employee_number-12345'))
        ->toThrow(QrPayloadContainsPiiException::class);
});

it('keeps an issued card\'s QR text when a short QR domain is set up later', function (): void {
    $card = frontCard();
    $issued = stabilityService()->buildStableQrUrl($card);

    config()->set('id_cards.qr.base_url', 'https://q.example.test');
    config()->set('id_cards.qr.short_url_enabled', true);

    expect(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($issued);
});

it('keeps an issued card\'s QR text when signing is switched on, off or re-keyed later', function (): void {
    $card = frontCard();
    $issued = stabilityService()->buildStableQrUrl($card);

    $pair = CardQrSigner::generateKeyPair();
    config()->set('id_cards.qr.signing.key_id', '1');
    config()->set('id_cards.qr.signing.private_key', $pair['private']);
    expect(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($issued);

    config()->set('id_cards.qr.signing.key_id', null);
    config()->set('id_cards.qr.signing.private_key', null);
    expect(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($issued);
});

it('keeps an issued card\'s QR text when the payload version setting changes', function (): void {
    $card = frontCard();
    $issued = stabilityService()->buildStableQrUrl($card);

    config()->set('security.id_card_qr_payload_version', 9);

    expect(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($issued);
});

it('lets a card still waiting to be printed follow the settings, then fixes it once printed', function (): void {
    $card = frontCard();
    $card->forceFill(['status' => CardStatus::PendingPrint, 'issued_at' => null, 'printed_at' => null, 'activated_at' => null])->save();

    config()->set('app.url', 'https://first.example.test');
    $draft = stabilityService()->buildStableQrUrl($card->fresh());
    config()->set('app.url', 'https://second.example.test');
    $atPrint = stabilityService()->buildStableQrUrl($card->fresh());

    $card->forceFill(['status' => CardStatus::Printed, 'printed_at' => now()])->save();
    config()->set('app.url', 'https://third.example.test');

    expect($draft)->toStartWith('https://first.example.test/')
        ->and($atPrint)->toStartWith('https://second.example.test/')
        ->and(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($atPrint);
});

it('gives a new QR text only when the reference is deliberately rotated', function (): void {
    $card = frontCard();
    $issued = stabilityService()->buildStableQrUrl($card);

    stabilityService()->rotateQrReference($card, User::factory()->create(), 'lost card');
    $rotated = stabilityService()->buildStableQrUrl($card->fresh());

    expect($rotated)->not->toBe($issued)
        ->and($rotated)->toEndWith('/'.$card->fresh()->public_card_uuid)
        ->and(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($rotated);
});

it('keeps the QR text of every card in circulation with one command, and leaves the print queue alone', function (): void {
    config()->set('app.url', 'https://first.example.test');
    $card = frontCard();

    $this->artisan('id-cards:freeze-qr-payloads', ['--dry-run' => true])->assertSuccessful();
    expect($card->fresh()->qr_frozen_payload)->toBeNull();

    $this->artisan('id-cards:freeze-qr-payloads')->assertSuccessful();
    $kept = $card->fresh()->qr_frozen_payload;

    config()->set('app.url', 'https://second.example.test');

    expect($kept)->toBe('https://first.example.test/id-checker/'.$card->public_card_uuid)
        ->and(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($kept);
});

it('gives cards in circulation the new address only when a move is ordered, and keeps the card reference', function (): void {
    config()->set('app.url', 'http://196.189.60.81:8000');
    $card = frontCard();
    $issued = stabilityService()->buildStableQrUrl($card);
    $uuid = $card->public_card_uuid;

    config()->set('app.url', 'http://196.189.60.85:8000');
    expect(stabilityService()->buildStableQrUrl($card->fresh()))->toBe($issued);

    $this->artisan('id-cards:freeze-qr-payloads', ['--readdress' => true, '--dry-run' => true])->assertSuccessful();
    expect($card->fresh()->qr_frozen_payload)->toBe($issued);

    $this->artisan('id-cards:freeze-qr-payloads', ['--readdress' => true])->assertSuccessful();

    expect(stabilityService()->buildStableQrUrl($card->fresh()))->toBe('http://196.189.60.85:8000/id-checker/'.$uuid)
        ->and($card->fresh()->public_card_uuid)->toBe($uuid)
        // The plastic printed under the old address still names the same card.
        ->and(app(QrPayloadParser::class)->parse($issued))->toBe($uuid);
});

it('still resolves every address shape a card has ever been printed with', function (string $printed): void {
    $uuid = '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b';

    expect(app(QrPayloadParser::class)->parse(str_replace('{uuid}', $uuid, $printed)))->toBe($uuid);
})->with([
    'checker link' => 'https://any-domain.example/id-checker/{uuid}',
    'signed checker link' => 'https://any-domain.example/id-checker/{uuid}/1.c2lnbmF0dXJl',
    'short link' => 'https://q.example/c/{uuid}',
    'legacy public page' => 'https://any-domain.example/verify/card/{uuid}',
    'bare reference' => '{uuid}',
]);

it('keeps the addresses printed on cards, feedback sheets and letters where they are', function (string $name, string $uri): void {
    $route = Route::getRoutes()->getByName($name);

    expect($route)->not->toBeNull()
        ->and($route->uri())->toBe($uri)
        ->and($route->methods())->toContain('GET');
})->with([
    'card checker' => ['id-checker.show', 'id-checker/{cardUuid}'],
    'signed card checker' => ['id-checker.show-signed', 'id-checker/{cardUuid}/{signature}'],
    'legacy card page' => ['id-cards.verify.public', 'verify/card/{publicCardUuid}'],
    'employee feedback QR' => ['service-feedback.show', 'service-feedback/{token}'],
    'institution feedback QR' => ['public-feedback.organization.show', 'feedback/{token}'],
    'letter verification QR' => ['letters.verify', 'verify/letter/{code}'],
]);
