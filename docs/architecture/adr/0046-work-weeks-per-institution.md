# ADR 0046: Work weeks per institution, unit and employee

- Status: accepted; built
- Date: 2026-11-30
- Owner request (Amharic, 2026-11-29): working days differ by institution.
  Some work Monday to Friday, some Monday to Friday and Saturday half day,
  some Monday to Sunday. The owner approved the Amharic design document
  ("የተቋማት የሥራ ሳምንት አያያዝ — የንድፍ ሰነድ", Claude Docs,
  https://claude.ai/artifact/CigGM5Re9xP46TDmpvEL5o) on 2026-11-30 and
  asked for the build.
- Open questions in that document were decided here under the owner's
  standing delegation of rule choices; none invents a legal period.

## Before

- One work week for the whole platform, kept in four places: the Daily
  Activity "working days" setting (read by daily activity, leave, reception,
  My Portal and the Core `WorkingDays` contract), the Grievance "working days
  for SLA" setting, `config/civil_service.php` for Regulation 201 deadlines,
  and the cafeteria's own service days.
- A day was either working or not; a Saturday half day could not be said.

## Decisions

1. **Schedules.** `work_week_schedules` holds named weeks; each ISO weekday
   is `full`, `half` or `rest` (`App\Enums\WorkDayKind`, weights 1, 0.5, 0).
   Seeded: Monday to Friday; Monday to Friday with Saturday half day; Monday
   to Sunday. One schedule is the platform default. The migration makes the
   week saved in the Daily Activity setting the default (Monday to Friday
   when none was saved; a week the three seeds do not cover is kept as
   `platform_week`) and removes the two module settings.
2. **Assignments.** `work_week_assignments` gives a schedule to an
   institution, a unit or one employee from `effective_from`, open-ended or
   until `effective_to`. A new assignment closes the one in force the day
   before it starts; one starting on or before an existing start is refused.
   Nothing is deleted. `organization_id` on each row is the subject's
   institution, for scope checks.
3. **Resolution** (`App\Services\Calendar\WorkWeekResolver`): the employee's
   own assignment, then the employee's unit and each parent unit, then the
   institution, then the default. The employee is placed by their current
   assignment, or by the assignment of the day where the caller has it (daily
   activity). Religious and national holidays are never working days in any
   schedule (owner, 2026-11-30): they come only from the shared
   `PublicHolidayCalendar` (fixed, Ethiopian-calendar and computed ones, ADR
   0044) and weigh 0, whether they fall on a full or a half day. No module
   keeps holidays of its own. The resolver caches per request or job (container `scoped`).
4. **Core contract.** `App\Backbone\Contracts\EmployeeWorkWeek::dayWeight()`
   (1, 0.5, 0) for modules that hold only an employee id. The existing
   `WorkingDays` contract keeps answering for the platform default week.
5. **Leave** counts a working-day leave type by the employee's own week: a
   full day 1, a half working day 0.5. A half-day leave counts
   `min(0.5, day)`; on a half working day it is a full day off
   (`is_full_day`). Calendar-day types are unchanged.
6. **Daily activity** asks for a report on every full or half working day of
   the employee's week (the half day too). Reminders skip only days on which
   no schedule in use works; each employee's day is decided per employee.
7. **Reception** appointments are refused on days the desk's institution does
   not work.
8. **Statutory deadlines** (Regulation 201) keep one official civil-service
   week (`config/civil_service.php`), equal for every employee; a half day
   counts as a working day there because the office is open.
9. **Grievance service time** counts the working days of the platform default
   week (half days as working days). Counting by the handling institution's
   own week is open question 4 below.
10. **Days of a schedule in use are fixed** (it has an assignment or is the
    default): changing them would recount days already counted. To change a
    week, add a schedule and assign it from a date. The default can move to
    another active schedule; it cannot be switched off or taken out of use.
11. **Permissions.** `work_weeks.view`, `work_weeks.assign` (Organizational
    Admin, HR Officer; scope-checked by institution) and `work_weeks.manage`
    (the city-wide list; Structure Catalog Manager). Page: Organization
    Structure → Work Weeks (`/work-weeks`).

## Open questions (from the design document, still the owner's)

1. Is a Saturday-morning annual leave day counted as half a day under the
   law? Built as half (decision 5); a legal expert must confirm.
2. Is the official civil-service week Monday to Friday, or does it include
   Saturday? `CIVIL_SERVICE_WORK_WEEK_DAYS` stays 1–5 until confirmed.
3. The hours of a Saturday half day (they would set the daily-activity
   deadline on that day; today the one module deadline applies).
4. Should grievance service time follow the handling institution's week?
5. Should only HR of the institution assign, or only the system
   administrators? Built: HR and Organizational Admin within scope.
6. Which pilot institutions work Saturday or seven days, so their weeks can
   be assigned before go-live.

## Left out

- Shift rosters that change week by week, night shifts and overtime.
- The cafeteria still keeps its own service days; a new cafeteria programme
  does not yet start from the institution's week.
- Employees are placed by their current assignment for leave; a leave
  period that spans a transfer counts by the institution they are in when
  they ask.

## Security impact

Assignments are checked against the actor's organization scope on create,
end and the unit/employee look-up. Every schedule and assignment change is
in the audit log (`work_week_*` events).

## Operational impact

One additive migration (two tables, seeds, permissions granted to existing
roles, two settings rows removed). No change in behaviour until a schedule
is assigned, except that the grievance service-time week is now the
platform default week (it was a separate setting with the same default).
