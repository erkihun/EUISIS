# ADR 0050: The copy of a decision is tracked against its five working days

- Status: accepted; built
- Date: 2026-12-01
- Deciders: product owner (the rule and the source of the working days),
  engineering (design; the details below were decided under the owner's
  standing delegation of rule choices)

## Context

The court's approved structure study (Megabit 2017 E.C., see ADR 0049) quotes
Proclamation 86/2017: the Administrative Court makes the copy of its decision
reach the appellant or the institution's representative within five working
days of the decision, and a side that argues a basic error of law may appeal
to the Addis Ababa City Appellate Court within sixty days of receiving it. The
study also lists late copies among the court's service problems.

The system recorded neither the day a copy was handed over nor a last day.
The owner chose this item from the list left open in ADR 0049, and said the
working days are to be taken from the system's settings.

## Decision

1. **One record per decision and side.** `court_decision_copies`: the side
   (appellant/applicant, respondent institution's representative), the day
   the copy reached it, how (handed over at the court, sent with a covering
   letter, taken in the portal), who received it, a note, who recorded it. A
   second record for the same side corrects the first.
2. **The clock.** It starts on the decision date once the decision is
   published, and the last day is five working days later
   (`DecisionCopies::WORKING_DAYS`). A draft has no deadline.
3. **Working days come from the system.** `StatutoryDeadlineService` gives the
   work week: the schedule marked "counts statutory deadlines" under Working
   Days → Work Weeks (ADR 0048), else the civil-service week; public holidays
   come from the shared list. The court keeps no calendar of its own, and the
   last day is calculated when shown, so a correction of the calendar shows at
   once.
4. **States.** not published · to be delivered · overdue (with the working
   days past the last day) · delivered · delivered late. They show as a
   column on the decisions register, with a notice counting the overdue ones
   and a list of the copies still to be delivered, oldest first; and as a
   panel on the decision page.
5. **Taken in the portal counts.** When a party downloads the approved,
   published decision in the applicant or respondent portal, that day is
   recorded as the day the copy reached that side, unless the registry
   already recorded one.
6. **The sixty days.** Once a side has its copy, the page shows the last day
   to appeal a basic error of law: sixty calendar days from that day
   (`DecisionCopies::APPEAL_DAYS`). It is shown, not enforced: that appeal is
   filed with another court.
7. **Who records.** New permission `court.decision.copy.record`, in the Court
   Registrar and Court President default roles, and so held by the positions
   registrar, bench services team leader, presiding judge and (added) court
   clerk. A copy is recorded only for a published and approved decision, not
   dated before the decision or in the future.
8. **What the registry sees.** Decisions stay confined to their bench. A
   holder of `court.decision.copy.record` additionally sees the *published*
   decisions of every bench, never a draft, because it hands out their copies.

## Not decided here

- The numbers five and sixty are the law's and are constants, not settings.
- No reminder is sent before the last day; the register shows what is due.
- Decisions published before this was built (for instance imported from
  court-ms) appear as overdue until their copies are recorded.

## Security and privacy impact

Item 8 widens who can read a published decision inside the court: registry
staff with the new permission. Drafts, bench notes and reviews of unpublished
decisions are unaffected. Records are written to the audit log like every
court record change.

## Operational impact

Two migrations: the table, and the registration of
`court.decision.copy.record` (additive grant to existing Court Registrar and
Court President roles). Tests: `tests/Feature/Court/DecisionCopyTrackingTest.php`.
