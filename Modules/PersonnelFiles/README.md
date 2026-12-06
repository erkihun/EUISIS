# Personnel files

One personnel file per employee for life: scanned documents, where the paper
file is kept, and every move of the paper file between institutions. Active
while the employee serves, closed when they leave and kept by the central
records and archive unit. Design and decisions:
`docs/architecture/adr/0059-personnel-files-module.md`. User guide (Amharic):
`docs/user-guide/am/31-personnel-files.md`.

## Who does what

| Who | Where | What |
| --- | --- | --- |
| Personnel Records Officer, HR officer | ማህደር አስተዳደር (Personnel file management) > Personnel files | opens files, scans documents (add, replace with a reason, remove), sends the paper file to the new institution on a transfer, closes the file when the employee leaves, receives files sent to the institution |
| Central Records Officer | the same pages, every institution | sees every file and every scanned document, receives closed files, records where they sit, registers the files of people who left before the system existed. Only while their employee record's current assignment is in the central unit or a unit under it; otherwise the role gives no more than an ordinary records officer has, and the files list says so |
| Central Records Officer | ማህደር አስተዳደር > Personnel file settings | which institution, and which work unit of it, is the central unit; the scanning, sending and closing rules; the document types (a page of their own) |
| Organizational administrator | Personnel files | reads the files of the institutions in scope |

## Layout

```
Contracts               EmployeePersonnelFiles (summary for the employee page)
Contracts/Data          PersonnelFileRoles (permission sets), PersonnelFileStatus, PersonnelFileSummary
Domain/Models           PersonnelFile, PersonnelFileDocument, PersonnelFileDocumentType,
                        PersonnelFileMovement, PersonnelFileSetting
Application/Services    PersonnelFileAccess     who may see and do what (scope fails closed)
                        PersonnelFileService    open, scan, replace, remove, send, close, receive, cancel
                        PersonnelFilePresenter  rows, file page, duties
Application/Queries     EmployeePersonnelFileQuery (the contract)
Http/Controllers        File, Document, Movement, Archive, Settings
Database/Migrations     tables and document types; permissions and the two records roles
Lang/{en,am}            server messages
```

Pages: `resources/js/modules/personnel-files/pages` (rendered as
`modules/personnel-files/<Page>`), shared pieces in `lib.tsx`, the employee
page card in `EmployeeFileCard.tsx`, dictionaries in `i18n/{en,am}.ts` under
the key `personnelFiles`.

## Rules worth knowing

- Feature flag `personnel_files` (`FEATURE_PERSONNEL_FILES`, default on);
  route prefix `personnel-files.`.
- The custodian is the institution that holds the paper file. Only its
  officers change the file, and not while it is on its way.
- Nobody changes or receives their own file.
- A file has at most one open movement. A transfer hands custody to the
  receiving institution; closing sends the file to the central unit unless
  the central unit already holds it. Closing needs the central unit set.
- Scans follow the rules in the settings (ADR 0059, "Rules in the
  settings"): accepted formats (PDF, JPEG, PNG, checked by content), largest
  size (never above the server's PHP upload limit), files per upload,
  duplicate scans refused by SHA-256, page count, and per type the reference
  number and date. They sit on the private `local` disk under
  `personnel-files/<file id>`. Replaced and removed scans stay in the history;
  only managers and the central unit open them. A confidential type opens only
  for the custodian's records staff and the central unit.
- Sending and closing follow the rules too: dispatch letter number, a file
  that holds documents, every required type present, a note for the reason
  "other", a closing date not before the service start date. Movements on
  their way longer than `transit_overdue_days` are marked late.
- `PersonnelFileAccess` is a scoped binding and keeps the settings row for the
  request; tests that change the row directly call `forgetSettings()`.
- Go-live: `php artisan personnel-files:open-missing --as=<email>` opens every
  missing file (the button stops at 300 per click).
- Every view and download of a scan is audited, as is every write
  (`personnel_files.*` events).
- Employee delete for a mistaken registration: an empty file goes with the
  employee; a file with documents or movements blocks the delete.
- File numbers: `PF-<6 digits>`, unique; a clash retries.

## Tests

`tests/Feature/PersonnelFiles/PersonnelFilesModuleTest.php`.
