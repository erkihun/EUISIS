# Training

The city's training unit collects the training needs of every institution
through their HR officers, decides on them, keeps the yearly training plan,
schedules trainings, confirms participants and records results. Short
trainings only, given by the central unit only. Design and decisions:
`docs/architecture/adr/0069-training-module.md`.

## Pages

| Page | Route | Permission |
| --- | --- | --- |
| Our training needs (list, form, send) | `training.needs.*` | `training.needs.manage`, own institution |
| Needs rounds (open, close, decide) | `training.rounds.*` | `training.manage` |
| Training needs (collected needs counted by topic) | `training.collected.index` | `training.manage` |
| Training topics (the list offered on the needs form) | `training.topics.*` | `training.manage` |
| Training plan | `training.programs.*` | `training.manage` |
| Trainings (schedule, participants, results) | `training.sessions.*`, `training.participants.*` | `training.manage`; officers see and nominate with `training.needs.manage` |
| Training report | `training.report` | `training.reports.view` |
| My Portal > My trainings | `employee.training.*` | `training.view_own` |

## Rules worth knowing

- `training.manage` is city-wide whatever the scope of the account. Give it to
  the training unit only (role "Training Coordinator").
- An officer with several institutions picks one with `?organization=`; every
  write re-checks the scope.
- A need is editable only as `draft` or `returned`, and only while its round
  takes needs.
- Recording results closes a scheduled training and cannot be undone.
- The participant row snapshots `organization_id` and `gender` at nomination.

## For other modules

Use `Modules\Training\Contracts\EmployeeTrainingHistory`. Do not query the
`training_*` tables.

## Switching off

`FEATURE_TRAINING=false` returns 404 on every route and hides the menu.

## Tests

`php vendor/bin/pest tests/Feature/Training`
