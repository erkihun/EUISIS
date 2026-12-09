# ADR 0070: Human resource audit module

- Status: accepted
- Date: 2026-12-09
- Decided by: the system owner, in the working session of 2026-12-09. The owner
  gave one rule (the audit unit is taken from the organization structure) and
  asked for a module ready for production. The rest are defaults taken under
  the standing delegation and can be changed by the owner.

## Context

The bureau has a work unit that audits the human resource work of the
institutions: whether recruitment, placement, promotion, transfer, records,
pay, leave, discipline, performance and separation followed the rules. The
audit was done on paper. A finding was sent by letter, and nothing showed
whether the institution answered, whether the correction was made, or whether
the same gap came back the next year. The employee records already in አገልጋይ
were not used to notice gaps between audits.

The owner's rule: **the audit work unit is in the structure, so it is taken
from there.** The module does not keep its own list of auditors.

## Decision

A new module, `Modules/HrAudit`, behind the feature flag `hr_audit`.

### 1. Who the auditors are

The settings name one work unit of one institution as the audit unit. An
employee whose **current assignment** is in that unit, or in a unit under it,
is audit staff. An audit permission works only for audit staff: permission
**and** assignment, both. Moving an auditor out of the unit closes the audit
pages to that person on the same day, without touching roles. While no unit is
chosen nobody can do audit work (fails closed). The settings page opens by
`hr_audit.settings.manage` alone, because the unit must be chosen before
anybody can be its staff.

Two roles are given by default: **HR Auditor** (`hr_audit.view`,
`hr_audit.conduct`) and **HR Audit Head** (those plus `hr_audit.manage`,
`hr_audit.settings.manage`).

### 2. The institution's side

An institution sees only the findings sent to it. `hr_audit.findings.view` and
`hr_audit.findings.respond` follow the holder's organization scope; they are
given by default to the HR Officer and the Organizational Admin. A holder of
`hr_audit.findings.view` with an unrestricted (global) role reads the findings
of every institution: this is the leaders' city-wide view, and it is read-only.
Draft findings, the checklist working notes, the samples and the automatic
checks are never shown to an institution.

### 3. The audit

yearly plan → audit → team → fieldwork → report → answers → closing.

- A plan is written for a budget year and approved by the head of the unit.
  An approved plan no longer changes.
- A regular or follow-up audit is opened under an approved plan. A special
  audit needs no plan but needs its reason in writing.
- The head assigns the team and its leader from the audit staff who hold the
  auditor role.
- The leader starts fieldwork after the institution was notified by letter
  (letter number and date are recorded). At that moment the checklist rows of
  the audit's subjects are copied into the audit; later changes of the
  checklist do not reach a started audit.
- The team records a result for every checklist row and may draw a random
  sample of the institution's serving employees (up to 100 at a time, 500 in
  one audit). An auditor reviewing a sampled record sees the facts personnel
  decisions rest on and the assignments. The national ID number, contact
  details and photo are not shown. Each opening of a sampled record is written
  in the audit trail.
- The report can be issued only when every checklist row has a result and
  every sampled record was reviewed. Issuing it sends every draft finding to
  the institution with one answer date.
- The head of the unit closes the audit once all its findings are closed or
  withdrawn, and can cancel it, with a reason, until the report is issued.

### 4. The finding

draft → sent → answered → being corrected → correction reported → closed, with
return paths, and withdrawn.

- A finding states what was found, what the rule requires, the cause, the
  effect and the recommendation, with seriousness (low, medium, high,
  critical) and evidence files.
- The institution accepts it with a correction plan (steps, who is
  responsible, due date) or disputes it with reasons.
- The auditors accept the plan, return the answer, or withdraw the finding.
- The institution reports the correction with evidence; the auditors confirm
  it or return it with a new due date.
- **Nobody handles a finding about their own record**, on either side.
- **Whoever reported a correction does not confirm it.**
- Each step changes the state only from the state it expects, so two people
  acting at once cannot both succeed; every step is kept in the finding's own
  history and in the audit trail.
- A finding from the same checklist row or the same automatic check as an
  earlier finding of the same institution is marked as **repeated**.

### 5. Follow-up

Every morning (08:15) late findings are looked at. The institution is reminded
every `reminder_days`; a finding late by `escalation_days` is raised once to
the head of the audit unit. Defaults: 15 days to answer, a reminder every 7
days, raised after 30 days. All are settings.

### 6. Automatic checks

Every night (02:30) ten checks read the records and note cases for the
auditors: a serving employee with no assignment; an assignment with no
position; one position held by several employees; an employee on a position
that is not active; a current assignment past its end date; serving past the
retirement age; under the minimum age at the start of service; a record
missing basic facts; one national ID number on several records; a serving
employee with no personnel file (only while the personnel files module is on).

- A case is an observation, not a finding. An auditor writes a finding from it
  inside an audit, or dismisses it with the reason.
- A case that is no longer true is set aside by the next complete run. A check
  that failed changes nothing, so a failure never hides cases.
- A dismissed case is not raised again while it stays the same.
- Each check can be turned off in the settings.
- The checks read the other modules' tables without changing them.

### 7. Evidence files

PDF, JPEG and PNG only, decided by the bytes of the file and not by its name.
Files are kept on the private disk and are served only through a page that
checks the reader's right to the finding; each opening is written in the audit
trail. The size limit is a setting (default 10 MB, at most 25 MB).

### 8. What was deliberately left out

- **No legal article numbers are shipped.** The checklist's "legal basis"
  column is empty until the audit unit fills it from the laws it works with.
  Nothing in the module invents a citation.
- **No retirement or minimum age from law is asserted.** The two ages are
  settings (defaults 60 and 18) that the unit sets to what the law in force
  says.
- **No signature inside the system.** The printed report has lines for the
  names and signatures of those who prepared and approved it.
- Financial audit and the audit of other subjects are not part of this module.

## Consequences

- The audit unit must be chosen in the settings, and its staff given the
  auditor roles, before the module does anything. Until then the pages say so.
- Auditors read employee records of every institution through the sample
  only, never through the employee pages, and every such reading is logged.
- Retention of audit records is a decision the owner has not taken; the tables
  are listed in the retention matrix with no automatic deletion.
- The module follows ADR 0066: no engine-specific SQL; it runs on
  MySQL/MariaDB and PostgreSQL.

## Readiness

The gate the module must pass before it is called ready is in
`Modules/HrAudit/README.md`, with what was checked and what was not.
