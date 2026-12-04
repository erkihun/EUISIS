# Pay

Pay and benefits (ደመወዝና ጥቅማጥቅም): the salary scale and its versions, each
employee's pay lines and allowances, the pension and tax rates, and the monthly
figure they give ([ADR 0054](../../docs/architecture/adr/0054-pay-module.md)).
One module owns all of it; nothing else stores pay.

Feature flag: `FEATURE_PAY` (`config/features.php`, on by default). Off: every
`pay.*` and `employee.pay.*` route answers 404 and the menu entries are hidden.

## What it does

| Who | Where | What |
| --- | --- | --- |
| Employee | My Portal > My pay | own basic salary, allowances, monthly figure and history |
| HR officer | Pay and benefits > Employees' pay | the register of the institution; one employee's lines and allowances; open a new line or allowance, end an allowance |
| Head of institution | Pay and benefits > Employees' pay, Pay reports | read the pay of the institution's employees, totals |
| Reports reader | Pay and benefits > Pay reports | totals per institution, never a person |
| Policy administrator | Pay and benefits > Salary scale, Pay settings | versions of the scale and their steps; pension and tax rates; allowance types |

Nobody records their own pay. An HR officer works inside their organization
scope; City Admin is withheld the individual figures (ADR 0054, decision 8).

## Rules the code enforces

- A pay line has dates. Opening a new line closes the line in force the day
  before; a line that starts on or after an existing one is refused (correct
  that line instead). A line may start in the future.
- A line opened from a scale step carries the step's figure; the step must
  belong to the scale in force. Without a step the basic salary is typed.
- One figure per allowance type at a time: a new line of the same type closes
  the previous one the day before.
- A scale's steps are fixed once a pay line used them; a change of scale is a
  new scale. Putting a scale in force retires the one before it the day before.
- The monthly figure is an estimate: gross = basic + allowances; pension base
  = basic + pensionable allowances; taxable = basic + taxable allowances; tax
  from the brackets; net = gross − employee pension − tax. With no rates
  entered only the gross is shown.
- No legal figure is seeded: the scale, the rates and the allowance amounts
  come from the owner.

## Contract

`Modules\Pay\Contracts\EmployeePayLookup::basicSalaryOn(employeeId, date)`
answers a `PayFigure` (basic salary, grade, step, paying institution,
currency, period) or null.

## Where things live

| Thing | Place |
| --- | --- |
| Tables | `pay_scales`, `pay_scale_steps`, `pay_allowance_types`, `employee_pay_records`, `employee_allowances`, `pay_settings` (module migrations) |
| Permissions | `database/seeders/data/pay-permissions.php`, sets in `Contracts/Data/PayRoles.php` |
| Pages | `resources/js/modules/pay/pages/*` (Employees, Employee, Scales, Settings, Reports, MyPay) |
| Translations | `resources/js/modules/pay/i18n/{en,am}.ts` (key `pay`), `Lang/{en,am}/messages.php` (`pay::messages`) |
| Audit | `AuditEventType::Pay*` |
| Tests | `tests/Feature/Pay/PayModuleTest.php` |

## Phase 2 (named in the ADR, not built)

Pay periods and the monthly run per institution (closed, sealed, one line per
employee); the exporter contract with CSV first and the IBEX/IFMIS adapter
after; inbound pay events (a discipline fine, unpaid leave days, a step
increment, a secondment's payer); payslips if the owner wants them here.
