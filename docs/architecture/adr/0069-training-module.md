# ADR 0069: Training module

- Status: accepted
- Date: 2026-12-09
- Decided by: the system owner, in the working session of 2026-12-09. The owner
  gave three rules (below) and asked that the needs collection form be designed
  here; the rest are defaults taken under the standing delegation and can be
  changed by the owner.

## Context

One unit of the city administration collects the training needs of every
institution and gives the trainings. Until now this was done on paper and in
spreadsheets: the unit could not see the needs side by side, an institution
could not see what became of its request, and an employee's record did not
show the trainings taken.

The owner's rules:

1. Needs reach the unit **through the HR officer** of each institution.
2. Training is given by **the central unit only**. Institutions do not run
   their own trainings in the system.
3. **Short trainings only.** Long-term education (degree study, scholarships)
   is not part of this module.

## Decision

A new module, `Modules/Training`, behind the feature flag `training`.

### 1. The flow

needs round → the institution's needs → decision of the unit → yearly plan →
scheduled training → participants → results and certificate number → the
employee's own list.

### 2. Needs rounds

The training unit creates a round for a budget year (Hamle 1 to Sene 30) with
an opening and a closing day, and opens it. Opening tells every holder of
`training.needs.manage`. Needs are taken only while the round is open and
today is within its days. A closed round is opened again only after its closing
day is moved forward. Institutions never see an unopened round.

### 3. The needs collection form

One need is one subject of one institution. The form asks three things, top to
bottom:

| Part | Fields |
| --- | --- |
| What training, and why | subject; field of training (9 fixed fields); where the need was seen (6 fixed sources); the gap seen (at least 10 characters); result expected (optional) |
| Who is to be trained | the group (positions or work unit); number of men; number of women (at least one person in all) |
| How urgent, and when | priority (high, medium, low); preferred quarter (optional) |

The form asks for numbers, not names. Names are given later, when a training
is scheduled, because who is free is known only then.

The officer saves needs one by one and then sends the list. A sent need is not
changed or removed by the institution. There is no separate approval step by
the institution's head inside the system: the owner named the HR officer as the
channel, and the officer's sending is the institution's request.

### 3a. The list of training topics

Owner's instruction of 2026-12-09, after seeing the first form: the form lists
the training topics and the institution picks what it needs; a need that is
not in the list is written in.

- The training unit keeps the list (`training_topics`: name, field of
  training, optional description) on its own page, with `training.manage`.
- The subject field of the form is that list. Its last line is "Other — not in
  the list"; choosing it opens a text field and the field-of-training choice.
- A picked topic gives the need its name and field of training; the server
  copies them from the topic and ignores what was typed. The copy keeps every
  later step (decision, plan, report) reading the need alone, and a need that
  was sent keeps the name it was sent with when the topic is renamed later.
- A topic is never deleted. It is switched off: no longer offered, while the
  needs that picked it keep it and may still be edited with it.
- With an empty list the form asks for the subject in words, as before. The
  list ships empty: its content is the training unit's to enter, not invented
  here.
- **Topics are chosen per round** (owner, 2026-12-09: "let them be chosen in
  each round"). The round's form shows the unit's list with a tick on each
  topic (`training_round_topics`); a new round starts with all ticked. A topic
  that is not in the list is written on the same form: it joins the list and
  the round together. The needs form of a round offers the topics ticked for
  that round that the unit still offers. A round with no topic ticked asks for
  the subject in words. Taking a topic out of a round leaves the needs that
  picked it as they are.

### 3b. The training needs page

Owner, 2026-12-09: a page of its own for the collected needs, named "Training
needs" in the side menu, showing how many needs each training topic has.

Training > Training needs (`training.collected.index`, `training.manage`)
shows one round at a time, the latest by default, in **one table** (the owner
turned down two separate tables, by topic and by institution, the same day):
a row is an institution that sent a need, a column is a training topic of the
round, a cell is the people that institution wants trained on that topic
(women and men under it). The last column and the last row are totals. Topics
chosen for the round that nobody asked for keep their column. Subjects that
institutions wrote themselves share one last column, "Other subjects"; one
that names a topic of the round is counted under that topic. Only sent needs
are counted. A cell opens the round's decision page for that institution and
subject.

### 4. The decision

The unit sees only what was sent. On one or several needs at once it records
one of three decisions:

- **accept** into a training of the plan: an existing one of the round's
  budget year, or a new one named on the spot. Needs of several institutions on
  the same subject go into one training; the training's planned number grows by
  the people of each need.
- **send back** for correction, with a reason. The institution corrects and
  sends again.
- **not accept**, with a reason.

A need is decided once per sending. The institution's officers are told.

### 5. The plan and scheduled trainings

A training of the plan (`training_programs`) says what is to be given. A
scheduled training (`training_sessions`) says when, where, by whom and for how
many. A training with a scheduled session is not removed from the plan.
Cancelling a scheduled training needs a reason and tells the confirmed
participants and the officers who put people forward.

### 6. Participants

- An HR officer **puts forward** employees of their own institution (active,
  with a current placement). The unit **confirms** within the seats. An
  employee the unit adds itself is confirmed at once.
- A confirmed employee is told and sees the training in My Portal. A person
  put forward but not confirmed sees nothing: a nomination is not an
  invitation.
- An officer may withdraw a nominee, never a confirmed participant.
- From the first day of the training the unit records a result for every
  confirmed participant: completed, did not complete, did not attend, with the
  days attended. Recording closes the training, removes unconfirmed
  nominations and gives each person who completed a certificate number
  `TRN-<budget year>-<5 digits>`. Results are not changed afterwards.
- A participant who completed gives an opinion once (four marks of 1 to 5 and
  a comment). The unit sees averages and comments without names.

The participant row keeps the institution and the gender as they were at
nomination, so the report does not change when the employee moves, and the
module does not join the employee tables.

### 7. Permissions and roles

| Permission | Who | Scope |
| --- | --- | --- |
| `training.view_own` | Employee | own record |
| `training.needs.manage` | HR Officer | own institution(s); fails closed |
| `training.reports.view` | HR Officer, Training Coordinator | own institution(s), or city-wide with `training.manage` |
| `training.manage` | Training Coordinator (new global role) | city-wide by nature |

`training.manage` is the central unit's permission. It is not limited by
organization scope, because the unit serves every institution; it must be
given only to the unit's staff.

### 8. Contract for other modules

`Modules\Training\Contracts\EmployeeTrainingHistory::completedFor($employeeId)`
returns the trainings an employee completed. No module reads the training
tables directly.

## Not in this version

Stated so that nobody assumes they exist:

- a printed certificate (only the number is issued);
- a spreadsheet export of the report;
- suggestions of needs from performance results or development plans;
- a warning when a nominee is on leave or on field work on the training days;
- an "in training" status in attendance for the days of a training;
- a daily attendance sheet of a training (only the total days are recorded);
- trainings run by an institution itself, long-term education, online courses.

## Consequences

- The unit sees every institution's needs in one list and can answer several
  with one training.
- An institution sees the decision and the reason on each need.
- An employee's completed trainings are on record and can be read by other
  modules through the contract.
- The audit log records rounds opened and closed, needs sent and decided, plan
  and schedule changes, and every nomination, confirmation, removal and
  completion.
