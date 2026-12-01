# ADR 0048: Working Days section and working hours

- Status: accepted; built
- Date: 2026-12-01
- Owner request (Amharic, 2026-12-01): work weeks, working days, working
  hours and national and religious holidays are handled in each module;
  they should be handled together, under one section named "የሥራ ቀናት"
  (Working Days). Asked whether hours are for display only or also for
  calculation, the owner answered that they enter calculation too, and
  approved the scope below ("በዚህ ወሰን ጀምር"). Lateness and overtime were
  offered as not possible in this scope and were not asked for.
- Rule choices not stated by the owner were decided here under the owner's
  standing delegation; none invents a legal period.

## Before

- The public holiday list was already one list, but its pages sat in the
  Cafeteria menu. The work weeks (ADR 0046) sat in Organization Structure.
- The week that counts Regulation 201 deadlines lived in
  `config/civil_service.php`, with no page.
- Working hours were nowhere. A day was full, half or rest; the end-of-day
  reminder went out at one configured time for everyone; reception checked
  the day of an appointment but not the time; the yearly working hours of
  workforce planning were typed by hand.

## Decisions

1. **Tabs inside System Settings, and only there.** The owner first asked
   for a section named "Working Days"; on seeing it as a menu group of its
   own, asked for it to sit inside System Settings; offered the three pages
   in the side menu as well, answered "in the settings only"; and on seeing
   them as links that left the settings page, asked that each have its own
   tab and open there like the other tabs (all 2026-12-01). So the System
   Settings page lists a "Working Days" group of three tabs: Year Calendar,
   Work Weeks and Hours, Public Holidays. Each tab is a page with its own
   controller and address, drawn inside the System Settings frame
   (`SettingsShell`): the same heading and the same list on the left, with
   the tab lit, and the page where a settings form would be. Their forms
   (add or edit a work week, assign a work week, add or edit a holiday) open
   in the same frame. `/system-settings?tab=work_weeks` (and the other two
   ids) leads to the tab's page. None of the three has a menu entry; the
   System Settings entry stays lit on them. HR officers and Organizational
   Admins assign work weeks, and the holiday keepers keep the holidays,
   without `system-settings.view`. So that they are not locked out, the
   System Settings entry shows for anyone with `work_weeks.view` or
   `public_holidays.viewAny`, and opening System Settings takes them to the
   Year Calendar; the frame then lists the Working Days tabs alone. The
   frame is given the names of the sections a person may open and whether a
   notification channel is off, never a setting value. Route names and URLs
   of the pages are unchanged (`work-weeks.*`, `cafeteria.holidays.*`).
2. **What stays with a service.** Cafeteria service days and special days,
   transport route days and a cafeteria's opening hours answer "does this
   service run today", not "is today a working day". They stay in their
   modules and keep reading the shared holiday list.
3. **Hours belong to the work week.** `work_week_schedules.hours` holds, for
   each working day, one or two periods ("HH:MM", business timezone):
   morning and afternoon, or one unbroken period. A half day has one period.
   Hours are entered for every working day of a schedule or for none.
   Periods end after they start and do not overlap. There is no separate
   hours page: the hours are part of the schedule form, which shows the
   time per day and per week as it is filled.
4. **Hours are optional and start empty.** The migration adds the column
   empty. Until someone saves a schedule with hours, nothing is calculated
   in hours for the people on it, and every consumer below behaves as it did
   before. The form offers starting values from
   `civil_service.suggested_hours` (Monday to Thursday 08:30–12:30 and
   13:30–17:30; Friday 08:30–11:30 and 13:30–17:30; a half day
   08:30–12:30), shown as unconfirmed, for the person saving to correct.
5. **Hours may be changed.** The days of a schedule in use stay locked (ADR
   0046: changing them would recount days already counted). Hours are not
   locked: what was counted from them is stored when it is counted (a leave
   request keeps its minutes and its share of the day). Every change is in
   the audit log with the old and new hours.
6. **Leave by the hour.** A leave type has a new switch, "may be taken by
   the hour", off for every type. When on, an employee may ask for some
   hours of one working day. The minutes counted are the part of the chosen
   hours that falls inside their working periods on that date (a midday
   break is not leave). The request is counted as that share of the day:
   `day weight × minutes ÷ minutes of the day`, to two decimals, never less
   than 0.01. Hours that cover the whole working day are refused (ask for
   the day). Hours and a half day cannot be combined. If no hours are
   entered for the employee's work week, the request is refused with a
   message that says so. An hourly leave is not a full day off: daily work
   still expects a report for that day.
7. **Two decimals for leave days.** A share of a day needs two decimals, so
   `leave_requests.days_counted`, `leave_request_days.portion` and
   `leave_ledger_entries.days` are widened from one decimal to two, and the
   module's rounding follows. Whole and half days read exactly as before;
   grants and balance corrections are still rounded to halves.
8. **Half-day leave** already said morning or afternoon; nothing changes
   there.
9. **Daily work.** The end-of-day reminder goes out when the employee's own
   working day ends (the end of the last period of the work week they
   follow), not at one time for all. Where a work week has no hours, the
   configured reminder time stands. The entry page and the review page show
   the time recorded beside the working time of that day, and say when it
   is more. Nothing is refused or scored on that comparison.
10. **Reception.** An appointment must fall inside the working hours of the
    desk's institution on that day, where its work week has hours. Without
    hours only the day is checked, as before.
11. **Workforce planning.** The methodology form shows the working hours of
    the current Ethiopian year as the calendar counts them (default work
    week, public holidays taken out) and offers to use the figure for
    "annual working hours". The parameter stays a number the planner
    confirms; it is not replaced silently.
12. **Statutory deadlines.** One schedule may be marked "the week that
    counts statutory deadlines". Regulation 201 working-day deadlines then
    follow its working days. With none marked they keep
    `CIVIL_SERVICE_WORK_WEEK_DAYS`. Deadlines already set are stored and do
    not change. Grievance service time and statutory deadlines stay counted
    in days: the law counts days.
13. **Year Calendar.** `/working-days` shows one institution's year (or the
    default week): every day as working, half, rest or holiday, month and
    year totals of working days and working time, and the holidays of the
    year. It follows the work week in force on each day, so a week that
    changes in the year is shown as it changes. Months follow the calendar
    the user reads dates in. `WorkingYearCalculator` is the one place these
    totals are counted; workforce planning uses the same.

## Open questions (the owner's)

1. The official civil-service working hours, Friday's midday break and
   Saturday-morning hours. The suggested values are a starting point only.
2. Which leave types, if any, may be taken by the hour, and whether the law
   allows annual leave to be reduced by hours. Built as a switch that is off.
3. Whether a request by the hour should be exempt from the days of notice
   set for leave. Built: the same notice applies.
4. Open questions 1, 2 and 4 of ADR 0046 still stand.

## Left out

- Lateness and overtime. They need a record of when each employee arrives
  and leaves every day; the platform has one for field work only. That is
  an attendance module of its own, for after the pilot.
- Night shifts and periods that cross midnight.
- Two leaves by the hour on the same day: a day that already has a leave
  request cannot take a second one.
- Cafeteria and transport calendars (decision 2).

## Security impact

No new permission. Hours and the statutory mark are saved through the
schedule form (`work_weeks.manage`). The System Settings address is no
longer refused to holders of `work_weeks.view` or `public_holidays.viewAny`:
it sends them on to the Year Calendar and renders no settings page for
them (decision 1). The Year Calendar needs
`work_weeks.view` or `public_holidays.viewAny` and lists only institutions
inside the actor's organization scope. Schedule changes, including hours,
are in the audit log.

## Operational impact

Two additive migrations: `work_week_schedules` gains `hours` and
`counts_statutory_deadlines`; leave gains `leave_types.allows_hours`, three
columns on `leave_requests`, and three decimal columns widened in place (a
table rewrite on MySQL for `leave_requests`, `leave_request_days` and
`leave_ledger_entries`; small tables during the pilot). No behaviour changes
until hours are saved on a schedule, a leave type is opened for hours, or a
schedule is marked for statutory deadlines.
