<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | ID Card QR Code
    |--------------------------------------------------------------------------
    |
    | The QR printed on the physical ID card.
    |
    | model: QR Code Model 2 (ISO/IEC 18004). The generator library implements
    |        Model 2 exclusively, so this records the contract and is asserted
    |        at render time rather than selected.
    |
    | default_error_correction: level Q (25% recovery), for a card that gets
    |        handled, scratched and photocopied. Never lowered automatically to
    |        make a payload fit — the symbol grows instead.
    |
    | minimum_version / maximum_version: version 6 is the floor, not the
    |        ceiling. A payload that outgrows the floor upgrades to the smallest
    |        version that holds it; one that outgrows the ceiling is an error,
    |        because an unbounded symbol would eventually stop scanning from a
    |        card-sized print.
    |
    | base_url: the public verification origin. A dedicated short domain keeps
    |        the payload small, which keeps the symbol version low.
    |
    */

    'qr' => [
        'model' => 2,
        'default_error_correction' => 'Q',
        'minimum_version' => 6,
        'maximum_version' => 12,
        'auto_upgrade_version' => true,

        // Defaults to the existing /id-checker path so nothing changes until a
        // short domain is deliberately configured.
        'base_url' => env('ID_CARD_QR_BASE_URL'),
        'short_url_enabled' => env('ID_CARD_QR_SHORT_URL_ENABLED', false),

        // Path segment used when the short URL is enabled: /c/{uuid}.
        'short_path' => 'c',
        // Signature inside the QR (ADR 0067). Off until a key id and a private
        // key are set; `php artisan id-cards:qr-signing-key` makes a pair.
        // retired_public_keys keeps cards printed under replaced keys
        // verifying: "keyId=base64Pem,keyId=base64Pem".
        'signing' => [
            'key_id' => env('ID_CARD_QR_SIGNING_KEY_ID'),
            'private_key' => env('ID_CARD_QR_SIGNING_PRIVATE_KEY'),
            'retired_public_keys' => env('ID_CARD_QR_RETIRED_PUBLIC_KEYS'),
        ],
    ],

    // Card-request picker: candidates loaded per page view, searched on the
    // server (risk register SCL-10). Narrow the search to see the rest.
    'request_picker_limit' => (int) env('ID_CARD_REQUEST_PICKER_LIMIT', 1000),

    // Decision D-3: a QR that only ends in the card's primary key carries no
    // secret and is refused at the counter. Printed cards carry the public
    // card UUID. Turn this on only during a supervised reprint of cards printed
    // before public UUIDs existed; production:readiness warns while it is on.
    'accept_legacy_qr' => (bool) env('ID_CARD_ACCEPT_LEGACY_QR', false),

];
