# ADR 0067: The digital card in My Portal and a signature inside the card QR

- Status: accepted
- Date: 2026-12-09
- Decided by: the system owner asked for both in the working session of
  2026-12-09 ("digital card in the portal", "add a digital signature inside
  the QR"). The details below were decided by Claude under the owner's
  standing delegation and are open to the owner's correction.

## Context

The employee card has a QR (a public address ending in the card's random
reference, with no employee data), NFC, and a public checker page that shows
only whether the card is active. Two things were missing against what people
expect of a digital ID:

1. The holder could not see the card on their own phone. My Portal → My ID
   Card listed the card number, status and dates only.
2. The QR could be checked only while the system is reachable. Nothing in it
   let a checker without a network tell a card issued by this system from a
   QR someone made up.

## Decision

### Digital card

- My Portal → My ID Card shows the holder's current card as it is printed
  (front, back) and the card's QR enlarged for scanning.
- It is shown only while the card is `active`. A lost, damaged, suspended,
  revoked, expired, replaced or not-yet-activated card is never drawn as a
  digital card; the page says why nothing is shown.
- Only the holder gets it, and only on that page. The module offers it through
  `Modules\IdCards\Contracts\DigitalCards::forHolder()`; `EmployeeCards::current()`
  keeps returning a summary with nothing that could verify a card.

### Signature inside the QR

- The QR address may end in one more segment: `{keyId}.{signature}`.
  `https://…/id-checker/{card reference}/{keyId}.{signature}`
- What is signed is the card reference the QR already carries, with the key id
  and a fixed first line (`agelgay-card-qr-v1`). No employee data is added; the
  rule that a QR holds a bare public address stands. The payload guard sets the
  signature segment aside and checks everything in front of it as before.
- Algorithm: ECDSA over P-256 with SHA-256 (ES256), signature as raw 64 bytes
  in base64url (86 characters). Chosen because every PHP OpenSSL build has it
  (the `sodium` extension is not loaded on every server here) and every browser
  can verify it, so an offline checker can be an ordinary web page.
- A card is signed once and the segment is kept on the card
  (`id_cards.qr_signature`). An ECDSA signature differs every time it is made,
  and a printed QR must not change, so the kept segment is reused for as long
  as a known key verifies it: on every print, in the portal, and after the
  signing key is replaced. A card whose reference is rotated is signed afresh.
- Off until configured. `ID_CARD_QR_SIGNING_KEY_ID` and
  `ID_CARD_QR_SIGNING_PRIVATE_KEY` turn it on; `php artisan
  id-cards:qr-signing-key` makes a pair and prints the lines, writing nothing.
- Replacing a key: set the new id and private key, and list the old public key
  in `ID_CARD_QR_RETIRED_PUBLIC_KEYS` (`keyId=base64Pem`, comma-separated) so
  cards printed under it keep verifying.
- Public keys are published as JSON Web Keys at
  `/.well-known/id-card-qr-keys.json`.
- The online checker accepts a QR without a signature exactly as before (cards
  already printed, a reference typed by hand). A QR that carries a signature
  must carry a genuine one: a bad signature is answered like an unknown card
  and recorded in the audit log.
- If a signed address would not fit the largest symbol allowed on the card
  (version 12 at level Q), the card prints the unsigned address and a warning
  is logged. A short `ID_CARD_QR_BASE_URL` makes room.

## Services a card already opens

The owner's condition (2026-12-09): nothing an employee gets by showing the QR
today may change.

- Every counter — cafeteria, transport boarding, attendance, service terminals,
  the Core credential check — reads the card reference out of a scan through
  one parser (`QrPayloadParser`, behind `CredentialLookup`). It takes the UUID
  after the page address and ignores what follows, so a signed QR, an unsigned
  one and a typed reference name the same card. The signature is not read
  there: the online lookup stays the authority, as before.
- Limits are counted per employee and card, not per scanned text, so the
  plastic printed before signing and the signed digital card are one card.
- Cards already printed are not touched. Their unsigned QR keeps working
  everywhere, with signing on or off.
- The partner API also answers `/api/v1/id-cards/verify/{uuid}/{keyId}.{signature}`,
  and `docs/id-card-integration-guide.md` tells integrators to take the UUID
  segment, not the last segment.
- `tests/Feature/IdCards/SignedQrAtTerminalsTest.php` holds this.

Two things lie outside this code and are checked by hand before a key is set
in production:

- A partner system that cuts the UUID out of the QR on its own, as "the last
  part of the address", would misread a signed QR. Unsigned cards are not
  affected.
- If `ID_CARD_QR_BASE_URL` points at a separate short address, whatever
  forwards it must also forward the address with the extra segment.

## Consequences

- The signature proves one thing offline: this QR was issued by the system. It
  does not prove the card is still active, and it does not tie the QR to the
  photo on the plastic, since the QR holds no employee data. A copied genuine
  QR on a forged card passes an offline check. The online check stays the
  authority for status; the offline check is for when there is no network.
- A signed QR is denser than an unsigned one (about version 10–11 instead of
  6–7). Print one card and scan it before a full batch.
- Cards printed before a key is configured keep their unsigned QR until they
  are reprinted. The digital card shows the signed QR at once.
- The private key is a secret of the same weight as the application key: with
  it anyone can sign a reference. A leaked key is replaced and not listed as
  retired, which stops its cards verifying offline until they are reprinted.

### Offline checker

- `/id-checker/offline` is a public page that scans or takes the text of a card
  QR and verifies its signature in the browser (`resources/js/lib/cardQrSignature.ts`).
  Nothing about the scan is sent anywhere.
- The page carries the public keys in its own data. A service worker
  (`public/id-checker-offline-sw.js`, scope: that one page) keeps the page and
  the files it loaded on the device, so after one visit with a network it opens
  with none. Each visit with a network refreshes the page and the keys.
- It gives one of five answers: genuine; signature not valid; no signature
  (a card printed before signing — cannot be checked offline); signed under a
  key this device has not saved yet; not a card QR. Every answer repeats that
  status is only known online and offers the online check.
- The online checker's first page links to it with a plain link, since the
  page must load as a document for the worker to keep it.

## Not built

- A barcode on the card.
- An installable app for the offline checker; it is a web page, opened once
  with a network on each device that will use it. Needs HTTPS, as the camera
  does.
