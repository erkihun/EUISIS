# Architecture decision records

Every significant architectural decision is written down here, so that no
rule of the platform is implicit. ADRs live in this folder (not a separate
`docs/adr/`) because the four accepted decisions already do.

## When an ADR is required

- A change to who owns or may write Golden Path data (organization, unit, position, employee, assignment, credential).
- A new or breaking API version, event version, or integration method.
- A change to authentication, authorization, organization scope or card verification.
- A new data store, a schema change that is not additive, or a retention decision.
- Anything that reverses or narrows an earlier ADR.

Small, reversible changes inside one module do not need one; the pull request is enough.

## Process

1. Copy the template below to `NNNN-short-title.md` (next number).
2. Status `proposed`; open a pull request. Reviewers: the owners named in [`.github/CODEOWNERS`](../../../.github/CODEOWNERS) for the affected paths, plus the System Owner and, for security or data changes, the Information Security Lead or Data Owner ([roles register](../../governance/roles-register.md)).
3. On approval set `accepted, <date>, decided by <role/name>`. Never invent an approval: if the deciding role is not named yet, the ADR says so and stays `proposed`.
4. An accepted ADR is not edited in place. A later ADR supersedes it, and the old one gets `superseded by NNNN`.

## Index

| ADR | Title | Status |
| --- | --- | --- |
| [0001](0001-master-identity-and-organization-backbone.md) | Master identity and organization backbone (Core owns the Golden Path) | accepted 2026-10-23 |
| [0002](0002-core-write-authority-assignment-ending-and-sign-in.md) | Core write authority, ending an assignment, Core sign-in | accepted 2026-10-24 |
| [0003](0003-security-hardening-after-core-stages.md) | Security hardening: explicit organization scope, audit seals, provider-named card checks | accepted 2026-10-24 |
| [0004](0004-go-live-gates-recovery-targets-retention-and-runtime.md) | Go-live gates, recovery targets, retention, governance roles, Node 24 | accepted 2026-10-24 |
| [0005](0005-golden-path-rule-decisions.md) | Golden Path rule decisions: occupied moves, stable employee numbers, number sequence, card suspension, copied codes | accepted 2026-10-25 |
| [0006](0006-standalone-core-platform.md) | The Core as a standalone platform: own API, frontend and database in `core-platform/`, copy-and-compare cutover | accepted 2026-10-25 |
| [0013](0013-court-ms-integration.md) | Integration with court-ms, the tribunal case system: master data out, referrals in, status back | accepted 2026-10-27 (technical; owner defaults open) |
| [0015](0015-standalone-apps-out-of-the-euisis-repository.md) | Standalone apps (the Core, the legacy cafeteria app) live in their own repositories beside EUISIS, not inside it | accepted 2026-10-29 |
| [0016](0016-module-boundaries.md) | Module boundaries: `Modules/<Name>/{Domain,Application,Infrastructure,Http}`, stored class names kept, one module per change (Transport first) | accepted 2026-10-30 |
| [0018](0018-service-delivery-monitoring-module.md) | Service Delivery Monitoring & Support as `Modules/ServiceMonitoring`: quarterly reports, derived ranges, snapshots, one public contract | accepted 2026-10-30 |
| [0019](0019-strategy-hierarchy-wlms-entry.md) | Strategy hierarchy entered the WLMS way: main strategy → strategy → goal → objective → activity, weight rules, two forms | accepted 2026-10-31 |
| [0020](0020-court-module-in-euisis.md) | The court (court-ms) as `Modules/Court`: staff on platform accounts, own portals, `court_` tables, `/court` routes; data import and in-process link to follow | accepted 2026-10-31 |
| [0021](0021-bulk-card-printing-and-print-station.md) | Bulk ID card printing by organization or unit, and a print station that prints frozen snapshots through printer profiles and records each card's result | accepted 2026-11-01 |
| [0022](0022-organization-registration-integrity.md) | One live organization per name, statuses a form may set, type changes that fit the hierarchy, sequential name history, the import registering like the form; types, unit types and units in use stay, units stay in their organization, no stale or backdated hierarchy publish | accepted 2026-11-01 |
| [0023](0023-code-rule-integrity.md) | Code rules: only a changed next number moves the counter, record type fixed once codes are issued, collision checks for every known code column, typed codes held to uniqueness, no server error when numbers run out | accepted 2026-11-01 |
| [0024](0024-public-feedback-throttle-and-service-requirement.md) | Public feedback throttle counts stored submissions; a post without services is still ratable | accepted 2026-11-02 |
| [0025](0025-reporting-hierarchy-and-supervisor-resolution.md) | One reporting model: published profile line, else unit leadership, acting appointment first; a person only from assignments in force on the date; every gap its own outcome; permission AND relationship for every supervisor action; delegations bounded by the delegator's live authority; one head per unit and organization at the database; workflows switch to the structure behind a flag | accepted 2026-11-02 |
| [0026](0026-complete-default-role-catalog.md) | A complete default role catalog: every permission reachable through a non-administrator role unless it is deliberately admin-only or a legacy alias; 38 roles added along maker ≠ checker lines; the list of admin-only permissions is code, tested, and never grows silently | accepted 2026-11-02 |
| [0037](0037-letters-module.md) | One Letters module owns every official letter and template: one letter, one registry entry per institution with its own number; other modules issue letters through a contract and store none; fresh code, nothing taken from the earlier letter features | accepted 2026-11-09 |
| [0066](0066-mysql-and-postgresql-are-both-production-engines.md) | MySQL and PostgreSQL are both production engines: one set of migrations, the suite green on both as a release gate, engine-specific SQL only in helpers; rules in `../dual-database.md` | accepted 2026-12-09 |
| [0067](0067-digital-card-and-signed-qr.md) | The holder sees an active card as a digital card in My Portal; the card QR may end in an ES256 signature of its reference (off until a key is set), public keys at `/.well-known/id-card-qr-keys.json`; unsigned cards keep working | accepted 2026-12-09 |
| [0068](0068-knowledge-sharing-module.md) | Knowledge sharing: employees and institutions share knowledge, and nothing is shown before a central reviewer approves it; versions, no self-review, plain text, take-down and reports, two global roles |
| [0069](0069-training-module.md) | Training module: needs rounds, the needs collection form entered by each institution's HR officer, the central unit's decision, yearly plan, scheduled trainings, participants, results and certificate numbers; short trainings by the central unit only |
| [0070](0070-human-resource-audit-module.md) | Human resource audit: the audit unit is taken from the organization structure (permission and assignment, fails closed), yearly plan, audits with checklist and sample, findings answered and corrected by the institution, follow-up, nightly automatic checks; no legal references shipped | Accepted |
| [0073](0073-issued-qr-codes-do-not-change.md) | A QR that has been handed out does not change: a card in circulation keeps its QR text (`qr_frozen_payload`) through address, short-domain and signing changes, `id-cards:freeze-qr-payloads` at go-live, printed routes pinned by a test | Accepted |
| [0074](0074-id-card-follows-employment-and-what-it-prints.md) | A card follows its holder's employment and what it prints: valid only while the holder is active and revoked when employment ends; text measured so nothing overlaps; no phone, email or address of the holder on the face; the valid-until date printed, `id-cards:expire` nightly with a reminder; per-card ceilings on public-checker codes | Accepted |

Decisions that are recorded elsewhere and would each merit an ADR when next
changed: API versioning ([api-lifecycle](../../governance/api-lifecycle.md)),
event delivery through the transactional outbox ([transactional-outbox](../../integration/transactional-outbox.md)),
card verification by signed public reference (decision D-3), PostgreSQL as the
production engine (decision D-5, while the live host runs MySQL — see
[technical debt](../../governance/technical-debt.md) TD-19).

## Template

```markdown
# ADR NNNN: <title>

Status: proposed | accepted <date>, decided by <role/name> | superseded by NNNN

## Context
What forces the decision; evidence (files, measurements, incidents).

## Decision
What is decided, stated as rules.

## Alternatives considered
Each option and why it was not chosen.

## Consequences
What becomes easier, harder, or forbidden.

## Migration impact
Data and code changes, expand → migrate → verify → contract steps, compatibility window.

## Security impact
Access, scope, PII, secrets, audit.

## Operational impact
Deployment, monitoring, backup/DR, runbooks to update.
```
