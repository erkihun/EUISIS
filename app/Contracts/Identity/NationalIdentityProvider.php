<?php

declare(strict_types=1);

namespace App\Contracts\Identity;

/**
 * The national identity provider (Fayda) as the rest of the system sees it
 * (ADR 0058). Nothing outside app/Services/Identity knows it is OpenID
 * Connect, eSignet or any other protocol: a later change on Fayda's side is a
 * new implementation of this interface, bound in AppServiceProvider.
 */
interface NationalIdentityProvider
{
    /** Whether the connection is switched on and configured. */
    public function isEnabled(): bool;

    /**
     * The address to send the person to. The caller keeps $state, $nonce and
     * $codeVerifier in the session and hands them back to complete().
     */
    public function authorizationUrl(string $state, string $nonce, string $codeVerifier): string;

    /**
     * Exchange the code Fayda returned for the verified identity.
     *
     * @throws NationalIdentityException when the answer cannot be trusted
     */
    public function complete(string $code, string $nonce, string $codeVerifier): VerifiedIdentity;
}
