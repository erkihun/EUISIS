# ADR 0042 — Public complaints: committees, teams and the directorate

Date: 2026-11-29
Status: Accepted (owner request, 2026-11-29)

## Context

The owner: some institutions handle public complaints (የተገልጋይ ቅሬታ) through a
committee, some through a team and some through a directorate, so complaints need
their own setup like the employee grievance one (Committees, Teams, Directorate pages).

Until now `/complaint-admin/units` held complaint committees only (ADR 0035): bodies
without a work unit, plus older unit-based rows that could not be told apart as team
or directorate.

## Decision

- `public_case_handling_units.kind` (nullable string): `committee`, `team` or
  `directorate` for complaint rows; null for Tip-off and feedback units. The migration
  backfills complaint rows: no work unit → committee, a work unit → team.
- Three pages under the complaint module's own prefix, one controller with a route
  default `kind`:
  - `/complaint-admin/units` — Complaint Committees (`public-complaints.units.index`,
    unchanged address), where the appeal committee and head's office are also formed.
  - `/complaint-admin/teams` — Complaint Teams (`public-complaints.teams.index`).
  - `/complaint-admin/directorate` — Complaint Directorate (`public-complaints.directorate.index`).
  Saving, members and signatures keep the `public-complaints.units.*` routes; the store
  request carries `kind`.
- A team or directorate is one of the institution's existing work units; its members are
  that unit's staff (the same rules as the Tip-off unit). It hears complaints first
  (`stage = first_instance`); the appeal and the head's office stay committees.
- One active complaint directorate per institution (checked when saving and when one is
  switched back on). Teams are not limited beyond one row per work unit.
- Routing is unchanged: a team or directorate is offered to complaint routing rules as a
  designated work unit, a committee as `committee`. Where a complaint goes first and where
  it moves up when unanswered is set on the routing rules page (escalation levels, ADR 0033).

## Not done

- Escalation across institutions (the grievance ladder's "parent institution's team →
  PSHRD directorate") is not part of complaints: complaint routing rules name handlers
  within one institution. The owner did not ask for it.
