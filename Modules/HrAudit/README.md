# Human resource audit

The audit work unit of the bureau audits the human resource work of the
institutions. Decision record: `docs/architecture/adr/0070-human-resource-audit-module.md`.
Feature flag: `hr_audit` (`FEATURE_HR_AUDIT`, on by default).

## Who does what

| Who | Needs | Does |
| --- | --- | --- |
| Head of the audit unit | role **HR Audit Head** and a current assignment in the audit unit | chooses the unit and limits, approves the yearly plan, opens audits, assigns teams, runs the checks by hand |
| Auditor | role **HR Auditor** and a current assignment in the audit unit (or a unit under it) | fieldwork, findings, the report, review of answers, the automatic checks' cases |
| HR officer / organizational admin of an institution | `hr_audit.findings.view`, `hr_audit.findings.respond`, scope on the institution | reads the findings sent to the institution, answers, reports the correction |
| Leader with a city-wide role | `hr_audit.findings.view` | reads the findings of every institution |

An audit permission without an assignment in the audit unit opens nothing. The
overview page tells such a reader why.

## First set-up (once, by an administrator)

1. Settings → choose the institution and the audit work unit from the structure.
2. Give the audit staff the **HR Audit Head** / **HR Auditor** roles. Their
   user accounts must be linked to their employee records.
3. Settings → set the answer, reminder and raising days, the retirement and
   minimum ages according to the law in force, and fill the "legal basis" of
   the checklist rows. No legal reference is shipped.
4. The scheduler must be running (`schedule:run`): checks at 02:30, follow-up
   at 08:15, Addis Ababa time.

## Layout

```
Contracts/Data          statuses, subjects, role and permission names
Domain/Models           settings, checklist, plan, audit, team, checks, sample, finding, events, attachments, observations
Application/Services    HrAuditAccess (who may do what), EngagementService, FindingService,
                        ObservationService (the checks), FollowUpService, HrAuditNotifier, HrAuditPresenter
Application/Rules       one class per automatic check
Http/Controllers        Overview, Plan, Engagement, Fieldwork, Finding, Observation, Settings
Infrastructure/Console  hr-audit:run-checks, hr-audit:follow-up
resources/js/modules/hr-audit   pages and both languages
```

## Rules worth knowing

- Audit powers = permission **and** assignment in the audit unit. No unit chosen = nobody.
- Nobody handles a finding, a sampled record or a case about their own record.
- Whoever reported a correction does not confirm it.
- A draft finding, the checklist notes, the sample and the cases never reach an institution.
- State changes are compare-and-set: a step succeeds only from the state it expects.
- A failed check changes nothing; a complete run sets aside what it no longer sees; a dismissed case stays dismissed.
- Evidence: PDF, JPEG, PNG by content; private disk; every opening logged.
- The checks read other modules' tables and never write them
  (`tests/Feature/Architecture/ModulePublicApiTest.php` lists the one declared reader of personnel files).

## Commands

```
php artisan hr-audit:run-checks     # the automatic checks now; exit code 1 when a check failed
php artisan hr-audit:follow-up      # reminders and raising of late findings
```

## Tests

`php artisan test tests/Feature/HrAudit` (SQLite). On MySQL/MariaDB and
PostgreSQL see `docs/architecture/dual-database.md`.

## Readiness check of 2026-12-09

What was checked before hand-over, and what was not.

| Check | Result |
| --- | --- |
| Module tests (27) on SQLite, MariaDB 10.4, PostgreSQL 18 | passed on all three |
| Fresh schema migration and seeders on an empty MariaDB database | passed |
| Type check, code style, asset build | clean |
| Translations: 548 English = 548 Amharic keys, placeholders match | clean |
| Routes: 52, every one behind sign-in, second factor, admin access and a throttle | checked |
| Browser walk-through in Amharic on MariaDB: choose the unit, plan, audit, team, checklist, sample, automatic checks, finding with evidence, report, institution's answer, correction, confirmation, closing the audit | done; every step left its audit-log event |
| A reader with the role but outside the unit | sent to the overview, which says why |
| Architecture, access, menu, route-list and retention tests | passed, except two failures in other modules' strings and icons |
| `ModulePublicApiTest` | the 70 cases that name this module passed; the whole file runs out of memory (2 GB) on this workstation, with or without this module's cases |

The last change (the redirect to the overview) was run on SQLite only; the
MariaDB and PostgreSQL runs were made just before it.

Not checked: the whole test suite in one run; real production data; the
scheduler on the production server; uploading from a phone camera; printing on
paper. The legal references of the checklist, the retirement and minimum ages
and the retention period of audit records are set by the audit unit and the
bureau, not by the code.
