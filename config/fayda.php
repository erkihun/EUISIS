<?php

/*
|--------------------------------------------------------------------------
| Fayda national ID (ADR 0058)
|--------------------------------------------------------------------------
|
| Everything the Fayda connection needs is here, read from .env. Going live
| is a settings change: register with the National ID Program, run
| `php artisan fayda:keys` and send them the public key it prints, put the
| values they return in .env, set FAYDA_ENABLED=true and run
| `php artisan fayda:check`. No code changes.
|
| Fayda signs people in through VeriFayda 2.0 (eSignet), a standard OpenID
| Connect provider. This system is the "relying party": it sends the person
| to Fayda, Fayda checks them (one-time code or biometrics) and sends back a
| signed answer with the claims asked for below and a "sub" token that is
| unique to this system. The sub is what links a Fayda identity to an
| employee from then on.
|
*/

return [

    'enabled' => (bool) env('FAYDA_ENABLED', false),

    /*
    | Lengths of the numbers a person may type. FIN: Fayda Identification
    | Number (SMS). FAN: Fayda Alias Number (printed on the card).
    */
    'formats' => [
        'fin' => (int) env('FAYDA_FIN_LENGTH', 12),
        'fan' => (int) env('FAYDA_FAN_LENGTH', 16),
    ],

    /*
    | Either the discovery URL (…/.well-known/openid-configuration), from
    | which the other endpoints are read, or each endpoint on its own. An
    | explicit endpoint wins over the discovered one.
    */
    'discovery_url' => env('FAYDA_DISCOVERY_URL'),
    'issuer' => env('FAYDA_ISSUER'),
    'authorization_endpoint' => env('FAYDA_AUTHORIZATION_ENDPOINT'),
    'token_endpoint' => env('FAYDA_TOKEN_ENDPOINT'),
    'userinfo_endpoint' => env('FAYDA_USERINFO_ENDPOINT'),
    'jwks_uri' => env('FAYDA_JWKS_URI'),

    'client_id' => env('FAYDA_CLIENT_ID'),

    /*
    | The relying party signs a client assertion (private_key_jwt) with this
    | RSA key. A PEM file path, kept outside the web root. `fayda:keys`
    | creates it and prints the public half as a JWK for registration.
    */
    'private_key_path' => env('FAYDA_PRIVATE_KEY_PATH', storage_path('app/private/fayda/relying-party.pem')),
    'key_id' => env('FAYDA_KEY_ID'),

    /* Where Fayda sends the person back. Must match the registered URL exactly. */
    'redirect_uri' => env('FAYDA_REDIRECT_URI'),

    'scopes' => array_values(array_filter(explode(' ', (string) env('FAYDA_SCOPES', 'openid profile')))),

    /* How the person proves who they are, in order of preference. */
    'acr_values' => env('FAYDA_ACR_VALUES', 'mosip:idp:acr:generated-code mosip:idp:acr:biometrics'),

    /* The claims asked for in the userinfo answer; the least the work needs. */
    'claims' => array_values(array_filter(explode(',', (string) env(
        'FAYDA_CLAIMS',
        'name,gender,birthdate,phone_number,individual_id'
    )))),

    'ui_locales' => env('FAYDA_UI_LOCALES', 'am en'),
    'claims_locales' => env('FAYDA_CLAIMS_LOCALES', 'am en'),

    /* Seconds of clock difference tolerated when checking signed answers. */
    'leeway' => (int) env('FAYDA_LEEWAY', 60),
    'timeout' => (int) env('FAYDA_TIMEOUT', 15),

    /* How long the discovery document and Fayda's public keys are cached. */
    'cache_seconds' => (int) env('FAYDA_CACHE_SECONDS', 3600),

    /*
    | Which claim answers which employee field when the two are compared after
    | a verification. Differences are shown to HR, never written over.
    */
    'compare' => [
        'name' => 'full_name',
        'birthdate' => 'date_of_birth',
        'gender' => 'gender',
    ],
];
