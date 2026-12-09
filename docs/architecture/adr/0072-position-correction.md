# ADR 0072: Correcting a placement recorded on the wrong position

Date: 2026-12-09
Status: accepted

## Context

An employee is registered on a position. When the registrar picks the wrong
position there was no proper way to put it right:

- The employee edit page changes personal data only; it has no position field.
- Deleting the mistaken registration and registering again works only until the
  record has any history (a printed card, a service transaction, a case).
- A transfer has release, receiving and final approval and writes "transfer"
  into the employee's history.
- Floating and placing (ADR 0071) needs a decision letter, cannot be done on
  one day, and writes "was floating" into the history.

The owner asked (2026-12-09) how the position of an employee placed on a
position by mistake is changed, and agreed to a correction action of its own.

## Decision

1. A page of its own, **Correct the position**, reached from the employee's
   page (`employees.correct-position`), not a field on the edit form.
2. The current assignment is corrected **in place**: its position, work unit
   and job description are replaced; its first day stays. No new assignment row
   is opened, because the employee never worked on the wrong position.
3. The right position must be an active, vacant, unlocked position of the same
   institution; the usual placement refusal (ADR 0055, ADR 0065) applies.
   Another institution means a transfer.
4. The wrong position gets its slot back and locks again as any vacant approved
   position does; the right position carries no lock once filled.
5. A written reason is required. Who, when, why and both positions go to the
   audit log (`assignment_changed`).
6. The pay line is never touched. When the two positions are on different
   grades the confirmation says so and asks to check the pay record.
7. A floating employee (no position) is not corrected here; the floating pages
   place them.
8. Permission `employees.correctPosition`, checked inside the organization
   scope of the employee's institution, granted by default to the roles that
   hold the floating permissions on the HR side.

## Not decided by the owner (my choices)

- No time limit after registration: an old mistake can still be corrected. The
  audit record and the required reason are the safeguard.
- Performance agreements made on the wrong position are left as they are.

## Consequences

The assignment history of a corrected employee shows only the right position.
The trace of the mistake lives in the audit log, not in the history.
