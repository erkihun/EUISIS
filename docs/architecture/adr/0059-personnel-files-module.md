# ADR 0059: Personnel files (የሠራተኛ ማህደር አስተዳደር)

- Status: accepted; built (Modules/PersonnelFiles/README.md)
- Date: 2026-12-06
- Owner request: employees' paper records will be scanned into the system;
  should that be its own document module or part of employee registration?
  After discussion the owner chose a module of its own, because the files of
  retired and former employees are to be archived as well, gave the design
  below, and ordered the build, finished and production ready.
- Pilot scope freeze (2026-11-04): overridden for this module by that order,
  as for ADR 0037, 0039 and 0040.

## The owner's design (2026-12-06)

1. A central records and archive unit, run by one institution, keeps the
   files of serving employees and of employees who retired or left for any
   other reason.
2. Files are kept in two classes:
   - **active files**: employees serving now in the bureau or the
     institutions under it; appointment letters, promotions, salary
     increments, performance appraisals, leave and discipline papers are
     added over time;
   - **closed (inactive) files**: employees who retired, resigned, moved to
     another body or died; kept for pension rights, work-experience proof and
     as historical record.
3. The bureau's own employees' files are kept whole in the bureau's own
   records unit. The paper files of other institutions' employees are kept by
   each institution's HR/records unit, but the central unit holds the
   information of every employee of the city administration, serving or
   retired.

Decisions the owner took when asked:

| Question | Decision |
|---|---|
| How much of another institution's files does the central unit see? | Every scanned document (read only). |
| Who scans and uploads? | Each institution, its own employees. |
| An employee moves to another institution of the city. | The same file goes with them and stays active. |
| Where does a closed file of another institution go? | The paper is sent to the central unit. |

## What was built

**One file per person, for life.** `personnel_files` holds one row per
person: an employee of the system (`employee_id`, unique) or, for people who
left before the system existed, an archive-only holder (name, employee
number, last institution) that never enters the employee register, so head
counts and staff lists stay true. A file is `active` or `closed`; a closed
file carries its reason (retired, resigned, transferred out of the city,
terminated, deceased, other), date and note.

**Custody.** `custodian_organization_id` is the institution that holds the
paper now and the only one that changes the file. It starts as the
employee's institution; it changes only when a movement is received.

**Documents.** `personnel_file_documents`: one scanned document per row
(PDF, JPG or PNG; type, title, reference number, document date, pages),
stored on the private `local` disk with its SHA-256. A document is never
deleted: a replacement supersedes it and a removal hides it with a reason;
both stay in the file's history. Types (`personnel_file_document_types`)
are data, edited in settings; the owner's list is seeded.

**Movements.** `personnel_file_movements`: the paper leaving one institution
for another, `in_transit` until the receiver records it as `received` (or
the sender cancels). Two kinds:

- `transfer`: the employee now works at another institution of the city.
  The file stays active and goes to the new institution.
- `archive`: the file was closed at an institution other than the central
  one. It goes to the central unit, which records where it is shelved
  (room, shelf, box).

A file in transit is read only. Closing a file at the central institution
itself needs no movement (the bureau keeps its own staff's files).

**What needs doing.** The list shows, for the user's institutions, files to
open (employees without one), to send (the employee works elsewhere now), to
close (the employee has separated), and files on their way in. Nothing moves
by itself, because the paper does not.

**Who.** Permissions (`personnel_files.*`):

| Permission | Allows |
|---|---|
| `view` | files whose custodian, or whose employee's current institution, is in the user's scope |
| `view_all` | every file of the city, read only: the central records unit |
| `manage` | open files, add, replace and remove documents, send and close files, receive transfers — custodian in scope |
| `archive.manage` | register archive-only files, receive closed files, record shelf locations — central institution in scope |
| `settings.manage` | the central institution and the document types |

Every document opened or downloaded is written to the audit log.

**Elsewhere.** The employee page shows a "Personnel file" card through the
contract `EmployeePersonnelFiles`. An employee row with an empty file can
still be deleted as a mistaken registration (the file goes with it); a file
with documents or movements makes the record a history (foreign keys
restrict), as ADR 0050 requires.

## My own decisions (not the owner's)

1. **`employee_documents` stays where it is.** It holds what employees upload
   for transfer applications and self-service (Transfer reuses it). The
   personnel file is the records office's official file; mixing the two
   would let an employee's upload become an official record. I had told the
   owner it would move; it does not.
2. **The central institution is a setting** (`personnel_file_settings`), not
   a hard-coded bureau.
3. **No automatic movement or closure.** The system shows what needs doing;
   a person records what happened to the paper.
4. **The employee does not see their own file in My Portal** yet: discipline
   and appraisal papers need a decision on what the employee may read.
5. **No text search inside scans (OCR)** and no merging of images into one
   PDF in this version; a multi-page document is uploaded as one PDF.
6. **Reopening a closed file** (a retired person hired again) is not built;
   the records unit registers it in the note until it is needed.
7. File numbers are `PF-<6 digits>`, one sequence for the city.
8. **Its own sidebar group.** The owner asked (2026-12-06) for
   "ማህደር አስተዳደር" as its own group, out of Employee management: files,
   movements, settings.
9. **"Open the missing files" stops at 300 per click** (a bulk open of 257
   took about 25 s on the dev server). Go-live uses the command
   `php artisan personnel-files:open-missing --as=<email>`, which acts as a
   named officer holding `personnel_files.manage`.

## The central unit is a work unit (2026-12-07)

The owner: the central records and archive unit is one work unit
(`organization_units`) inside one institution. The settings name both
(`central_unit_id`, migration `2026_12_07_500300`). The unit must be an active
unit of the chosen, active institution; the page loads the institution's
units when it is chosen (`personnel-files.settings.units`) and shows each
with the unit above it. Closed files on their way are addressed to the
institution, so moving the central unit inside the same institution is
allowed while they travel; changing the institution is not. The close and
send-to-archive forms name the unit.

**Only the unit's staff hold the central powers** (owner, 2026-12-07:
"አዎ ገድበው"). `view_all` and `archive.manage` count only for a user whose
linked employee's current assignment is in the central institution and in the
central unit or a unit under it (`PersonnelFileAccess::isCentralStaff`). It
fails closed: with no central unit chosen, or for a user with no employee
record, no one holds them. Everything else a central-role user has (the
institution-scoped `view` and `manage`, so the bureau keeps its own staff's
active files, and `settings.manage`) is not narrowed, so the settings can
always be put right. A central-role user outside the unit sees a notice on the
files list asking HR to record their assignment.

## Rules in the settings (2026-12-06)

The owner asked for many more rules and validations on the settings page and
a clearer layout. The page has three sections: the central unit, the rules,
and the document types (a plain table; adding and changing a type is a page
of its own, as the owner prefers pages to popups). Everything is audited as
`personnel_files.settings_changed` with the value before and after.

| Rule (column of `personnel_file_settings`) | Default | Checked |
|---|---|---|
| `max_upload_mb` (1 to 50, and never above the server's `upload_max_filesize`/`post_max_size`) | 20 | every upload and replacement |
| `max_files_per_upload` (1 to 50) | 20 | every upload |
| `allowed_formats` (PDF, JPG, PNG; at least one) | all three | by the file's real content type |
| `reject_duplicate_scans` | on | the SHA-256 of the scan against the file's current documents and the same upload |
| `require_page_count` | off | every upload and replacement |
| `require_dispatch_reference` | off | sending, closing when the paper leaves, sending to the archive |
| `transit_overdue_days` (1 to 90) | 14 | marks movements late; duty tile "late on their way" |
| `require_documents_to_close` | off | closing |
| `require_required_types_to_close` | off | closing; it cannot be turned on while no type is required |

Each document type now says whether it is **required in every file** (files
without it show on the "missing required documents" duty tile), whether its
**reference number** or **date** is required, and whether it is
**confidential** (opens only for the custodian's records staff and the central
unit; others see that it exists). Checks on the types themselves: the Amharic
name must be in Ethiopic letters, the English one in Latin letters, both
unique (the English one regardless of letter case); a required type is always
in use; a type with documents is never deleted, only taken out of use; the
last required type cannot stop being required while closing asks for the
required documents.

Other checks added with them: the central institution must be active (not
merged or deleted) and cannot change while closed files are on their way to
the present one; a closure for the reason "other" needs a note; the closing
date cannot be before the employee's service start date.

These are my defaults, decided under the owner's delegation; every one is a
setting the records unit can change, except the structural checks.

## Left for later

My Portal view, OCR search, retention and disposal schedule for closed files
(the retention matrix lists the tables as not automated), loan of a paper
file to a reader, Situation Room figures.
