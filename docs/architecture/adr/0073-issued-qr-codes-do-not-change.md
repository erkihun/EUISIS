# ADR 0073: A QR code that has been handed out does not change

Date: 2026-12-10
Status: accepted

## Context

The owner asked (2026-12-10) that adjustments made after go-live must not
change QR codes that have already been issued.

Four kinds of QR leave the system on paper or plastic:

| QR | Identity | Address in the QR |
| --- | --- | --- |
| ID card | `id_cards.public_card_uuid` | `{base}/id-checker/{uuid}` plus an optional `/{keyId}.{signature}` |
| Employee feedback | `employee_feedback_tokens.token` | `/service-feedback/{token}` |
| Institution feedback | `organization_feedback_qr_codes.public_token` | `/feedback/{token}` |
| Letter verification | `letters.verification_code` | `/verify/letter/{code}` |

The identities were already stable: each is made once, kept in the database,
and replaced only by a deliberate, audited rotation
(`PublicFeedbackQrStabilityTest`, `IdCardQrPayloadVersionTest`).

What was not stable was the **text of the card QR**. It was put together from
settings at every render: `APP_URL`, `ID_CARD_QR_BASE_URL`,
`ID_CARD_QR_SHORT_URL_ENABLED`, the short path, and whether QR signing is on.
Changing any of them after go-live would have given a card already in
someone's hand a different QR at its next reprint and in My Portal, and the
plastic and the screen would no longer agree.

Nothing protected the printed addresses either: a later route rename would
have broken every printed QR without a failing test.

## Decision

1. **A card in circulation keeps its QR text.** `id_cards.qr_frozen_payload`
   holds the exact text. `CardQrPayloadService::buildStableQrUrl()` returns it
   as it is for a card that has left the print queue (any status but
   `pending_print`, or a print, issue or activation date).
2. **A card still waiting to be printed follows the settings.** Each render
   keeps the latest text, so what is kept at the moment of printing is what
   was printed.
3. **Only a deliberate rotation gives a new text.** Rotation changes
   `public_card_uuid`; the kept text no longer names the card's reference and
   a new one is made from the settings of that day. The card is reprinted
   anyway.
4. **Go-live step:** `php artisan id-cards:freeze-qr-payloads` keeps the text
   of every card already in circulation. Run it once after the migration and
   before any change to `APP_URL`, the short QR domain or QR signing
   (`--dry-run` shows the count and the address that would be used).
   When the system is deliberately moved to a new address (owner's question,
   2026-12-10: `196.189.60.81` to `196.189.60.85`), the same command with
   `--readdress` gives every card in circulation the present address. The
   card reference and its signature stay as they are, so the card is the same
   card; only what a reprint and My Portal show changes. Plastic already
   printed still carries the old address in ink.
5. **The printed addresses are a contract.** `IssuedQrStabilityTest` pins the
   route of every printed QR and every address shape the card parser accepts.
   A route may gain a new form; an old one is never removed or renamed.

## Consequences

- Setting up a short QR domain or switching QR signing on (ADR 0067) after
  go-live applies to cards printed from then on. A card already in circulation
  gets it when it is replaced or its reference is rotated. This replaces the
  ADR 0067 behaviour where a card was signed afresh at its next render.
- Feedback and letter QR addresses are made from `APP_URL` at render time and
  are not kept per record. Their tokens never change, so a sheet printed again
  under a new domain carries the same token under the new address; sheets
  already printed keep working only while the old domain still answers.
- **The domain is outside the code.** Every printed QR names the domain it was
  printed with. That domain (or a redirect from it) has to stay reachable for
  as long as the cards and sheets are in use.
- Restoring an older database backup brings back the identities of that day;
  anything issued after the backup would be lost. Backups before go-live
  changes remain the only guard against that.

## Not done

- No per-record kept address for feedback sheets and letters.
- No lock on the settings themselves; they stay editable for new cards.
