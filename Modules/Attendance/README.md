# Attendance

Employee attendance from fingerprint, face, ID-card (NFC) and ID-card QR readers: every
check-in as it arrived, the calculated day of each employee, corrections
decided by the direct manager or HR, a report with a CSV export, and the
settings: one city-wide setting, and an institution's own settings where its
work practice differs. Design and decisions:
`docs/architecture/adr/0062-attendance-module.md`. User guide (Amharic):
`docs/user-guide/am/32-attendance.md`.

From the readers, no biometric data reaches the server. A reader matches the finger or face
itself and sends the employee number; a card reader sends the card reference
of the employee's ID card (Modules/IdCards; only Active and Issued cards count);
a QR reader sends the QR code printed on the ID card, parsed by the backbone
`CredentialLookup` as every service does (only a valid, current card counts).

**QR kiosk** (`/attendance/kiosk`, no sign-in): a tablet registered as a device
with the `qr` method reads the card with its camera. The page carries no data;
the device key is entered once and kept in the tablet's browser, and the page
talks only to the device API with it. A check-in that cannot be sent waits on
the tablet and is sent again every 30 seconds and when the connection returns
(the event id makes a resend harmless). An accepted check-in comes back with
the employee's name and number for the screen. The camera hook is the
cafeteria's `useQrCamera` (as transport uses it).

**Face kiosk** (`/attendance/face-kiosk`, no sign-in, ADR 0063 §8): a tablet
registered with the `face_check` method. The employee types their number and
looks at the camera; `Modules/FaceVerification` compares the face with the
employee's enrolled face, and only then is the check-in stored, at the
server's time. Nothing waits on the tablet (the face can only be compared on
the server), and no picture is kept. `face_check` is refused on the batch
reader API, so a device key alone cannot record a face check-in.

## Who does what

| Who | Where | What |
| --- | --- | --- |
| Employee | My Portal > My Profile > My attendance | sees their days and check-ins, asks for a correction, withdraws a pending one |
| Direct manager (ADR 0025) | የሰዓት ቁጥጥር > Daily register, Attendance corrections | sees their team, decides the corrections routed to them |
| HR officer | the same pages, institutions in scope | sees everyone in scope, decides corrections with no manager, records a correction (never for themselves), runs the report |
| Organizational administrator | Attendance devices | registers devices and their keys for institutions in scope |
| City Admin, Bureau Admin (city-wide) | Attendance settings | sets the city-wide rules, gives an institution its own settings (with a reason) or returns it to the city-wide ones |

Nobody decides a correction about themselves.

## Layout

```
Contracts               EmployeeAttendance (period summary for other modules)
Contracts/Data          AttendanceRoles (permission sets), AttendanceStatus, AttendanceSummary
Domain/Models           AttendanceSetting, AttendanceDevice, AttendancePunch (append-only),
                        AttendanceCorrection, AttendanceDay (derived)
Application/Services    AttendanceClock          Addis Ababa civil dates, UTC instants
                        AttendanceSettings       per-institution settings (audited)
                        AttendanceAccess         who may see and do what (scope fails closed)
                        AttendanceDeviceService  register, edit, new key, stop, resume, remove (audited)
                        PunchIntake              device batches: accept, duplicate, reject with a reason
                        AttendanceDayCalculator  the day from check-ins, work week, holidays and leave
                        AttendanceCorrections    request, record, approve, reject, withdraw
                        AttendanceNotifier, AttendancePresenter
Application/Queries     EmployeeAttendanceQuery (the contract)
Http/Controllers        Day, Correction, Device, Settings, Report, Employee/MyAttendance, Api/DevicePunch
Http/Middleware         AuthenticateAttendanceDevice (bearer key, adev_ prefix, sha256 at rest)
Infrastructure/Console  attendance:close-day (scheduled 00:40 Addis Ababa)
Database/Migrations     tables; permissions
Lang/{en,am}            server messages
```

Pages: `resources/js/modules/attendance/pages` (rendered as
`modules/attendance/<Page>`), shared pieces in `lib.tsx`, dictionaries in
`i18n/{en,am}.ts` under the key `attendance`.

## Device API

```
GET  /api/v1/attendance/device     the device's own details, server time, time zone, batch limit
POST /api/v1/attendance/punches    a batch of check-ins (at most 500)
Authorization: Bearer adev_…       one key per device, shown once when made
```

Each check-in: `event_id` (the device's own id, unique per device; a resend is
counted once), `method` (`fingerprint`, `face`, `card`, `qr`), `punched_at` (ISO 8601
with its offset), `employee_number` (fingerprint and face), `card` (NFC cards)
or `qr` (the scanned QR value as read, up to 500 characters), and an
optional `direction` (`in`/`out`, informational only). The answer counts
accepted, duplicate and rejected check-ins and gives the result of each.
Rejected reasons: `method_not_allowed`, `invalid_time`, `clock_ahead` (more
than 5 minutes in the future), `too_old` (older than 35 days),
`employee_not_found`, `employee_not_active`, `card_not_found`, `card_not_valid`.
Limited to 120 requests a minute per device.

## Rules worth knowing

- An institution is counted only once it is switched on **and** has a start
  date. Before that date, and in an institution that is not switched on,
  nobody is absent and no day row exists.
- Working hours come from the work week (ADR 0046, 0048); public holidays and
  rest days through it. No hours entered means no lateness or early leaving:
  only present or absent.
- Settings: one city-wide row (`scope_key` = `city`) and an institution's own
  row (`scope_key` = its id). An institution with its own row follows only it;
  removing it returns the institution to the city-wide row. Only a holder of
  `attendance.settings.manage` with city-wide scope changes either (admin-only
  permission, ADR 0026). Every change is audited.
- Check-ins expected each day (`check_in_pattern`): `in_only` (arrival only,
  leaving not checked), `in_out` (arrival and departure), `four` (with the
  lunch break; lateness after lunch counts; falls back to `in_out` when the
  work week has no break).
- The first check-in of the day is the arrival, the last the departure;
  presses within the duplicate window (1 to 30 minutes, default 1) count once.
- Corrections go to the direct manager (HR when none) or, with
  `correction_route` = `hr`, always to HR.
- Approved full-day leave makes the day "on leave"; approved part-day leave
  suspends lateness and early leaving for that day (EmployeePartDayLeave,
  supplied by Modules/Leave).
- A check-in is never changed or deleted. A correction adds a check-in of its
  own (source `correction`) and the day is recalculated.
- Grace minutes default to 0. The correction window defaults to the setting
  and is at most 31 days.
- Times are stored in UTC whatever the runtime timezone (the
  `StoresInstantsInUtc` trait on every model) and shown in Addis Ababa time; a day is a civil date
  in Addis Ababa. Night shifts across midnight are not supported yet.
- No pay effect and no field-work status yet (open questions in the ADR).

## Tests

`tests/Feature/Attendance/AttendanceModuleTest.php`.
