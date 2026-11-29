# ADR 0044: A holiday calendar that serves for many years

- Status: accepted; built
- Date: 2026-11-29
- Owner request (Amharic, 2026-11-29): the calendar the system uses must
  serve for many years, including Ethiopian religious holidays, national
  holidays and others.
- Decisions below were taken under the owner's standing delegation of rule
  choices (2026-10-25), integrity first.

## Before

- The shared list (`public_holidays`) repeated fixed holidays every year
  ("gregorian" or "ethiopian" month/day), but Siklet, Fasika, Eid al-Fitr,
  Eid al-Adha and Mawlid had to be typed in by hand for each year.
- Genna was stored as "Tahsas 29 every year", one day late in the year after
  an Ethiopian leap year (it was 7 January 2024, Tahsas 28).
- The cafeteria read only the stored dates, so a recurring holiday counted
  only in the year it was entered.
- The Public Holidays page listed entries by their stored date, so a future
  year looked empty.

## Decisions

1. **Computed holidays.** A third recurrence type, `computed`, with a
   `recurrence_rule` (`genna`, `siklet`, `fasika`, `eid_al_fitr`,
   `eid_al_adha`, `mawlid`). `App\Services\Calendar\MovableHolidays` works
   out the date for any year without extensions or a database.
2. **Christian holidays follow the Julian reckoning of the Ethiopian Orthodox
   Church.** Genna is the Julian 25 December (7 January until 2100, 8 January
   from 2101). Fasika is Julian Easter; Siklet is two days earlier. Timket
   stays on Tir 11 (an Ethiopian date), which matches practice, including
   20 January 2024.
3. **Muslim holidays are estimates from the Umm al-Qura calendar.** The table
   in `app/Services/Calendar/data/umm-al-qura.php` (Hijri 1400–1560, about
   1980–2136) was generated from ICU and is shipped as data, so the server
   needs no intl extension. It matched every announced Ethiopian date we
   checked for 2019–2025; the arithmetic Hijri calendar, used only outside
   the table, was often a day late.
4. **The announced date wins.** The actual Eid and Mawlid days follow the moon
   sighting announced each year. Staff enter that date as a one-off holiday
   and choose "Announced date of a movable holiday"; it replaces the
   estimate within seven days of it. The list marks unconfirmed dates as
   estimated.
5. **One calendar for every module.** The cafeteria now reads
   `PublicHolidayCalendar` like Daily Activity, statutory deadlines, the
   grievance clock, transport, reporting and leave. Lookups are cached per
   calendar year.
6. **The Public Holidays page shows a year as it is**: every holiday that
   falls in the chosen year, with how it repeats. Computed entries have no
   date to edit; their names, notes and on/off can still be changed.
7. **Rollout.** Migration `2026_11_29_130000` adds the column and, on an
   installation that already has the national list, moves Genna to its rule
   and adds the movable holidays (the seeder is idempotent). A computed
   entry stores an occurrence in 2000 as its reference date so it never
   clashes with a date staff enter (dates are unique).

## Not decided here

- Observances that are not days off (for example Yekatit 12, Nations,
  Nationalities and Peoples' Day, Buhe) and regional holidays (for example
  Irreecha, Fichee Chambalaalla) are not added: the list today means "a day
  off for everyone", and a region filter is not wired into the working-day
  calculations. Staff can still add any one-off or recurring holiday.
- Whether a holiday that falls on a Sunday moves to Monday: Ethiopian
  practice does not move them, so nothing moves.
