# ADR 0061: Transfer announcement notices by occupation and grade

- Status: accepted (2026-12-06)
- Decided by: the owner (rule: «የዝውውር ማስታወቂያ ሲወጣ ከሠራተኛው የሥራ መደብ ሙያ እና ደረጃ ጋር ተመሳሳይ ከሆነ ለሠራተኛው ማሳወቂያ ላክ»); details below decided by the team (owner decisions delegated)
- Related: Transfer module, `NotifyEligibleTransferAudience` (risk register SCL-8)

## Context

When a transfer announcement was published, a queued job told every
employee who passed the transfer eligibility rules. Occupation and grade only
counted when the transfer settings "same position" and "same grade" were on,
so with those settings off nearly the whole workforce got the notice.

## Decision

1. An employee is told about a published announcement only when one
   announced post has **the same occupation (ሙያ)** and **the same grade
   (ደረጃ)** as the employee's current post, and the employee is also eligible
   to apply to that same post. This holds whatever the transfer settings say.
2. Occupation is compared by `occupation_id`; when either post has no
   occupation recorded, the same title (English or Amharic) counts, as the
   existing "same position" rule already does.
3. Grade is the announced line's grade, else the announcement's grade, else
   the announced position's grade. A missing grade on either side is never a
   match.
4. The notice says the announcement matches the employee's occupation and
   grade (`kind` `announcement_matches_profile`). Older bell rows
   (`announcement_published`) keep their old wording.
5. Channels (bell, e-mail, and Telegram through the bell) and the batching
   job are unchanged.

## Consequences

- Employees on posts without a grade, or without an occupation and with a
  different title, get no notice; they can still find the announcement in My
  Portal. Keeping position records complete makes the notice reach people.
- Application eligibility is unchanged: this decision only narrows who is told.
