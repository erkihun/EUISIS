# ADR 0064: Performance module aligned with Plan and Development Bureau Directive 177/2017

- Status: accepted; built (2026-12-08)
- Date: 2026-12-08
- Owner request (Amharic, 2026-12-08): first, check the directives of the Addis
  Ababa City Administration Plan and Development Bureau and say what in the
  performance module is right and what must be fixed; then: "fix it fully
  according to the directive; the UI must be clear and simple for the user;
  any formula in the directive is managed in Settings."
- Source: Directive No. 177/2017, "Socio-Economic Development Plan Preparation,
  Implementation, Monitoring, Evaluation and Assessment". The official English
  text was read in full. The Amharic PDF uses a legacy font and could be read
  only in part; the 15% / 85% split and the Ginbot 15 and Tir 10 to 15 dates
  were confirmed in it. Everything else rests on the English text.
- Decisions below were mine (owner decisions delegated); each can be changed
  by the owner.

## What the directive asks and what was built

| Directive | Rule | In the system |
|---|---|---|
| Art. 9(6), 36(2)-(3) | Goals weigh 15% institutional work and 85% sector work | Each main strategy is marked "sector work" or "institutional work". A kind cannot take more than its share when saved, and the plan is ready for approval only when the two totals equal the shares exactly |
| Art. 10(2) | A revised plan does not lower the year's targets | A target amendment that lowers the target is refused (lower follows the KPI's direction) |
| Art. 11 | Long-term (10 years) and medium-term (5 years) plans; the year's plan comes from the medium-term plan | New page "Long and Medium-Term Plans": register both, link a medium-term plan to its long-term plan, and record which medium-term plan a cycle's plan comes from |
| Art. 19 | 12 monthly, 3 quarterly and the annual report, each on set days | New page "Institution Plan Reports": the year's schedule is worked out from the Ethiopian calendar and the settings; the institution hands each report in on a plain form |
| Art. 35(6) | A late report loses 1 point a day; after 3 days it counts as not submitted | Days late and points lost are fixed when the report is received; after the accepted days it is refused |
| Art. 36(4) | Field verification is 40% of the sector result | The assessor enters the field result (0 to 100); it is mixed with the reported result at the set share |
| Art. 36(8)-(9) | Institutions are assessed for the half year and for the year | New page "Institution Assessment" with the two periods |
| Art. 36(10)(d) | Directors, coordinators and team leaders: 80% the result of the unit, 20% other criteria | The head of a unit (position marked "unit head") is scored on the published plan of that unit at 80 / 20 |
| Art. 37 | Levels: 95 and above, 85 to 94.99, 65 to 84.99, 50 to 64.99, below 50 | A rating scale "Institution levels (Directive 177)" with these bands, editable in Performance Settings |
| Art. 38 | Results are confidential until disclosed | An institution sees its assessment only after it is released |
| Art. 39 | The first three are recognized | Place among final assessments; the top N are marked |
| Art. 40 | Complaint in writing, decided in 3 days by people who took no part | Complaint on a released result, with the last day for the decision; the assessor cannot decide it; an accepted complaint reopens the assessment |
| Art. 41 | A result based on false information is cancelled | Cancel with a reason on record; the institution can then be assessed again |

## The formula

```
sector result     = reported sector score × (100 − field share) ÷ 100 + field score × field share ÷ 100
before deduction  = sector result × sector weight ÷ 100 + institutional score × institutional weight ÷ 100
final score       = before deduction − points lost on late and missing reports   (never below 0)
level             = the band of the "Institution levels" scale that holds the final score
```

The reported sector and institutional scores come from the organization's
published plan: the score of each objective is grouped by the kind of the
main strategy its goal was registered under. The assessment keeps the whole
trace, and the page shows it as numbered steps with the result of each.

## Everything that is a number is a setting

System Settings → Performance (also on the Performance Settings page):

| Setting | Default | Article |
|---|---|---|
| Enforce the goal weight split | on | 36(2)-(3) |
| Institutional work weight % | 15 | 36(2) |
| Field verification share % | 40 | 36(4) |
| Points lost per day late | 1 | 35(6) |
| Days a late report is still accepted | 3 | 35(6) |
| Points lost for a report not handed in | 3 | see below |
| Monthly report: first and last day of the month | 25, 28 | 19 |
| Quarterly report: first and last day | 27, 30 | 19 |
| Annual report: day of Sene | 22 | 19 |
| Score leaders on their unit | on | 36(10)(d) |
| Unit result weight for leaders % | 80 | 36(10)(d) |
| Score the head of the institution on the institution plan | on | 36(10)(a) |
| A revision cannot lower a target | on | 10(2) |
| Days to decide a complaint | 3 | 40 |
| Institutions recognized | 3 | 39 |
| Work unit monthly report: first and last day of the month | 20, 23 | second part, below |

The level bands are rows of the rating scale and are edited on the same page.

## Decisions that are mine

1. **The kind lives on the main strategy.** One choice by the planner covers
   every strategy, goal and objective under it. Goals that were not registered
   through main strategies (older plans) are treated as sector work and the
   split is not enforced on them.
2. **A report that never came loses 3 points.** The directive says only that a
   report more than three days late "is considered not submitted". The figure
   equals three days of lateness and is a setting.
3. **A plan with no institutional work gives its whole weight to the sector
   result**, so an older plan is not marked down for a part it never had.
4. **No score is made up.** Without reported results, or without the field
   result while its share is above zero, the assessment has no score and cannot
   be finalized.
5. **A cycle still in draft expects no report.** Nothing is late or missed
   before the year is opened.
6. **A medium-term plan may be registered without a long-term plan.** Where the
   long-term plan is the city's and not the institution's own, forcing a parent
   would block the page. When a parent is chosen, the years must lie inside it.
7. **New role "Performance Institution Assessor"** for the Bureau's staff
   (assess, release, decide complaints). The institution's own planning officer
   and organizational admin get: view and hand in reports, view the released
   assessment, complain. Six permissions `institution_performance.*`.
8. **Leaders fall back to their own items** when their unit has no published
   plan or nothing has been reported on it.

## Second part: work units inside the institution (owner: "yes, build it", 2026-12-08)

The owner asked whether this covers what the work units of an institution do.
Directive 177 assesses institutions; for work units it gives only the leader
rule (Art. 36(10)(d)). A results-oriented performance document found in the
same search (its number and whether it is in force were not confirmed) asks
for monitoring every week at directorate level, every month by the head of the
institution over all directorates, and every quarter for the institution.

Built: page "Work Unit Monthly Reports" (`performance.unit-reports.*`,
table `performance_unit_reports`, `UnitReportService`).

- Each work unit hands in one report a month on a plain form (achieved,
  problems, what was done about them), between two days of the Ethiopian month
  that sit before the institution's own report days. Both days are settings.
- The head of the institution sees every unit of a month side by side: the
  unit's plan result so far, whether it reported, how late, and the decision.
  The head accepts a report or sends it back with the reason; a report sent
  back is corrected and handed in again on the same record.
- **Decided:** nothing is deducted from a late unit report. It is received and
  marked late. The directive's deductions are the Bureau's rule for
  institutions, not a rule inside an institution.
- **Decided:** the units expected to report are those with their own plan in
  the cycle. Before any unit plan exists, the page lists every active unit
  below the top one, so it can be used from the first month.
- **Decided:** a person hands in only for the unit they are assigned to
  (`institution_performance.submit_unit_report`, given to Performance Manager);
  the institution's planning officer may enter any unit's report. Review needs
  `institution_performance.review_unit_reports` (Performance Officer and
  Organizational Admin), and nobody reviews a report they handed in.
- **Decided:** weekly and daily reviews are not recorded in the system. They
  are meetings; forcing an entry for each would cost users more than it gives.

## Third part: the head of the institution and the quarterly review (owner: "build what was left", 2026-12-08)

**Head of the institution (Art. 36(10)(a)).** The directive gives the head
"the sum of the results of the sectors" they are responsible for, measured
against the annual plan. In the system that sum already exists: the
institution's published plan rolls up what its sectors achieved. So the head's
results score is the result of the institution plan (`results_source`
`INSTITUTION_PLAN` in the score trace), at the same leader weights (80 / 20).

- **Decided:** the head of the institution is the holder of a "unit head"
  position that sits in no unit, or the head of the one unit at the top of the
  institution's structure. Where the top level holds several units, none of
  their heads is treated as the head of the institution.
- **Decided:** when the institution has no published plan the head falls back
  to the plan of their own unit, and then to their own items, as before.
- Setting `head_score_from_institution` (on by default) switches the rule off.
- Art. 36(10)(b) (heads and deputies of a sector) needs nothing new: the head
  of a sector unit is already scored on that unit's plan. Art. 36(10)(c)
  (council standing committees) is outside this system.

**Quarterly review.** Page "Quarterly Review" (`performance.quarterly-reviews.*`,
table `performance_quarterly_reviews`, `QuarterlyReviewService`). The four
quarters of the budget year are worked out from the Ethiopian calendar
(Hamle to Meskerem, Tikimt to Tahsas, Tir to Megabit, Miyazya to Sene).

- One record per institution and quarter: the day the review was held, how
  many management members and staff took part, what went well, the gaps
  found, and the decisions for the next quarter. It can be corrected while the
  cycle is open.
- The form shows the figures the meeting looks at: the result of the
  institution plan at the end of the quarter and, for each of its three
  months, how many work units reported, were accepted and were late.
- **Decided:** the system records the review, it does not run it. No score
  comes from it and nothing is deducted when it is missing; a quarter that
  ended without a record is only marked "review not recorded".
- **Decided:** the review date must fall inside or after the quarter and not
  in the future. Recording needs `institution_performance.record_quarterly_review`
  (Performance Officer, Organizational Admin); anyone who sees the
  institution's reports can read it.

## Not built, and why

- Art. 36(7) (a change "from 100% to 70%"): the English sentence is unclear
  and the Amharic could not be read. Left out until the owner explains it.
- Employee appraisal belongs to the PSHRD Bureau's own rules (Art. 35(2)), so
  the employee score, apart from the leader rule above, is unchanged.
- Dates for sending assessment results (Tir and Hamle 20 to 30) are shown by
  nobody: the release is a button, not a deadline.

## Consequences

- Existing main strategies became "sector work" (the default). An organization
  that uses main strategies must mark its institutional ones and bring the two
  totals to 85 / 15 before its next plan can be approved; turning the first
  setting off removes the rule.
- Tables: `performance_strategic_plans`, `performance_annual_plan_sources`,
  `performance_institution_reports`, `performance_institution_assessments`,
  `performance_assessment_complaints`, `performance_unit_reports`,
  `performance_quarterly_reviews`; column `performance_main_strategies.category`.
- Tests: `tests/Feature/Performance/Directive177Test.php`,
  `tests/Feature/Performance/UnitReportTest.php`.
