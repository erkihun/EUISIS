# Knowledge sharing (የእውቀት ሽግግር)

Employees and institutions share knowledge they think is useful to others.
**Nothing is shown to anyone else until the central institution has reviewed
and approved it.** Decisions and their reasons: [ADR 0068](../../docs/architecture/adr/0068-knowledge-sharing-module.md).

## Pages

| Page | Route | Permission |
| --- | --- | --- |
| Shared knowledge (read, search, mark, report) | `knowledge-sharing.index`, `.show` | `knowledge_sharing.view` |
| My shared knowledge (write, send, take back, discard) | `knowledge-sharing.mine.*` | `knowledge_sharing.share` or `.share_for_institution` |
| Knowledge review (waiting, decided, reports, taken down) | `knowledge-sharing.review.*` | `knowledge_sharing.review` or `.manage` |
| Settings (time limit, categories) | `knowledge-sharing.settings*` | `knowledge_sharing.manage` |

## A version's life

`draft` → `submitted` → `published` (replaces the earlier one, which becomes
`superseded`), or → `returned` (corrected in place and sent again), or →
`rejected`. An item is visible when `published_revision_id` is set and
`removed_at` is null (`KnowledgeItem::scopeVisible`).

## Where things are

- `Application/Services/KnowledgeAccess` — every "may this person…" question.
- `KnowledgeItems` — writing, sending, taking back, discarding, files.
- `KnowledgeReview` — approve, send back, refuse, take down, put back, reports.
- `KnowledgeReaders` — readings, the "helped me" mark, reports.
- `KnowledgeNotifier`, `Application/Notifications` — who is told what.
- `Infrastructure/Console/RemindKnowledgeReviewers` — the morning reminder.
- Tests: `tests/Feature/KnowledgeSharing/KnowledgeSharingModuleTest.php`
  (run by path; it takes about two minutes).

## Rules a change must keep

1. No code path sets `published_revision_id` except `KnowledgeReview::approve`.
2. A reviewer never decides their own knowledge and never edits the text.
3. The body is plain text; do not render it as HTML.
4. A reader downloads a file only of the published version of visible knowledge.
