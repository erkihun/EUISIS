# ADR 0057: Transfer seats are taken at selection

- Status: Accepted (2026-12-06)
- Context: review of the Transfer module after ADR 0055

## Context

A review of the announced-transfer flow (announcement → application →
screening → selection → release/receiving/final approval → implementation)
found that the seat rules were only enforced at the very last step:

- The assignment lock of ADR 0055 was checked only at implementation, after
  every approval. An opening also expires after `positions.unlock_expiry_days`
  (7 by default), while the approvals after a selection take weeks, so
  even a position opened on purpose locked again before the last step.
- Any number of candidates could be selected for one vacancy; the extra ones
  passed every approval and failed at implementation.
- One employee could be selected in several announcements at once.
- The next approval stage was worked out from the settings as they were at
  that moment, so a settings change mid-way left applications stuck at a
  stage with no approval row, or left a row pending for ever.

Other bugs fixed in the same change: the selector's effective date was
dropped (every selection took today's date), "require the same position"
compared position records (so nobody could ever pass it), and a system
error's raw message (SQL with values) was stored as the visible failure
reason.

## Decision

1. **Selection is where a candidate takes a seat.** `SelectTransferCandidateAction`
   refuses when the destination position is locked for assignment, when
   the line's advertised vacancies are already held by other selected
   candidates (selected, in approval, approved, implementation failed or
   transferred), or when the employee has another selection in progress or
   an active direct transfer.
2. **The lock is checked at publication and at selection, not at
   implementation.** The announcement readiness check (and so publication)
   reports `POSITION_LOCKED`. Implementation still checks the seat count
   (CON-5) and capacity, but not the lock: a selection made while the
   position was open is the placement decision.
3. **The approval chain is fixed at selection.** The approval rows created
   at selection decide the next stage (release, then receiving, then final);
   today's settings are not read again.
4. **One transfer at a time per employee** applies to both paths: a direct
   transfer request is refused while an announced selection is in progress
   (`EmployeeTransferActivity::hasSelectionInProgress`).
5. **"Same position" means the same kind of post**: the same occupation, or
   the same title when either side has no occupation.
6. Implementation failures keep business-rule messages; any other error is
   stored as a generic, translated message and the details go to the log.

## Consequences

- HR must open a locked position before publishing an announcement for it,
  and once candidates are selected the opening may expire without harm.
- Applications already stuck at a stage with no approval row (from earlier
  settings changes) are not repaired by this change.
- Tests: `tests/Feature/Transfers/TransferSelectionRulesTest.php`.
