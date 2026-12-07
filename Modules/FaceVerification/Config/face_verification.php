<?php

declare(strict_types=1);

/*
 * Face verification (ADR 0063, Modules/FaceVerification/README.md).
 * The rules people change (on/off, threshold, lockout, retention) are the
 * module's settings page; these are the deployment's wiring and secrets.
 */
return [
    'engine' => [
        // The internal face engine (services/face-engine). Never a public address.
        'url' => env('FACE_ENGINE_URL', 'http://127.0.0.1:8090'),
        // Shared with the engine's FACE_ENGINE_KEY; at least 32 characters.
        'key' => env('FACE_ENGINE_KEY'),
        'timeout' => (int) env('FACE_ENGINE_TIMEOUT', 10),
    ],

    // Encrypts the face templates (AES-256-GCM). Separate from APP_KEY on purpose.
    // Make one with: php artisan key:generate --show
    'template_key' => env('FACE_TEMPLATE_KEY'),

    // A challenge must be answered within this many seconds.
    'challenge_ttl_seconds' => 90,
];
