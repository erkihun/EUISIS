# ADR 0074: A card follows its holder's employment, and what it prints

Date: 2026-12-10
Status: accepted

## Context

The owner asked (2026-12-10) for an end-to-end review of the employee ID card
against how identity cards are made elsewhere, and then for the urgent gaps to
be closed — all but one. The one left alone is deliberate: the portrait card
carries the feedback QR and no verification QR, because it is the badge of an
employee who moves about giving service, and citizens scan it to leave
feedback.

The gaps that were closed:

1. **A card outlived its holder's employment.** Nothing revoked a card when an
   employee retired, was dismissed, transferred out or died. The service
   counters refused such a card (`BackboneCredentialVerification` looked at
   the employee), but the public checker, the verification API and the card
   status API asked only the card, and answered "valid".
2. **Text ran into text on the printed card.** Label columns were sized by
   character count, so a short label of wide letters ("Name") ran into its
   value; header lines, the card-number caption and the signature caption kept
   a fixed step whatever size the template set, and overlapped at larger
   sizes; a long position title on the portrait card was cut; a field with no
   value printed a label beside a dash; a missing photo left an empty hole.
3. **The card carried the holder's own phone number**, and a template could
   add the holder's email and home address. A card is shown to strangers and
   gets lost.
4. **The card did not say when it ends.** An earlier decision was that a
   digital ID prints no dates because the QR checks validity live. That leaves
   a guard, a clerk or a citizen with no scanner unable to read the card at
   all. Nothing marked a card expired when its date passed, the validity
   period was a literal `addYears(2)`, and the holder was never told.
5. **One holder's phone could be flooded with codes.** The public checker
   limited codes per card *and address*, and per address; a caller behind many
   addresses had no ceiling.

## Decision

### 1. A card is valid only while its holder is an active employee

- `IdCardCredentialStatus::evaluate()` — the one rule every check goes through
  — now refuses a card whose holder's status is not `active`. The reported
  status is `employee_inactive`; a card that already ended another way keeps
  its own status (revoked, lost, expired…), which says more. The public
  checker shows such a card as not checkable and sends no code.
- When an employee's status becomes retired, terminated, deceased or
  transferred (`EmploymentStatusTransition::SEPARATED`), the module's employee
  observer revokes every live card of theirs — active, suspended, issued,
  printed or waiting to be printed (`SeparatedEmployeeCards`). The reason names
  the status change; the audit entry names whoever changed the status.
- A **suspended** employee keeps the card. The rule refuses it for as long as
  the suspension lasts and accepts it again when they return, so no new card
  has to be printed.
- Cards already lost, damaged, expired or replaced are left as they are.

### 2. Text is measured, and nothing prints over anything else

- `IdCardSvgRenderer::textWidth()` gives the printed width of a text from
  averages measured in the bundled fonts, per script (Ethiopic, Latin capitals,
  digits, narrow and wide letters). Label columns, the "does the value fit
  beside the label" test and every cut use it. `IdCardBilingualField.tsx`
  carries the same table so the preview decides the same way.
- Header lines are spaced by their own size and centred in the band; the
  card-number value and the signature caption step by the size the template
  sets.
- A field with no value in either language is left off the card. A missing
  translation prints the other language's value. The rows are still made by
  the factory, because reprint detection reads them.
- On the portrait card the name and the position title wrap (three lines at
  most), then shrink to 70% of their size, and only then are cut.
- A missing photo prints a framed placeholder in both orientations.
- The seal overlapping the signature line is left as it is: a stamp across a
  signature is how official papers are sealed.

### 3. The card never prints its holder's phone, email or address

- `IdCardLayoutElement::REMOVED_FIELDS` names them. They are no longer rows,
  boxes or choices in the template editor, on either face, in either
  orientation; `SaveIdCardTemplateRequest` refuses a template that lists one;
  a template that still lists one is read as if it did not.
- The **emergency contact** stays: it is someone the holder chose to be called,
  and it is the reason a found card or an injured holder can be helped.
- Cards already printed show what they showed. Reprint detection still
  compares those three attributes for cards printed before this rule.

### 4. The card prints the date it is valid until, and that date is acted on

- A new field, `expiry` ("የሚያበቃበት ቀን / Valid Until"): the Ethiopian-calendar
  date on the Amharic row, the Gregorian date on the English row. It is a
  field like any other — a template can leave it out, move its box, or put it
  on the back — and on the built-in landscape layout it takes the place the
  phone number had. This reverses the earlier "a digital ID prints no dates"
  rule for the valid-until date only; the issue date is still not printed.
- A portrait template with no field list stays the minimal badge it was (name,
  position, ID number). A portrait template that lists its fields can list
  this one.
- Migration `2026_12_10_110000`: in every template that printed the phone,
  the valid-until date takes its place — its box, its face, its position in
  the print order. A template that printed no phone is not given the date: it
  made no room for one, and a date dropped onto it could land on the photo;
  its designer adds the field from the editor. The three removed fields and
  their boxes are dropped.
- A field whose box sits so low that its lines would run off the bottom edge
  is raised until its last line is 16 units (1.6 mm) inside it
  (`IdCardSvgRenderer::CARD_EDGE`), in print and in the preview alike.
- `config/id_cards.php`: `validity_years` (1–10, default 2) and
  `renewal_reminder_days` (1–365, default 30); a value outside those bounds
  falls back to the default (`CardValidity`).
- `id-cards:expire`, nightly at 00:40: every live card past its date becomes
  Expired — the status a renewal request starts from — with an audit entry
  that has no actor, and the holder is told; a holder whose active or handed-
  over card ends within the reminder window is told once
  (`id_cards.expiry_reminded_at`). An expired card stays the holder's current
  card, so My Portal goes on showing it, as expired.

### 5. A card can be sent only so many codes

Two more ceilings on `id-checker-send-otp`, keyed by the card alone: six codes
an hour and twenty a day (`id_cards.otp_sends_per_card`).

## Consequences

- An employee who leaves has no working card from that moment, on every
  channel, without anyone remembering to revoke it.
- A card can be read without a scanner: who, which institution, until when.
- Templates saved before this change lose the phone, email and address fields
  when the migration runs; those that printed the phone print the valid-until
  date in its place. A template that printed no phone prints no date until its
  designer adds one.
- Integrators can receive `status: "employee_inactive"` with `valid: false`
  (integration guide §4).
- The nightly command needs the scheduler; without it cards past their date
  are still refused everywhere, but stay labelled as they were and cannot be
  renewed.

## Not done

- **Renewal before the date.** A renewal request can be made only once the
  card is Expired, so there are days between the old card ending and the new
  one being handed over. Letting the old card stay valid until its
  replacement is activated needs the activation step to retire it; the
  reminder therefore tells the holder to speak to the ID Card Officer ahead of
  the date.
- **A verification QR on the portrait card** — left out on purpose (see
  Context).
- The remaining review findings (medium and low) were not part of this work.

## Tests

`CardFollowsEmploymentTest`, `IdCardTextFitTest`, `IdCardFaceDataTest`,
`CardExpiryTest`, and the per-card ceilings in `PublicIdCheckerTest`.
