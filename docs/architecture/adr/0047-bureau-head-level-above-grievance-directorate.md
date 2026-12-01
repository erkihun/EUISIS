# ADR 0047: The Bureau Head is a level above the Grievance Directorate, and the court is reached from it

- Status: accepted; built
- Date: 2026-12-01
- Deciders: product owner (the rule), engineering (design; the details below
  were decided under the owner's standing delegation of rule choices)

## Context

The owner asked (2026-12-01) whether Regulation 201/2018 gives a grievance a way
up to the Bureau Head ("ቅሬታ ወደ ቢሮ ሀላፊ የሚያድግበት መንገድ የለውም?"). It does: the
committee reports to the head of the institution (Arts. 30(1), 34(3)), the head
or a delegate decides within ten working days (Art. 35(1)), and the appeal to
the Administrative Court follows the head's decision (Arts. 36, 38(1)).
Art. 2(8) defines the head as the person who leads the government institution.

The system's ladder (ADR 0029, ADR 0030) was committee → team → the one
Grievance Directorate → court. The head of the institution approved committee
recommendations through an approval rule, but was not a level a case could be
sent to, and the last decision inside the system was the directorate's. Asked
whether the Bureau Head should be a level of its own, the owner answered
"አዎ፣ ይግባ" (yes, add it).

## Decision

1. **A third kind of designation: `bureau_head`.** The Bureau Head level has its
   own page, Grievance Management → Bureau Head (`grievances.bureau-head.index`).
   It reuses the ADR 0029 designation: nothing is created in the organization
   structure, the Bureau Head is named as its `head` with a signature, and
   experts who prepare the file may be named beside them. No migration: `kind`
   and `source_unit_kind` are strings.
1a. **Chosen by institution and person, not by work unit** (owner correction,
   2026-12-01: "an institution has one Bureau Head, so do not ask for the work
   unit"). The form asks for the institution, then the employee. The
   designation row still needs a work unit to hang on, because a stage's handler
   is a unit; the system takes the institution's top work unit (else any free
   one) and never shows it: the level is displayed as "Bureau Head" of its
   institution on the page, in routes and on case stages. Membership is by
   institution: the Bureau Head, and any expert named beside them, only needs a
   current assignment in that institution, whichever unit it is in.
1b. **No appointment letter for unit members** (owner correction, 2026-12-01).
   The appointment-letter number is asked for committee members only. Team,
   directorate and Bureau Head members hold their posts in the institution's
   regular structure, so their forms no longer ask for it. Numbers recorded
   earlier are kept.
1c. **Terms are not ended by hand** (owner correction, 2026-12-01: "they are staff
   of the institution's structure; as long as they are in this institution and
   have not moved from that work unit or job position, their service does not
   end"). The "End term" action, its dialog and its route are gone for Team,
   Directorate and Bureau Head members (committee members keep theirs). A term
   records the job position held when the member is named
   (`grievance_handler_unit_members.position_id`) and closes by itself, with the
   reason, once the employee has left the work unit (the institution, for the
   Bureau Head level), that job position, or the service:
   `transferred_organization`, `transferred_unit`, `changed_position`,
   `left_service`. From that moment they handle none of the unit's cases; the
   record is closed when the unit page opens, before the next member is named,
   and by a daily scheduled sweep (`GrievanceHandlerUnitService::endTermsOfThoseWhoLeft`).
   Terms named before this change hold no position and are followed by work
   unit only. A member named by mistake is corrected through "Edit", whose
   optional end date remains.
2. **One in the system, in the directorate's bureau.** At most one active
   `bureau_head` designation exists, and it and the Grievance Directorate must
   belong to the same institution. The check runs both ways, whichever is
   designated first.
3. **The ladder becomes** committee → team → Grievance Directorate → Bureau
   Head → Administrative Court. Moves still follow configured, approved routes;
   the route form and filter offer "Bureau Head" as a handler beside Team and
   Directorate.
4. **The court is reached from the last level.** ADR 0030's rule is kept but its
   subject changes: the last level inside the system is the Bureau Head once
   that level is designated, and the Grievance Directorate until then
   (`GrievanceHandlerRegistry::isCourtGateway()`). From that moment:
   - a route to an external authority must start from the Bureau Head, and a
     stage at the court is refused from anywhere else, so a directorate → court
     route written earlier cannot bypass the Bureau Head;
   - only the Bureau Head's decision opens the Art. 38(1) 30-day window and
     prints the Administrative Court notice; a directorate decision letter
     tells the employee to appeal in My Portal to the next level;
   - when the Bureau Head's stage is past its due date with no issued
     decision, the employee may appeal from My Portal straight to the court
     (the ADR 0030 overdue path, moved up one level).
5. **Only the named Bureau Head handles that level.** The office of a Bureau
   Head usually holds other staff. Unlike a team or directorate, this kind never
   falls back to "anyone HR placed in the unit": with nobody named it has no
   staff, and no case can be sent to it (`bureau_head_not_named`).
6. **Readiness.** The setup checklist reports a missing Bureau Head level (the
   office designated and the Bureau Head named) as a system-wide item.

## Consequences

- Nothing changes for an installation until the Bureau Head level is
  designated; ADR 0030 keeps applying as written.
- After designating it, administrators must add two routes: Grievance
  Directorate → Bureau Head (employee appeal and/or timeout escalation) and
  Bureau Head → Administrative Court (employee appeal). Until the second exists
  the court path from My Portal is closed, as it is today without a directorate
  route.
- A decision the directorate issued before the designation already told the
  employee about the court and recorded the 30-day window. That record is kept;
  an appeal filed in the system afterwards goes to the Bureau Head when the
  route exists. The system does not stop the employee from going to the court
  outside it.

## Legal note (recorded, not resolved here)

Regulation 201/2018 names one deciding authority, the head of the institution
where the grievance arose, and no Team or Directorate. Under this ladder the
head who gives the last decision is the head of the bureau that holds the
Grievance Directorate, which for most complainants is not their own
institution. Whether that satisfies Arts. 35 and 36, and whether "institution"
covers a woreda or sub-city office under Proclamation 87/2017, are questions for
the owner's legal adviser, as already noted in ADR 0030.

## Tests

`tests/Feature/Grievances/GrievanceCourtGatewayTest.php` (the four Bureau Head
cases at the end).
