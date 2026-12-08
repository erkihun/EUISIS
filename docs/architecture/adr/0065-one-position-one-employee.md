# ADR 0065: One position, one employee

- Status: accepted
- Date: 2026-12-08
- Decided by: the system owner, in the working session of 2026-12-08

## Context

A position record carries a position code. The approved record of a position
("approved positions" page) has a number of seats. Until now the placement rule
(risk register CON-5) read that number as "this many people may hold this one
position": a record approved for three seats let three employees share one
position code.

The owner's meaning is different. Three posts with the same title in one team
are three positions, each with its own position code. A number of three on an
approval means "create three such positions", never "three people on one code".

This matters outside placement. A position plan belongs to a position, and the
holder's agreement inherits its targets. Three people on one position would all
inherit the same target of one plan.

## Decision

1. **A position holds one employee.** `PositionCapacityService::capacity()` is
   one for every position, whatever number an approved record carries. This
   replaces the seat count of CON-5.
2. **Seats become positions.** When a record is approved for N seats, or seats
   are added to an approved record, `PositionSeatSplitter` keeps the approved
   position with one seat and creates N - 1 positions with the same
   organization, unit, occupation, titles, grade and dates. Each gets its own
   position code from the code rule and its own approved record of one seat,
   and is locked for assignment like any approved vacant position (ADR 0055).
   A sibling is never a second head of unit.
3. **Manpower plan lines follow the same rule.** A line with an approved
   headcount of N is implemented as N positions. The first keeps the code
   `<plan reference>-<sequence>`; the others add `-2`, `-3` and so on. The line
   stays linked to the first position.

## Consequences

- Counts of approved seats per position are now one. Reports that sum seats
  over positions give the same totals as before, because every seat is a
  position.
- Public services linked to the approved position are not copied to the
  positions created from it. They are linked per position where needed.
- An approved record that still carries more than one seat from before this
  decision opens one seat only. The local production-like database had none
  (50 approved records, all with one seat) on the day of the decision.

## Sharing an objective among the positions

With one plan per position, the work of a team has to be divided among its
positions. The owner's rule (2026-12-08): the level above states a share in
percent, and the level below takes its share as its own 100.

- A directorate gives a team 30% of a piece of work. In the team's plan that
  work is weighed out of 100 with the team's other work. The team hands it to
  three positions as 30, 30 and 40; each position again weighs it out of 100 in
  its own plan.
- The share is recorded on the cascade (`performance_cascades.contribution_weight`).
  The cascade form suggests an equal part among the plans under the parent, or
  what is left when earlier plans took more.
- A target that adds up (KPI aggregated by SUM) is divided by the share: 30
  repairs become 9, 9 and 12. Its baseline, minimum, stretch and period targets
  are reduced in the same proportion.
- A rate, an average or a quality level is not divided: 90% satisfaction is 90%
  for every position.
- The team's value of a rate is weighed by the work actually done when the KPI
  records it (owner, same day): 95 of 100, 54 of 60 and 32 of 40 satisfied
  give 181 / 200 = 90.5%, whoever was planned to serve how many. This is the
  existing RATIO_FROM_TOTALS and WEIGHTED_AVERAGE aggregation and is left as
  it was. Only a plain AVERAGE, which has no volume, is weighed by the planned
  shares: (80 x 30 + 90 x 30 + 100 x 40) / 100 = 91.
- A count is added up as it is, whatever the shares.
- When the shares of an objective do not add up to 100, the parent plan shows a
  note. It does not block submission: child plans are written one after another.
- The same applies at every level of cascading, not only from a team to positions.
- Cascades recorded before this decision carry no share. Their averages are
  combined as before, without weights.
