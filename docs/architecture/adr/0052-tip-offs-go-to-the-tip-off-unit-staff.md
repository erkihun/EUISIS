# ADR 0052: A public Tip-off is handled by the staff of the institution's Tip-off unit

- Status: accepted; built
- Date: 2026-12-02
- Deciders: product owner (the rule: "የሚያስተናግደው አካል ለተገልጋይ ጥቆማ የተሰየመው የሥራ ክፍል
  ሠራተኞች"), engineering (design; the details below were decided under the
  owner's standing delegation of rule choices)

## Context

ADR 0034 lets an institution designate one of its own work units to handle
public Tip-offs and name the staff who serve in it. A Tip-off still reached
that unit only through a routing rule. An institution that had designated its
unit and named its staff, but had written no rule, saw every Tip-off stay
"unrouted" with "no handler yet" — the local bureau had exactly this: a
Tip-off unit with two serving staff, no rule, four waiting Tip-offs.

Complaints already had the direct path (ADR 0035): with no rule, a complaint
goes to the institution's complaint committee. Tip-offs did not, and a
corruption Tip-off was taken only by a rule naming the corruption type, with
the wider policy left open (`OFFICIAL_TIP_ROUTING_POLICY_REQUIRED`).

Reviewing the Tip-off case list on 2026-12-02 the owner stated the rule: the
handler of a public Tip-off is the staff of the work unit designated for
Tip-offs.

## Decision

1. **The Tip-off unit is the default handler.** A Tip-off that no routing rule
   claims is assigned to the institution's active Tip-off unit (the oldest one
   when there are several). Its serving members are the handlers, as for any
   case assigned to a designated unit (ADR 0034).
2. **Both tip types.** The owner's rule makes no exception, so a corruption
   Tip-off follows the same path. Among routing rules it is still taken only
   by a rule that names the corruption type; the change is that with no such
   rule it goes to the Tip-off unit instead of waiting unrouted.
3. **Rules still come first.** An institution that wants a different handler
   for some Tip-offs writes a rule, and the rule wins.
4. **No unit, no handler.** An institution with no active Tip-off unit keeps
   the old behaviour: the Tip-off is unrouted and the routing administrators
   are told.
5. **Waiting Tip-offs are handed over.** Designating a Tip-off unit, or
   switching one back on, assigns to it the institution's open Tip-offs that
   nobody holds: the unrouted ones, and any taken into review before handlers
   existed (their status is kept).
   `php artisan tip-offs:route-waiting` does the same for every institution;
   it is for the Tip-offs received before this rule and is safe to run again.
6. **The list names the staff.** On the Tip-off and complaint case lists the
   handler column shows the staff serving today in the unit or committee that
   holds the case (head first), with the body's name beneath. A case held by a
   person or a role shows that name, as before.

## Consequences

- A Tip-off about a member of the Tip-off unit also reaches that unit. The
  existing guards stay as they are: the target employee can neither open nor
  act on a case about themself. An institution that wants such Tip-offs to go
  elsewhere needs a rule; no second body is assumed here.
- No response deadline is set by this path (a deadline comes from a rule's
  response days), the same as the complaint path of ADR 0035.
- A unit with no serving member can receive Tip-offs; its board already warns
  that no members serve in it, and coordinators still see the cases.

## Code

- `PublicFeedbackRoutingService::route()`, `assignToHandlingBody()`,
  `routeWaitingTipOffs()`
- `PublicCaseHandlingUnitService::designate()`, `update()`,
  `servingStaffNames()`
- `Modules/Feedback/Infrastructure/Console/RouteWaitingTipOffs.php`
- `ServiceSubmissionController::index()` (`handler_staff`),
  `resources/js/Pages/ServiceFeedback/SubmissionInbox.tsx`
- Test: `tests/Feature/PublicFeedback/PublicCaseHandlingUnitTest.php`
