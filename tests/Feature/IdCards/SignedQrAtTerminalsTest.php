<?php

declare(strict_types=1);

use App\Backbone\Contracts\CredentialLookup;
use App\Backbone\Contracts\CredentialVerification;
use App\Backbone\Data\CredentialFormat;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Cafeteria\Application\Services\CafeteriaQrScanService;
use Modules\IdCards\Application\Services\CardQrPayloadService;
use Modules\IdCards\Application\Services\CardQrSigner;
use Modules\IdCards\Domain\Models\IdCard;
use Tests\Support\CafeteriaScenario;

/*
 * The signature inside a card QR (ADR 0067) must change nothing about the
 * services a card already opens. Every counter reads the card reference out
 * of the scan through the same lookup, so a signed QR, the unsigned QR of a
 * card printed earlier, and a reference typed by hand all name the same card.
 */

beforeEach(function (): void {
    $this->s = CafeteriaScenario::make();
    $this->org = $this->s->organization('Signed QR Organization');
    $this->s->enroll($this->org, '120.00', $this->s->main);
    [, $card] = $this->s->employee($this->org);
    $this->card = IdCard::query()->findOrFail($card->id);

    $this->unsigned = app(CardQrPayloadService::class)->buildStableQrUrl($this->card);

    $pair = CardQrSigner::generateKeyPair();
    config()->set('id_cards.qr.signing.key_id', '1');
    config()->set('id_cards.qr.signing.private_key', $pair['private']);
    // A card in circulation keeps the QR it was printed with (ADR 0073); the
    // signed form here is what the same card would carry had it been printed
    // with signing on.
    $this->card->forceFill(['qr_frozen_payload' => null])->save();
    $this->signed = app(CardQrPayloadService::class)->buildStableQrUrl($this->card->fresh());
});

it('builds a signed QR that differs from the unsigned one only by its last segment', function (): void {
    expect($this->signed)->toStartWith($this->unsigned.'/')
        ->and($this->signed)->not->toBe($this->unsigned);
});

it('resolves a signed QR to the same card as the unsigned one, for every set of formats a counter asks for', function (CredentialFormat ...$formats): void {
    $lookup = app(CredentialLookup::class);
    $uuid = (string) $this->card->public_card_uuid;

    expect($lookup->resolveScan($this->signed, ...$formats)?->cardUuid)->toBe($uuid)
        ->and($lookup->resolveScan($this->unsigned, ...$formats)?->cardUuid)->toBe($uuid)
        ->and($lookup->resolveScan($uuid, ...$formats)?->cardUuid)->toBe($uuid);
})->with([
    'transport, service terminals' => [CredentialFormat::PublicReference],
    'cafeteria, attendance' => [CredentialFormat::PublicReference, CredentialFormat::Token, CredentialFormat::LegacyCardId],
]);

it('verifies a signed QR through the Core credential check exactly like the unsigned one', function (): void {
    $verification = app(CredentialVerification::class);

    $signed = $verification->verify($this->signed);
    $unsigned = $verification->verify($this->unsigned);

    expect($signed->valid)->toBeTrue()
        ->and($signed->valid)->toBe($unsigned->valid)
        ->and($signed)->toEqual($unsigned);
});

it('serves a meal on a signed QR as it does on the unsigned one', function (): void {
    $scan = fn (string $value, string $at) => app(CafeteriaQrScanService::class)->process($value, $this->s->main, Carbon::parse($at));

    $first = $scan($this->signed, '2026-09-21 12:00');
    expect($first['allowed'])->toBeTrue();

    // The plastic printed before signing and the digital card are one card:
    // a second scan the same day, in either form, gets the same answer.
    $againSigned = $scan($this->signed, '2026-09-21 12:10');
    $againUnsigned = $scan($this->unsigned, '2026-09-21 12:20');

    expect($againUnsigned['allowed'])->toBe($againSigned['allowed']);
});

it('answers the partner verification API for a reference followed by its signature segment', function (): void {
    $routes = app('router')->getRoutes();
    $plain = $routes->match(Request::create('/api/v1/id-cards/verify/'.$this->card->public_card_uuid));
    $signed = $routes->match(Request::create('/api/v1/id-cards/verify/'.substr($this->signed, strpos($this->signed, '/id-checker/') + 12)));

    expect($signed->getActionName())->toBe($plain->getActionName())
        ->and($signed->parameter('token'))->toBe((string) $this->card->public_card_uuid)
        ->and($signed->gatherMiddleware())->toEqual($plain->gatherMiddleware());
});

it('keeps the unsigned QR of an already printed card working after signing is turned on', function (): void {
    $result = app(CafeteriaQrScanService::class)->process($this->unsigned, $this->s->main, Carbon::parse('2026-09-21 12:00'));

    expect($result['allowed'])->toBeTrue();

    $this->get(parse_url($this->unsigned, PHP_URL_PATH))->assertOk();
});
