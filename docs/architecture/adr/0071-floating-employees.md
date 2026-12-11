# ADR 0071: Floating employees (ተንሳፋፊ ሠራተኞች)

- Status: accepted
- Date: 2026-12-09
- Decided by: the system owner, in the working session of 2026-12-09

## Context

An employee is registered on a position. When an institution changes its
structure it takes employees off their positions and places them on others,
and some are left without a position. Such an employee is called floating
(የተንሳፈፈ). The employee is still employed.

Until now the system had no such state. `EndAssignment` closes a placement, but
it means the employment itself ended. An employee taken off a position without
a new one could not be told apart from one who left, had no reason or decision
on record, and appeared on no list.

## The owner's rules

1. A floating employee is paid the salary. Allowances are not paid.
2. Floating has no time limit.
3. Placed on a lower position, the employee keeps the salary. Placed on a
   higher position, the employee gets the higher pay.
4. Floating employees come first when a position is filled, but this is not
   binding.
5. A floating employee may be placed in another institution (added on
   2026-12-09, after the first four; decisions 11 to 17 below).

## Decision

1. **Floating is a recorded period.** `employee_floating_periods` holds one row
   per period: the employee, the institution, the position and assignment left,
   the first floating day, the reason (restructuring, position abolished,
   positions merged, other), the decision letter and its date, the work unit
   the employee answers to meanwhile, who recorded it, and how and when it
   ended. One employee has at most one open period.
2. **The assignment history stays whole.** Making an employee floating runs the
   backbone command `TransferAssignment` to an assignment in the same
   institution that names no position. The employee keeps an active current
   assignment, so organization scope, leave, attendance and the ID card go on
   as before. The employment status does not change.
3. **The position left is vacant at once.** Its seat is released the day before
   and it locks again like any approved vacant position (ADR 0055). One
   position still holds one employee (ADR 0065); a floating employee holds
   none.
4. **The supervisor is the head of the host unit.** While the assignment names
   no position, the reporting line resolves to the head position of the
   assignment's work unit (ADR 0025). Without a unit, or without a marked head,
   the outcome stays "no position" or "unit head not configured".
5. **Salary goes on, allowances stop.** Pay lines belong to the employee, so
   the salary continues untouched. Allowance lines are not closed; they are
   left out of every pay figure for as long as the employee is floating, and
   the pay pages say so. They count again from the day of placement.
6. **Placement ends the period.** A user with the authority places the
   employee on a vacant position, of the same institution or of another one
   (decision 11). The usual placement
   rules apply: the position must be active, free and opened for assignment
   (ADR 0055). A placement by another process (transfer, vacancy transfer)
   also ends the period, and so does the end of employment.
7. **Pay on placement.** With the Pay module on and a pay line in force:
   - position grade above the employee's recorded grade: a new pay line opens
     on the placement day at the lowest step of the position's grade that pays
     more than the current salary (reason: promotion);
   - same or lower grade: nothing is written. The pay line stays, and because
     the recorded grade is the pay line's (ADR 0054, decision 11), the salary
     and grade are kept.
   The outcome (raised, kept, not checked) is stored on the period.
8. **Priority is shown, not enforced.** The page of a vacant position lists the
   institution's floating employees, those on the position's grade first, with
   a link to place them. Nothing blocks a hire or a transfer.
9. **Authority.** `employees.viewFloating` shows the list;
   `employees.float` makes an employee floating and places one. Both follow
   organization scope. They go to the roles that already implement structure
   changes and manage employees.
10. **No time limit.** No expiry, no reminder. The list shows the number of
    days so that long periods are visible.

### Placement in another institution (owner's rule 5)

11. **The position may belong to another institution.** The placement page
    offers the institutions in which the user holds the authority, the
    employee's own first, and lists the vacant positions of the one chosen.
    The placement runs the same backbone command: the new assignment names the
    position's institution and work unit, so from the placement day the
    employee belongs to the receiving institution for organization scope,
    reporting line, leave, attendance and every list. The floating period stays
    with the institution left and records where the employee went
    (`to_organization_id`) and the letter that decided it
    (`placement_reference`, required when the institution changes, optional
    otherwise).
12. **Authority at both ends, failing closed.** The user needs
    `employees.float` in the institution the employee floats in and in the
    institution of the position (ADR 0003). The service checks it, not only the
    page, so a hand-made request for a position outside the user's scope is
    refused. No new permission.
13. **The position rules do not change.** The position must be active, free
    and opened for assignment (ADR 0055), and it holds one employee
    (ADR 0065). An opening made in the receiving institution is what lets the
    placement through; the placing user cannot open it unless they also hold
    `positions.unlock` there.
14. **Pay follows the employee; the payer changes.** The rule of decision 7 is
    the same: higher grade, higher pay; same or lower grade, salary kept. In
    another institution the receiving institution pays from the placement day:
    - raised: the promotion line is opened with the receiving institution as
      payer;
    - kept: a new pay line opens on the placement day with the same grade,
      step and salary and the receiving institution as payer (reason: other),
      so pay reports count the employee where they work. The salary figure is
      never lowered;
    - allowance lines paid by the institution left end the day before the
      placement. Allowances in the receiving institution are that
      institution's to record.
15. **Not a transfer application.** The Transfer module stays the way an
    employee who holds a position moves between institutions: an announcement,
    applications, selection and approvals. A floating employee holds no
    position and is placed by decision, so there is no announcement and no
    application; the letter number is the record. The move is written to the
    assignment history, to the floating period, to the integration events
    (kind `floating_placement`) and to the audit log of both institutions. No
    `employee_transfers` row is written. The ID card is flagged for review, as
    a transfer does.
16. **No hosting in another institution while floating.** The work unit a
    floating employee answers to meanwhile must belong to their own
    institution. Working for another institution without being placed there is
    secondment, which has its own rules; a floating employee who should work
    elsewhere is placed there.
17. **The priority list is unchanged.** The page of a vacant position still
    names the floating employees of its own institution (decision 8). Floating
    employees of other institutions are found on the floating list.

## My reading where the owner's words left room

- "Higher position" is read from the scale in force: a grade is higher when it
  starts on a higher salary than the grade the employee is paid on, so the rule
  does not depend on how grades are named. Which step of the higher grade
  applies was not stated; the lowest step that pays more than the current
  salary is the usual civil-service rule. An HR officer can open a different
  line by hand.
- A placement through the Transfer or Recruitment module ends the period but
  does not open a pay line; those processes never wrote pay lines.
- "May be placed in another institution" was read as a real move: the employee
  becomes an employee of the receiving institution, not a guest of it. That
  the receiving institution pays, that the old allowance lines end, that a
  letter number is required and that the authority is needed at both ends are
  my decisions; the owner stated only the rule itself.

## Not built here

- One page that settles every affected employee when an organizational change
  request is implemented, with the change not closing while someone is left
  undecided.
- A floating count in the Situation Room.

## Consequences

- **Amended 2026-12-10, owner's rule: "every employee in the system who is not
  placed on a position is floating."** A current active assignment without a
  position is floating in every case, whatever made it so: registration or
  import without a position, a transfer that names none, a return to work.
  The system opens the period itself the moment such an assignment is saved
  (reason `unassigned`, from the assignment's first day, no decision letter),
  and a migration opened the missing periods for the employees already in that
  state. The period row stays the one thing every reader looks at, so the pay
  rule (no allowances), the list, the priority hint and the placement page
  apply to them unchanged. A decision recorded on the floating page is written
  onto the same period.
- Reports that count employees by position will not count floating employees;
  the floating list is where they are found.

## Security impact

Two new permissions, scoped by organization. Every action writes an audit log
entry (`assignment_changed`) with the decision reference. No new personal data.
A placement in another institution needs the authority in both institutions
and writes one audit entry for each.

## Operational impact

One migration (table and permissions) and a second one that adds
`to_organization_id` and `placement_reference` to the period. No scheduled job.
