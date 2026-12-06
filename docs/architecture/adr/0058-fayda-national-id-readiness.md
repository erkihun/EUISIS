# ADR 0058: Ready for the Fayda national ID connection

- Status: accepted (2026-12-06)
- Decided by: the team, on the owner's instruction to prepare the ground now so that connecting to Fayda later needs no code changes
- Related: ROADMAP item 1, ADR 0027 (personal data, Proclamation 1321/2024), ADR 0056 (ID cards)

## Context

Fayda (the National ID Program) lets other systems confirm a person through
VeriFayda 2.0 (eSignet), a standard OpenID Connect provider. The relying
system sends the person to Fayda, Fayda checks them with a one-time code or
biometrics, and returns a signed answer: an ID token, and a signed userinfo
answer with the claims asked for. Fayda does not return a plain national ID
for matching; it returns a `sub` token unique to the relying system, which
that system keeps and matches on.

A person has two numbers: the FIN (12 digits, sent by SMS) and the FAN
(16 digits, printed on the card).

Before this decision the system had these gaps:

1. Only 16 digits were accepted on the employee and profile forms, while user
   accounts and the My Portal correction review took any text up to 100
   characters. A FIN could not be stored, and other forms let bad values in.
2. The court module (`court_staff`, `court_applicants`, `court_respondents`)
   kept national IDs in plain text, unlike employees and users.
3. Nothing recorded whether, how or by whom a national ID was confirmed.
4. The number was held twice (employee and linked user) with nothing keeping
   the two the same.
5. No place existed for a Fayda connection to plug into.

## Decision

1. **One rule.** `App\Support\Identity\NationalId` normalises (drops spaces,
   hyphens, dots), types (`fin`/`fan`), hashes and validates every national
   ID. The lengths are in `config/fayda.php` `formats`. Every form, the Excel
   import, the correction review and the court module use it.
2. **Encrypted everywhere.** Court national IDs are encrypted with a
   `national_id_hash` beside them (`App\Casts\EncryptedNationalId`), and
   uniqueness is checked on the hash (`App\Rules\UniqueNationalId`). The
   migration encrypts existing rows; two rows sharing a number keep the hash
   on the older one and log the later one.
3. **The employee record is the source.** It gains `national_id_type`,
   `fayda_sub` (encrypted) with a unique `fayda_sub_hash`, and
   `national_id_verified_at / _method / _by`. Changing the number clears the
   verification. A linked user account receives a copy of the employee's
   number on every change and can no longer be edited on its own.
4. **A contract, then an implementation.** `App\Contracts\Identity\NationalIdentityProvider`
   is what the rest of the system calls. `App\Services\Identity\FaydaEsignetProvider`
   implements it with OpenID Connect, PKCE (S256) and `private_key_jwt`; it
   checks the ID token and the signed userinfo answer against Fayda's
   published keys, and the issuer, audience, nonce and subject.
   `NationalIdVerificationService` links the subject to the employee, fills
   an empty national ID from Fayda, and reports (never overwrites) names,
   birth date and gender that differ, for HR to correct.
5. **Off by default, switched on in System Settings.** Fayda tab, `.env` `FAYDA_ENABLED=false` as fallback. My
   Profile shows the "Confirm with Fayda" block only once it is on; the two
   routes answer 404 until then.

## Going live (no code changes)

Everything is done in **System Settings → Fayda (national ID)**
(`system-settings.manageFayda`, held by Super Admin and the Security Settings
Manager role, withheld from City Admin). Saved values win; `.env`
(`FAYDA_*`) is only the fallback for a fresh install.

1. Agreement with the National ID Program and data-sharing terms (ADR 0027).
2. Press **Create key**: the signing key is written to
   `storage/app/private/fayda/relying-party.pem` and the page shows the public
   JWK and the redirect URI to copy into the registration
   (`php artisan fayda:keys` does the same from the shell).
3. Fill in the Client ID, the discovery URL (or the four endpoints), the key ID
   if Fayda assigns one, and, if Fayda asks, the claims and acr values.
4. Switch the connection on, save, then press **Check connection**
   (or `php artisan fayda:check`). Replacing the key asks for confirmation and
   is audited.

## Not done, and why

- Matching existing employees in bulk needs Fayda's batch/eKYC service and its
  terms; it is a separate decision once the agreement exists.
- An encrypted (JWE) userinfo answer is not handled: Fayda's sample relying
  parties receive a signed JWT. If Fayda requires JWE, a decrypting step is
  added inside `FaydaEsignetProvider` only.
- ID card issuance does not yet require a verified identity; that is a policy
  choice for the owner once verification is available.
