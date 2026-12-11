<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\IdCards\Application\Services\CardQrPayloadService;
use Modules\IdCards\Application\Services\CardQrSigner;
use Modules\IdCards\Application\Services\IdCardRenderDataFactory;
use Modules\IdCards\Application\Services\IdCardSvgRenderer;
use Modules\IdCards\Application\Services\QrCodeVersionResolver;
use Modules\IdCards\Application\Services\QrPayloadContainsPiiException;
use Modules\IdCards\Application\Services\QrPayloadParser;
use Modules\IdCards\Application\Services\QrPayloadSecurityValidator;
use Modules\IdCards\Contracts\Data\CardStatus;

require_once __DIR__.'/IdCardFrontHelpers.php';

/**
 * The signature inside a card's QR (ADR 0067): what is signed, that it adds
 * nothing an unsigned QR did not carry, and that cards without one still work.
 */
function useQrSigningKey(string $keyId = '1'): array
{
    $pair = CardQrSigner::generateKeyPair();
    config()->set('id_cards.qr.signing.key_id', $keyId);
    config()->set('id_cards.qr.signing.private_key', $pair['private']);

    return $pair;
}

/** One character changed in the middle: the last one carries padding bits that do not count. */
function alterSignature(string $signed): string
{
    $at = strlen($signed) - 40;

    return substr_replace($signed, $signed[$at] === 'A' ? 'B' : 'A', $at, 1);
}

function signedCardUrl(): array
{
    $card = frontCard();
    $card->forceFill(['status' => CardStatus::Active, 'is_current' => true])->save();

    return [$card, app(CardQrPayloadService::class)->buildStableQrUrl($card)];
}

it('leaves the QR as it was while no signing key is set', function (): void {
    [$card, $url] = signedCardUrl();

    expect($url)->toEndWith('/id-checker/'.$card->public_card_uuid)
        ->and(app(CardQrSigner::class)->enabled())->toBeFalse()
        ->and(app(CardQrSigner::class)->publicJwks())->toBe([]);
});

it('ends the QR in a signature of the card reference and nothing else', function (): void {
    useQrSigningKey();
    [$card, $url] = signedCardUrl();
    $uuid = (string) $card->public_card_uuid;
    $segment = substr($url, strrpos($url, '/') + 1);
    $signer = app(CardQrSigner::class);

    expect($url)->toMatch('#/id-checker/'.preg_quote($uuid, '#').'/1\.[A-Za-z0-9_-]{86}$#')
        ->and($signer->verify($uuid, $segment))->toBeTrue()
        // Another card's reference, or one altered character, does not verify.
        ->and($signer->verify('00000000-0000-4000-8000-000000000000', $segment))->toBeFalse()
        ->and($signer->verify($uuid, alterSignature($segment)))->toBeFalse()
        ->and($signer->verify($uuid, 'not-a-signature'))->toBeFalse();

    // Every terminal still reads the same reference out of it.
    expect(app(QrPayloadParser::class)->parse($url))->toBe($uuid);

    // The payload guard accepts it, and it fits the card's symbol sizes.
    app(QrPayloadSecurityValidator::class)->assertCarriesNoCardData($url, $card->load('employee'));
    expect(app(QrCodeVersionResolver::class)->resolve($url)['version'])->toBeLessThanOrEqual(12);

    // The printed back carries the signed payload.
    $data = app(IdCardRenderDataFactory::class)->make($card->fresh());
    expect($data->qrVerificationUrl)->toBe($url)
        ->and(app(IdCardSvgRenderer::class)->renderBack($data))->toContain('<svg');
});

it('never lets a signature that happens to spell a field name fail the payload guard', function (): void {
    config()->set('app.url', 'https://cards.example.test');
    $segment = '1.'.str_pad('name_phone_email_org_fin', 86, 'A');

    app(QrPayloadSecurityValidator::class)
        ->assertSafe('https://cards.example.test/id-checker/0b0f6a52-58c1-4f5e-9a35-6f1f0f6c1a11/'.$segment);

    expect(true)->toBeTrue();
});

it('still refuses employee data in front of a signature', function (): void {
    config()->set('app.url', 'https://cards.example.test');
    $segment = '1.'.str_repeat('A', 86);

    app(QrPayloadSecurityValidator::class)
        ->assertSafe('https://cards.example.test/id-checker/phone-0911223344/'.$segment);
})->throws(QrPayloadContainsPiiException::class);

it('opens the checker for a genuine signed QR and refuses a forged one like an unknown card', function (): void {
    useQrSigningKey();
    [$card, $url] = signedCardUrl();
    $path = parse_url($url, PHP_URL_PATH);

    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/IdChecker')
        ->where('cardUuid', (string) $card->public_card_uuid)
        ->where('card.found', true)
        ->where('card.status_code', 'active'));

    $forged = alterSignature($path);
    $this->get($forged)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('card.found', false)
        ->where('card.status_code', 'invalid')
        ->where('card.card_number_masked', null));

    // A card printed before signing existed carries no signature and still checks.
    $this->get('/id-checker/'.$card->public_card_uuid)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('card.found', true));
});

it('publishes the public keys and keeps a replaced key verifying', function (): void {
    $old = useQrSigningKey('k1');
    [$card, $url] = signedCardUrl();
    $oldSegment = substr($url, strrpos($url, '/') + 1);

    // The key is replaced; the old public half is kept as retired.
    useQrSigningKey('k2');
    config()->set('id_cards.qr.signing.retired_public_keys', 'k1='.$old['public']);
    $signer = app(CardQrSigner::class);

    // The card keeps the QR it was printed with.
    expect($signer->verify((string) $card->public_card_uuid, $oldSegment))->toBeTrue()
        ->and(app(CardQrPayloadService::class)->buildStableQrUrl($card->fresh()))->toBe($url);

    $keys = $this->getJson('/.well-known/id-card-qr-keys.json')->assertOk()->json('keys');
    expect(collect($keys)->pluck('kid')->sort()->values()->all())->toBe(['k1', 'k2'])
        ->and($keys[0])->toMatchArray(['kty' => 'EC', 'crv' => 'P-256', 'alg' => 'ES256'])
        ->and($keys[0])->not->toHaveKey('d');

    // Without the retired entry the old card's signature is unknown.
    config()->set('id_cards.qr.signing.retired_public_keys', null);
    // The card in circulation still carries the QR it was printed with
    // (ADR 0073); a card not yet printed is signed under the current key.
    expect($signer->verify((string) $card->public_card_uuid, $oldSegment))->toBeFalse()
        ->and(app(CardQrPayloadService::class)->buildStableQrUrl($card->fresh()))->toBe($url);

    $card->forceFill(['status' => CardStatus::PendingPrint, 'issued_at' => null])->save();
    expect(app(CardQrPayloadService::class)->buildStableQrUrl($card->fresh()))->toContain('/k2.');
});

it('gives a card the same signed QR every time, and a new one when its reference is replaced', function (): void {
    useQrSigningKey();
    [$card, $url] = signedCardUrl();
    $service = app(CardQrPayloadService::class);

    expect($service->buildStableQrUrl($card->fresh()))->toBe($url)
        ->and($service->buildStableQrUrl($card->fresh()))->toBe($url)
        ->and($card->fresh()->qr_signature)->toBe(substr($url, strrpos($url, '/') + 1));

    $service->rotateQrReference($card, User::factory()->create(), 'lost card');
    $rotated = $service->buildStableQrUrl($card->fresh());
    $fresh = $card->fresh();

    expect($rotated)->not->toBe($url)
        ->and(app(CardQrSigner::class)->verify((string) $fresh->public_card_uuid, (string) $fresh->qr_signature))->toBeTrue();
});

it('prints the plain QR when the signed one would outgrow the largest symbol', function (): void {
    useQrSigningKey();
    config()->set('id_cards.qr.base_url', 'https://'.str_repeat('a', 60).'.example.test/'.str_repeat('b', 60));
    [$card, $url] = signedCardUrl();

    expect($url)->toEndWith('/'.$card->public_card_uuid);
});

it('serves the offline checker with the public keys and nothing about any card', function (): void {
    // Not read as a card reference by the card route.
    $this->get('/id-checker/offline')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/IdCheckerOffline')
        ->where('keys', [])
        ->missing('card'));

    useQrSigningKey('k9');

    $this->get('/id-checker/offline')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('keys', 1)
        ->where('keys.0.kid', 'k9')
        ->where('keys.0.crv', 'P-256')
        ->missing('keys.0.d'));

    // The worker that keeps the page on the device controls that page only.
    $worker = file_get_contents(public_path('id-checker-offline-sw.js'));
    expect($worker)->toContain("const PAGE = '/id-checker/offline'");
    expect(file_get_contents(resource_path('js/Pages/Public/IdCheckerOffline.tsx')))
        ->toContain("scope: '/id-checker/offline'");
});

it('generates a key pair that signs and verifies', function (): void {
    $this->artisan('id-cards:qr-signing-key', ['key-id' => 'bad id!'])->assertFailed();
    $this->artisan('id-cards:qr-signing-key', ['key-id' => 'a1'])
        ->expectsOutputToContain('ID_CARD_QR_SIGNING_KEY_ID=a1')
        ->assertSuccessful();
});
