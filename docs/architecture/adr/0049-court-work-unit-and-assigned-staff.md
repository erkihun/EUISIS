# ADR 0049: The court is a work unit of its institution, and its staff are assigned from that unit

- Status: accepted; built
- Date: 2026-12-01
- Deciders: product owner (the rule), engineering (design; the details below
  were decided under the owner's standing delegation of rule choices)

## Context

The owner asked (2026-12-01): the court is a self-standing work unit within one
institution, so the court module needs a "work unit" (የሥራ ክፍል) where, as in
the employee grievance settings, the work unit is chosen and the employees in
it are assigned.

Until now the only way into the court was an EUISIS role holding `court.*`
permissions (ADR 0020). Nothing tied the court to the organization structure,
and an employee of the court's own unit needed a role granted by hand on the
Roles page. The grievance module already has the wanted pattern: an existing
organization unit is designated and its own staff are named (ADR 0029), and a
seat gives permissions without a system role (ADR 0043).

## Decision

1. **One work unit is the court.** `court_work_units` records the existing
   organization unit (and its institution) chosen as the court. Nothing is
   created in the organization structure. One is in force at a time: choosing
   another sets the earlier one aside; staff also placed in the new unit keep
   their responsibility, the assignments of the rest end (`unit_changed`).
2. **Staff are assigned from that unit.** `court_work_unit_members` holds one
   row per assignment: employee, responsibility, start date. Only an active
   employee whose current assignment is in the unit, or in a unit beneath it,
   can be assigned. History is kept: an assignment is ended, never deleted.
3. **The positions are those of the court's approved structure.** The same
   day the owner supplied the approved structure study of the Administrative
   Court (Public Service and Human Resource Development Bureau, Megabit 2017
   E.C.) and asked that the court's working follow it. The page therefore
   offers the study's job positions, in its three parts
   (`CourtWorkUnitMember::POSITIONS`):
   - the bench: presiding judge of the court (ተጠሪ ዳኛ), bench chair judge
     (ሰብሳቢ ዳኛ), judge;
   - the bench services team: team leader, registrar, court clerk, bench
     assistant, customer reception officer;
   - the information and technology team: team leader, human resource
     information verifier, records and archive officer, data encoder.

   Each carries the permissions of a default role in `DefaultRoleMatrix`, so
   the two cannot drift apart, plus the few its duties in the study add. This
   mapping is an engineering decision, not the study's wording: presiding
   judge = Court President + managing this page; bench chair = Court Judge +
   giving cases to the bench's judges; judge = Court Judge; team leader and
   registrar = Court Registrar; clerk = Court Viewer + documents, letters and
   notes; bench assistant = Court Viewer; reception = cases, hearings and
   parties, read only; information team leader = Court Administrator;
   information verifier = Court Inspector (the investigations judges order);
   records officer = Court Viewer + documents; data encoder = Court Viewer +
   registering and correcting cases and documents. One presiding judge at a
   time. The executive secretary, the messenger and the ICT support expert of
   the study have no court duty in the system and are not offered.
4. **The assignment gives the permissions.** `Modules\Court\Contracts\CourtWorkUnitSeats`
   feeds a `Gate::before`, `CourtStaffMember` (court access, `hasPermission`,
   `hasRole('judge')`) and the page's `auth.permissions`. It counts only while
   the assignment is in force, the work unit is in force and the employee is
   still placed in the unit, checked on every request: a transfer out of the
   court ends the permissions the same day, before anyone ends the assignment.
   The page closes such assignments when it is next opened (`left_unit`,
   `left_service`). `dashboard.view` is never derived.
5. **Roles still work.** A role with `court.*` permissions opens the court as
   before (ADR 0020); the assignment is a second way in, not a replacement.
6. **Who manages it.** New permission `court.work-unit.manage`, held by Super
   Admin, the Court Administrator default role, and the employees assigned as
   presiding judge or information and technology team leader. Choosing or moving the court's unit also needs
   the account's organization scope to cover the institution (ADR 0003), so in
   practice the Super Admin or a scoped Court Administrator role does that;
   an assigned administrator manages the staff. Nobody gives or changes their
   own responsibility.
7. **Menu.** "Court Work Unit" sits in the Tribunal Court menu under
   Administration. An employee-only account with an assignment sees the
   Tribunal Court menu below My Portal, filtered by its permissions.
8. **Court record at once.** The court lists its staff from `court_staff`
   (teams, case and panel pickers). The row is made when the employee is
   assigned, if they have a user account, so they can be picked straight away.

9. **The court's three services as case types.** The study (parts three and
   five) names three services: a petition or direct suit, an appeal, and an
   application for leave to appeal out of time. The Case Types page offers to
   add the ones missing (`StandardCaseTypes`, by the study's Amharic names,
   with the appeal matters of Proclamation 86/2017 in the description).
   Nothing is added on its own; a type the court already has is left as it is.
   The case-number prefixes (አቤ, ይግ, ይማ) are a suggestion the court can change.

10. **Teams are formed from the work unit's staff.** The owner added (2026-12-02)
    that a court team is made up of the staff of the court's work unit, not of
    another work unit. The Teams pages therefore offer, and accept, as leader
    or member only the employees assigned a position in the work unit in force
    (`CourtWorkUnitService::staffPositions`), each shown with that position;
    an account that reaches the court only through a role is not offered.
    Whoever stops being court staff (assignment ended, transferred out, left
    the service, or the court moved to a unit they are not in) leaves their
    team and leads none. A member already in a team is not thrown out by this
    rule alone; a team keeps the leader it has until it is changed.
11. **Teams have no hierarchy.** A team is a group of the work unit's staff,
    not a work unit of its own, so the "parent team" of court-ms is gone from
    the form, the list, the team page and the code (owner, 2026-12-02). Every
    team is a bench on the hearing board. The `court_teams.parent_id` column
    is left in the table, unread and unwritten; a parent sent to the server is
    ignored.

## From the study, not built yet

Read in the study and left for the owner to order, because each is a piece of
work of its own (and new modules are frozen during the pilot):

- The Judges' Administration Council: discipline complaints against judges,
  judges' own grievances, performance criteria and incentives, its office.
- (Built the same day as ADR 0050: the copy of a decision reaching the
  parties within five working days, with the sixty days to appeal shown.)
- Leave to appeal out of time as its own procedure (today it is only a case
  type), the circuit bench, hearings by video, the court's own satisfaction
  survey and complaints about its service.
- The study's service standards (minutes per step, yearly volume) as targets
  against which the registry's work is measured.

## Not decided here

- No signature is taken at assignment; court staff keep their signature and
  stamp on their court profile as before.
- The readiness hints (a presiding judge; three judges counting the presiding
  judge and the bench chairs; a registrar or the bench services team leader)
  only warn; they block nothing. A bench of a chair and two judges is the
  study's composition and the court module's existing decision panel.
- The legacy `court_euisis_staff_units` mirror (court-ms over the partner API)
  is untouched and still unused by any screen.

## Consequences

- An employee of the court's unit needs no court role: HR places them in the
  unit, the court administrator assigns the responsibility.
- An assigned employee without a user account is shown as such; the assignment
  takes effect when the account exists.
- Every account with an employee record costs one indexed query per request to
  resolve its court assignment (as committee seats do).

## Security and privacy impact

Assigning a responsibility grants permissions, so it is behind its own
permission, refuses self-assignment, is limited to the unit's own staff and is
written to the audit log like every court record change. Permissions end with
the placement, not with a manual step.

## Operational impact

Two migrations: the tables, and the registration of `court.work-unit.manage`
(additive grant to existing Court Administrator roles). No data migration.
Tests: `tests/Feature/Court/CourtWorkUnitTest.php`,
`tests/Feature/Court/StandardCaseTypesTest.php`.
