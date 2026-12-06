# ADR 0062: Employee attendance (የሠራተኛ ሰዓት መቆጣጠሪያ)

- Status: accepted; built (Modules/Attendance/README.md)
- Date: 2026-12-06
- Owner request (Amharic, 2026-12-06): employee attendance will be introduced;
  it may be taken by fingerprint, by face or by NFC card; should it be a module
  of its own? After my recommendation (a module of its own, devices behind
  adapters, the calculation reading the existing work-week, leave and holiday
  facts) the owner ordered the build, to the platform's standard and
  production ready, checked against every readiness gate before it is called
  done.
- Pilot scope freeze (2026-11-04): the owner said on 2026-12-03 that the pilot
  was completed; this order is taken as lifting the freeze for this module, as
  ADR 0037, 0039, 0040 and 0059 did for theirs.

## Context

The platform knows each employee's work week, working hours (ADR 0046, 0048),
public holidays (ADR 0044) and approved leave (ADR 0039), and it issues NFC ID
cards (ADR 0056). Nothing records when an employee actually arrived or left.
Devices of three kinds will be bought: fingerprint readers, face readers and
card readers. Which make and model is not decided.

## Decision

A module of its own, `Modules/Attendance`, in three layers:

1. **Device intake.** Each device is registered by an institution and gets its
   own bearer credential (`adev_…`, shown once, stored as a SHA-256 hash, the
   Transport device pattern). Devices post check-ins to
   `POST /api/v1/attendance/punches` in batches of up to 500; each check-in
   carries the device's own event id, so a batch sent twice (an offline
   device catching up, a retry after a timeout) is stored once.
2. **Raw check-ins** (`attendance_punches`) are append-only: never updated,
   never deleted. A mistake is fixed by an approved correction, which adds a
   check-in of source `correction` and keeps the reason and the approver.
3. **The day** (`attendance_days`) is calculated from the check-ins and the
   facts other parts of the platform already keep: the employee's work week
   and hours, public holidays, approved full-day leave and approved part-day
   leave. It is a derived table: recalculating a day always gives the same
   answer from the same facts.

Other modules read the result only through
`Modules\Attendance\Contracts\EmployeeAttendance` (a period summary per
employee); Pay can read it later without knowing the tables.

## Decisions taken in the owner's place (delegated, see ADR 0026 practice)

1. **No biometric data reaches the server.** Fingerprint and face templates
   and images stay on the device. The device sends who (the employee number
   it was enrolled under, or the card's NFC credential), when, how and which
   device. The API refuses nothing extra but stores only those fields.
   Reason: Proclamation 1321/2024 treats biometric data as sensitive; keeping
   it off the server removes the largest privacy and breach risk.
2. **How a device names the employee.** Fingerprint and face devices are
   enrolled with the employee number (`employees.employee_number`) as the
   device user id. Card devices send the NFC credential reference
   (`nfc_<64 hex>`), resolved through the ID card module's `NfcCardScans`
   contract; only an active card counts. QR devices (owner, 2026-12-07:
   «በሰራተኛ መታወቂያ ኪውአር እንዲሠራ») send the value read from the QR code
   printed on the ID card, parsed by the backbone `CredentialLookup` with the
   same formats the cafeteria accepts (stable card URL or bare public card
   UUID, `<card id>|<token>`, the legacy URL only while
   `id_cards.accept_legacy_qr` is on). Only a valid card counts: active,
   current, not expired, QR not revoked. A printed QR can be photographed and
   shown by someone else, so QR is the weakest method: readers belong where a
   guard or supervisor sees them, and an institution that needs certainty uses
   fingerprint or face. An institution without a QR reader uses the **QR
   kiosk** (`/attendance/kiosk`): a tablet registered as a device with the `qr`
   method, whose camera reads the card. The page needs no sign-in and holds no
   data: the device key, entered once, stays in the tablet's browser, and the
   page uses only the device API. Check-ins that cannot be sent wait on the
   tablet and are resent. The accepted answer names the employee so the person
   and the guard see who was recorded. A lost tablet is handled like a lost
   reader: revoke its key.
3. **One city-wide setting; an institution's own settings where its work
   practice differs** (owner, 2026-12-07: «ቅንብሩ ግሎባል ነው የተለየ የስራ ባህል
   ላላቸው ተቋማት የተለየ ቅንብር ይሰራላቸዋል»). `attendance_settings` holds one
   row with `scope_key` = `city` and at most one row per institution. An
   institution with its own row follows only that row, never a mix; removing
   it returns the institution to the city-wide row. An own row needs a reason,
   kept with it and in the audit trail. Attendance is taken only where the
   setting that applies is switched on with a start date; no day is calculated,
   and nobody is marked absent, before it. Reason: devices will be installed
   one institution at a time; counting everyone absent from day one would be
   false.
4. **The rules a setting holds:** switched on and the start date; the
   check-ins expected each day (`in_only`: arrival only, leaving not checked;
   `in_out`: arrival and departure; `four`: arrival, out to lunch, back from
   lunch, departure, where lateness after lunch counts against the start of the
   second period and three check-ins are incomplete; `four` falls back to
   `in_out` when the work week has no lunch break); late and early-leave
   tolerance, 0 minutes by default (at most 120: the civil service rule was not
   available to me, so I do not invent one); the duplicate window (decision 8);
   the correction window (decision 7); and who decides corrections. Working
   hours stay on the work week (ADR 0046, 0048), not here.
5. **No hours entered, no lateness.** When the employee's work week has no
   working hours (ADR 0048 hours are optional), the day is only present or
   absent. Lateness is never measured against a guessed time.
6. **Part-day leave suspends lateness for that day.** An employee on approved
   half-day or hourly leave is shown present (or "on part-day leave" when no
   check-in) and is not counted late or early. A new Core contract,
   `App\Contracts\EmployeePartDayLeave`, is bound by the Leave module; a null
   implementation is the default.
7. **Corrections.** An employee asks for a missing check-in or check-out
   within a window (7 days by default, 0 to 31, a setting). The request goes
   to the direct manager (`DailyWorkReviewers::directManagerResolution`, as
   leave does); none found, it goes to HR. A setting may route every request
   to HR instead (`correction_route` = `hr`), for institutions whose managers
   do not keep the attendance. HR may also record a correction for an
   employee directly, with a reason, for example where no device is installed.
   Nobody decides or records their own correction.
8. **Duplicate check-ins** within the duplicate window (1 minute by default,
   1 to 30, a setting) of the previous one on the same day count once (a person pressing twice). The first check-in of the day is
   the arrival, the last is the departure; the direction a device reports is
   kept but not trusted.
9. **Check-in time limits.** A check-in more than 5 minutes in the future
   (device clock ahead) or older than 35 days is refused with a reason the
   device can log; the device keeps it for an administrator to look at.
10. **Times.** Instants are stored in UTC whatever the runtime timezone: the
    application sets its runtime zone from a system setting, and Eloquent
    would otherwise read stored values 3 hours off, so every model uses the
    `StoresInstantsInUtc` trait (as `ReportingModel` does). The working day is the civil date
    in Africa/Addis_Ababa. Night shifts crossing midnight are not supported in
    this version.
11. **No pay effect in this version.** Lateness and absence are shown and
    reported; whether they reduce pay is a legal and owner decision, left for
    the Pay module's phase 2.
12. **Field work** (Modules/FieldWork) publishes no per-day contract yet; an
    employee out on approved field work is covered by a correction. A
    `field_work` day status is left for when FieldWork publishes one.

## Access

| Permission | Who by default | What |
| --- | --- | --- |
| `attendance.view_own` | Employee | own days and check-ins |
| `attendance.request_correction` | Employee | ask for a correction of an own day |
| `attendance.view_team` | Daily Activity Reviewer, EPMS Manager | days of the people they supervise |
| `attendance.approve_correction` | same | decide corrections routed to them |
| `attendance.view_org` | HR Officer, Organizational Admin | days of the institutions in scope |
| `attendance.manage` | HR Officer | decide corrections routed to HR, record corrections |
| `attendance.reports.view` | HR Officer, Organizational Admin | monthly report and CSV export |
| `attendance.devices.manage` | Organizational Admin | register, suspend, revoke devices |
| `attendance.settings.manage` | City Admin, Public Service Bureau Admin | the city-wide setting and institutions' own settings; needs city-wide scope; admin-only (ADR 0026) |

Organization scope fails closed (ADR 0003). Every device, correction and
settings change is audited (`attendance.*` audit events).

## Consequences

- Devices must support pushing to an HTTPS endpoint with a bearer token, or
  run a small bridge that does. Buy devices with an open API or SDK.
- `attendance_punches` grows by about two rows per employee per working day;
  it is indexed by employee and day and by device event id. Retention is
  listed in the retention matrix (not automated).
- The nightly `attendance:close-day` run recalculates the last
  `correction_window_days` days for tracked employees, so leave approved
  after the fact and late corrections reach the day.

## Open questions for the owner

1. The official tolerance for lateness, if any (setting, 0 today).
2. Whether lateness or absence reduces pay, and by which rule.
3. Device makes and models to buy.
4. Whether employees on field work should be shown as such automatically.
