# ADR 0068: Knowledge sharing — nothing is shown before the central institution approves it

- Status: accepted
- Date: 2026-12-09
- Decided by: the system owner defined the module and its one binding rule in
  the working session of 2026-12-09 ("የእውቀት ማስተላለፍ ማለት ግለሰብ ወይ ተቋም
  ይጠቅማል የሚሉትን እውቀት ለሌሎች የሚጋሩበት ነው"; "ሰራተኛም ሆነ ተቋም እውቀት ማጋራት ሲፈልግ
  በማዕከላዊው ተቋም መገምገም እና መፅደቅ አለበት"), and asked for it to be built ready
  for production. This overrides the pilot scope freeze for this module, as
  the owner did for Letters (ADR 0037). Every detail below that the owner did
  not state was decided by Claude under the owner's standing delegation and
  is open to the owner's correction.

## Context

Employees and institutions of the city hold knowledge that others would find
useful: how a procedure is really done, what a directive means in practice, a
lesson from a project. There was no place in the system to share it.

The owner's rule is that an open notice board is not acceptable: if anything
could be posted directly, the page could be used for purposes it was not
meant for. Whoever shares — a single employee or an institution — the central
institution reviews and approves before anybody else sees it.

## Decision

A new module, `Modules/KnowledgeSharing` (pages under
`resources/js/modules/knowledge-sharing`), behind the feature switch
`features.knowledge_sharing`.

### The rule

- Knowledge is visible to readers only when it has a published version and
  has not been taken down. A version becomes published only by the decision
  of a central reviewer. There is no other path: no role, including the
  author's institution, can make a version visible.
- A reviewer never decides their own knowledge. Another reviewer must.
- The reviewer does not edit the text. They approve it as written, send it
  back with a reason, or refuse it with a reason. What is published is
  therefore always exactly what its author wrote and a reviewer read.
- Sending back, refusing, taking down and answering a report all require a
  written reason, which the author is shown.

### Versions

- Knowledge is an item with numbered versions. A change to published
  knowledge is a new version that goes through review again; readers keep
  seeing the published version, word for word, until the new one is
  approved. The replaced version is kept as history.
- A version that was sent back is corrected in place and sent again; it does
  not become a new version.
- The author may take back a version that is waiting, and may discard what
  was never published. A published version is never deleted by its author.

### Who shares, and in whose name

- Every employee may share in their own name (`knowledge_sharing.share`).
- Sharing in the name of an institution needs its own permission
  (`knowledge_sharing.share_for_institution`), and the institution must be
  inside the person's organization scope. By default the Organizational
  Admin has it. This replaces a separate "institution endorses first" step:
  the person allowed to speak for the institution is the endorsement, and
  the central review follows as for anyone else.
- Published knowledge is read city-wide by everyone with
  `knowledge_sharing.view`; organization scope does not narrow reading.

### The central institution

- Review is a global permission (`knowledge_sharing.review`), not an
  organization-scoped one. Two new global roles carry it: **Knowledge
  Reviewer** (review only) and **Knowledge Administrator** (review, plus
  `knowledge_sharing.manage`: take down, put back, answer reports,
  settings and categories).
- The system does not name which institution is "central". It is whoever the
  owner gives these two roles to; the Public Service and Human Resource
  Development Bureau is assumed. Until somebody holds the Reviewer role,
  nothing can be published — the module fails closed.

### After publication

- A reader may mark knowledge as having helped them (once; a second press
  removes the mark; not on one's own), and may report a problem with a
  reason (one open report per reader per item).
- A Knowledge Administrator answers each report: the knowledge stays, or it
  is taken down. Taking down hides it from readers at once; the author still
  sees it with the reason. It can be put back. Approving a new version of
  knowledge that was taken down shows it again.

### Content

- The text is plain text. Tags are stripped on save and the page renders it
  with preserved line breaks. No HTML is stored or rendered, so there is no
  script-injection surface and nothing a reviewer cannot see.
- Up to 5 files per version, 10 MB each, of the listed office and image
  types, kept on the private `local` disk under
  `knowledge-sharing/{item}`. A file is downloadable by a reader only while
  it belongs to the published version of visible knowledge; the author and
  the central institution can download the files of any version they may
  open.

### Time limit

- A setting (default 5 days) gives the reviewers' time to decide. A version
  that waits longer is shown as late, and
  `knowledge-sharing:remind-reviewers` reminds the reviewers each morning at
  08:00 Addis Ababa time, only when something is late.

### Record

- Every submission, withdrawal, discard, approval, return, refusal,
  take-down, restore, report, report answer, settings change and category
  change is written to the audit log (`AuditEventType::Knowledge*`).
- The author is notified of every decision on their knowledge; reviewers of
  each submission; administrators of each report.

## Alternatives considered

- **Post first, moderate afterwards.** Rejected by the owner's rule.
- **Each institution approves its own staff's knowledge.** Rejected: the
  owner named the central institution as the approver for employees and
  institutions alike. Seventy-one separate standards would also be seventy-one
  places for the page to be misused.
- **Two steps: institution endorses, then the centre approves.** Not built.
  It doubles the waiting time for something the owner did not ask for. If
  the owner wants it, it is an added status before `submitted`.
- **Rich text (HTML editor).** Rejected for the first version: sanitising
  HTML is where such pages are usually attacked, and plain text with files
  attached covers the need.
- **The reviewer corrects small mistakes.** Rejected: the published text
  would no longer be what the author wrote, and the reviewer would become a
  co-author of everything.

## Consequences

- The centre is a bottleneck by design. The time limit, the late list and
  the morning reminder make a backlog visible; they do not remove it.
- Nothing is published until the two roles are assigned to real people.
- Institution knowledge carries the name of the institution and of the
  person who wrote it.
- Not built in this ADR, and worth deciding later: feeding published
  knowledge to the Assistant, a Situation Room figure, a user-manual
  chapter, comments or discussion under an item.

## Operational impact

- Migrations: `2026_12_09_700000_create_shared_knowledge_tables`,
  `2026_12_09_700100_register_knowledge_sharing_permissions` (creates the
  two roles and adds the permissions to existing default roles; additive).
- After deployment: assign **Knowledge Reviewer** to at least two people
  (so that one can decide the other's own knowledge) and **Knowledge
  Administrator** to at least one.
- The scheduler must be running for the morning reminder.
- Files are on the private `local` disk and belong in the backup with the
  other private uploads.
- Switch off with `FEATURE_KNOWLEDGE_SHARING=false`: every route answers
  404 and the menu disappears; data is kept.
