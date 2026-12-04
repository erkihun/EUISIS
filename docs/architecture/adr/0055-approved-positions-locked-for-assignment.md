# ADR 0055: Approved positions are locked for assignment

- Status: accepted; built
- Date: 2026-12-05
- Owner request (2026-12-05): "Once positions are approved they are locked at
  once; nobody can assign an employee to that position. When an employee is to
  be assigned, a user with the authority to open locked positions opens the
  one that is needed, and the employee is assigned to it."
- Same day, same area: positions can be approved several at a time from the
  registry (`positions.approve-establishments`), so a whole structure can be
  approved and locked in one step.

## Context

A position becomes a seat when its establishment is approved
(`PositionEstablishment` status Approved). Until now an approved seat with a
free slot accepted any placement: registration, the employee form, backbone
StartAssignment / TransferAssignment, transfer completion and vacancy
transfer completion all asked `PositionCapacityService::hasFreeSlot()` only.
The owner wants approval to close the seat, and a named authority to open it
for each placement.

## Decisions

1. **The lock lives on the position.** Columns `locked_at`, `locked_by`,
   `unlocked_at`, `unlocked_by`, `unlock_reason` on `positions`. Locked means
   `locked_at` is set. Positions already approved when the migration runs are
   locked as of their approval date, so the rule holds for existing data too.

2. **Approval locks at once.** `ApprovePositionEstablishmentAction` locks the
   position in the same request, for the single approve button and the bulk
   approve alike. Audit events `position_locked` and `position_unlocked`.

3. **One authority: `positions.unlock`.** It opens a locked position and locks
   an opened one again. Granted by default to the Structure Change Reviewer,
   the role that already approves establishments; Super Admin has it as every
   permission. The policy also asks that the user can view the position (same
   organization scope rule as the rest of PositionPolicy).

4. **An opening is good for one placement.** Every path that places an employee
   checks the lock before the seat count and refuses with
   `validation.position_locked`. After a successful placement on an approved
   position the lock closes again on its own (`relockAfterPlacement`).
   Registration, the employee form, transfer and vacancy completion and the
   structure import check it. Registration, StartAssignment, TransferAssignment
   and the structure import relock centrally, so
   the transfer and vacancy flows that use TransferAssignment are covered.
   The unlocker can also close an opening that was not used.

5. **Never-approved positions are not locked.** A draft position has no lock to
   speak of and keeps the earlier behaviour; the seat count still applies.

6. **Placement is not affected for people already seated.** The lock governs
   new placements only. Ending, moving or correcting an existing assignment is
   not blocked by it, and neither is reinstatement (backbone StartAssignment),
   which returns the employee to their own last seat; the seat count still
   applies there. The lock closes again after it if it was open.

7. **Follow-up the owner chose the same day.** Placing an employee still needs
   the existing placement permission; the lock adds a second hand, it does not
   replace that check.
   - *An opening expires.* A position opened and not filled within
     `positions.unlock_expiry_days` days (config `config/positions.php`, env
     `POSITION_UNLOCK_EXPIRY_DAYS`, default 7, 0 = never) locks again. The rule
     is checked before every placement and in the screens, and the daily
     `positions:settle-locks` run (01:10) writes the lock with the system as
     actor. An expired opening can be opened afresh.
   - *The reason is required.* Unlocking asks for a reason or the reference of
     the letter that asks for the placement; it is kept on the position and in
     the audit log.
   - *Locked positions cannot be chosen in the employee form.* They stay in the
     list with the lock sign so the registrar sees why, but the option is
     disabled.
   - *Signs.* In the registry the first column carries the green approved sign
     (where drafts carry the selection checkbox) and a lock sits beside the
     code while locked; an open position has no lock sign. The position page
     shows the approved and locked badges and, while open, until when.

8. **Only vacant positions carry a lock (owner, same day).** "When the
   change is approved only the vacant positions should be locked; locking and
   opening a position that already has its employee is of no use." So:
   - Approval locks an approved position only when it has a free slot. A
     position whose slots are all taken gets no lock.
   - After a placement, a position that is now full carries no lock and no
     opening (the fields are cleared; the audit log keeps the history). One
     with slots still free locks again.
   - When an assignment ends or moves away (backbone EndAssignment,
     TransferAssignment), the vacated position is settled and locks again.
   - `PositionLockService::settle()` is the one rule; the daily
     `positions:settle-locks` run (replacing `positions:relock-expired`)
     applies it to every approved position, which also catches approvals
     written outside the action and openings that expired.
   - The migration backfill locks only vacant approved positions.

## Consequences

- Placing someone on an approved position is now two steps by two roles:
  the unlocker opens it, HR places the employee.
- The registry shows a "Locked for assignment" / "Open for assignment" badge
  next to the approval badge, with the unlock or lock-again button for users
  who hold `positions.unlock`; the position page shows the same.
- Imports that place employees on approved positions need the positions
  opened first, like the forms.
- Tests: `tests/Feature/Positions/PositionLockTest.php`.
