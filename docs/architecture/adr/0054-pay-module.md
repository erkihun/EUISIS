# ADR 0054: Pay and benefits module (ደመወዝና ጥቅማጥቅም)

- Status: accepted; phase 1 built (Modules/Pay/README.md)
- Date: 2026-12-04
- Owner request: while designing secondment (ትውስት), the owner asked to add
  first "a module that manages salary and benefits". Decisions the owner gave
  the same day: the institutions compute their own payroll; a future
  integration with IBEX/IFMIS must be assumed; the scale is the city
  administration's current salary scale.
- Pilot scope freeze (2026-11-04): overridden for this module by that order,
  as for ADR 0037, 0039 and 0040.

## Context

The system held no pay. Positions carry a grade (`positions.grade_level`,
the names in `grade_levels`), transfer announcements print a salary range, and
the work-experience certificate takes the salary as typed per line
(ADR 0040). Secondment needs to say who pays an employee; discipline needs a
place for a salary fine; leave without pay, step increments and promotions
have nowhere to land. The Entitlements module is card services (cafeteria,
transport), not pay, so its name stays out of this.

## Decisions

1. **One module, `Modules/Pay`.** Feature flag `pay` (`FEATURE_PAY`, on by
   default), route prefixes `pay.` and `employee.pay.`, permissions `pay.*`,
   i18n key `pay`, pages `modules/pay/*`, translations namespace
   `pay::messages`. It owns every table below; nothing else stores pay.

2. **It is the HR-side pay record and the monthly computation, not the
   payment.** The module says what each employee is owed and why: scale, grade
   and step, basic salary, allowances, deductions by the rates in force. Paying
   (bank files, payslips, treasury accounting) stays outside. Because the
   institutions compute payroll themselves, phase 2 adds a monthly pay run
   per institution (a closed, sealed period with one line per employee) and an
   exporter contract with a CSV implementation first; the IBEX/IFMIS adapter
   implements the same contract when the interface is known. Phase 1 (this
   build) therefore keeps stable codes on everything an exporter will need:
   employee number, institution, allowance type codes, effective dates.

3. **The salary scale is city-wide data, versioned.** `pay_scales` (name,
   legal reference, effective from/to, status draft → active → retired,
   confirmed flag, notes) and `pay_scale_steps` (grade, step number, basic
   salary). The grade is the grade name used on positions. A change of scale
   is a new scale, never an edit of figures already used by a pay line. The
   figures of the current city scale come from the owner; nothing is seeded.
   A scale is not typed step by step: it follows a formula (owner, 2026-12-04),
   so the steps are built by `ScaleGenerator` from a starting salary, the
   increase from one step to the next (a percentage of the step before, or a
   fixed amount), the start of each grade relative to the grade before it (a
   percentage, an amount, or "step N of the grade before"), the number of
   grades and steps, and a rounding unit. Grades are named from the grade
   registry, lowest first. Every figure is rounded as it is produced, so the
   table is a chain of rounded figures like a published scale. The formula is
   stored on the scale (`pay_scales.formula`) and shown with it; the built rows
   can still be corrected by hand before they are saved. The published 2018
   scale (22 grades: a starting salary, steps 1–9 and a ceiling; each grade
   starting at step 3 of the one before; a second chain from grade VIII) is
   the default shape of the generator, and a formula may have segments that
   restart from a new base. That table's step increases are not constant
   (about 2% falling to 1.7% in grades I–VII, 3% falling to 2.4% in
   VIII–XXII), so a published table is entered as data: `ScaleTableParser`
   reads it pasted as text into the same editor, and such a scale carries no
   formula.

4. **An employee's pay is a line with dates** (`employee_pay_records`): the
   paying institution, the assignment it belongs to, the scale step or a free
   grade/step/basic when no scale covers it, effective from/to, a reason
   (hire, promotion, step increment, demotion, scale change, correction,
   secondment, other), notes, who recorded it. Opening a new line closes the
   one before it the day before; a line may start in the future. The line that
   covers today is the current pay. When a scale step is chosen the basic
   salary is the step's figure and cannot be typed.

5. **Allowances are typed data.** `pay_allowance_types` (code, names,
   fixed amount or percent of basic, default figure, taxable, pensionable,
   active, order) and `employee_allowances` (employee, institution, type,
   amount or percent, effective from/to, notes). A handful of common types
   are seeded with no figures (housing, transport, position, hardship,
   telephone, representation); the institutions set the figures.

6. **Rates are settings, not code** (`pay_settings`, key → JSON): the
   employee and employer pension contribution percentages and the income-tax
   brackets (from, to, rate, deduction). They start empty. Until they are
   entered the monthly figure is shown as gross only, with a notice that the
   rates are not set. The module never invents a legal figure.

7. **The monthly figure is an estimate until the pay run exists.**
   `MonthlyPayCalculator`: gross = basic + allowances (percent types on
   basic); pension base = basic + pensionable allowances; taxable = basic +
   taxable allowances; tax by the brackets; net = gross − employee pension −
   tax. Shown on the employee's pay page and on My pay, labelled as an
   estimate.

8. **Permissions, with pay treated as the most sensitive data in the
   system.** `pay.view_own` (employee: own pay only), `pay.view_org` (read
   the pay of the employees in one's organization scope), `pay.manage`
   (record pay lines and allowances in scope), `pay.settings.manage` (scale,
   allowance types, rates), `pay.reports.view` (aggregates per institution,
   never a person). Default roles: the employee role gets `view_own`; HR
   officers get `view_org`, `manage` and `reports.view`; organizational
   administrators (the head of the institution signs the payroll) get
   `view_org` and `reports.view`; the policy-administration role that holds
   `leave.settings.manage` gets `pay.settings.manage`. City Admin is withheld
   `pay.view_org` and `pay.manage`: an individual's pay is read and written
   by their own institution. Scope fails closed (ADR 0003). Every change is
   audited (`pay.*` audit events).

9. **Contract for other modules.** `Modules\Pay\Contracts\EmployeePayLookup`
   answers the basic salary, grade and step of an employee on a date. Work
   experience can print it instead of a typed figure; secondment and transfer
   will read it. Phase 2 adds the inbound side: `PayEventRecorder` for a
   discipline fine, unpaid leave days and a step increment.

10. **Secondment is prepared, not built.** The payer institution on a pay
    line is a field of its own, so a seconded employee's line can name the
    host as payer (reason `secondment`) while the position stays at home,
    as the owner's secondment rules require.

11. **The pay line is the employee's recorded grade** (owner, 2026-12-04:
    "ደሞዝ ሲነካ የሠራተኛው ደረጃ ይቀየራል"). Employees carry no grade column; the
    position's `grade_level` is the seat's grade. Wherever the system shows
    an employee's grade (self-service profile, My Portal, the ID card),
    `App\Services\Employees\EmployeeGradeResolver` answers from the pay
    line in force today through `EmployeePayLookup` (grade and step), and
    falls back to the position's grade while no line covers the day or the
    module is off. The pay-line form starts from the position's grade and
    says so when a different grade is chosen. The position's own grade is
    never written by Pay: a seat's grade is the structure's decision, and
    other holders of the seat are not touched.

## Consequences

- HR records pay once, with dates and reasons, and the rest of the system
  reads it. The certificate, the secondment, the fine and the step increment
  stop asking for the figure to be typed.
- Pay pages show real figures only inside the officer's scope, never to City
  Admin, never on the Situation Room (aggregates only, through
  `pay.reports.view`).
- Phase 2 is named here so it is not improvised: pay periods and the run,
  the exporter contract (CSV, then IBEX/IFMIS), inbound pay events, payslips
  if the owner wants them in the system.

## Owner's open points

- The figures of the city administration's current scale, and its legal
  reference and effective date.
- The pension percentages and the income-tax brackets in force.
- Whether a payslip should exist in the system or stay with finance.
