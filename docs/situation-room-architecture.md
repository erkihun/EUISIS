# Executive Situation Room — Architecture

The Executive Situation Room (የአመራር ሁኔታ መከታተያ ማዕከል) gives leadership live
aggregates across the application, confined to each viewer's organization
scope. It reads; it never writes to a source record. The only tables it writes are the
Action Register's (`situation_room_actions`, `situation_room_action_events`).

## One room, three parts

| Part | Routes | Code |
| --- | --- | --- |
| Category launcher, 16 categories, Executive Reports, Wall Mode | `/situation-room`, `/situation-room/{category}`, `/situation-room/reports`, `/situation-room/wall` | `Web\SituationRoom\SituationRoomController`, `SituationReportController`, `Services\SituationRoom\SituationRoomService` + `Analytics/*` |
| Community Voice by Institution (overview, targeted employees, queued export, refresh) | `/situation-room/community-voice[/organizations/{org}]`, `/situation-room/targeted-employees[/{employee}]`, `/situation-room/exports`, `/situation-room/refresh` | `Web\CommunityVoiceRoomController`, `CommunityVoiceRoomService`, `CommunityVoiceQuery`, `AttentionCenter` (see executive-situation-room.md) |
| Action Register | `/situation-room/actions` | `Web\SituationRoomActionController`, `SituationRoomActionService` |

One permission set (situation-room-access-control.md), one sidebar group, one
wall.

## Overview reading order

The `/situation-room` overview starts with scope and period controls, followed
by a status summary and grouped headline figures (people, public voice,
operations and command). The response scorecard, charts, structure summary
and category links follow in separated sections. Jump links remain below the
application header, and their targets leave room for both navigation bars.

Overview typography and card colours are scoped to `.sr-overview` in
`resources/css/app.css`, including its dark-theme colours. Charts use fewer
columns on laptop screens; period controls wrap on phones. Metric definitions,
permissions, filtering and category destinations are unchanged.

## Request flow

```
route (can:situation_room.view [+ category grant])
  └─ SituationRoomController / SituationReportController / SituationActionController
       └─ SituationRoomService::context()          viewer + filters → SituationContext
            ├─ SituationFilters::fromRequest()     whitelisted, shape-checked filters
            └─ SituationScopeResolver::resolve()   OrganizationScopeService → SituationScope
                                                   (403 if the focus is outside the scope)
       └─ SituationRoomService::category()         SituationCache (scope + filters + grants)
            └─ <Category>Analytics::panels()       one closure per panel
                 └─ run() isolates each panel      exception → one ERROR card, not cached
```

The page frame (filters, scope trail, category tabs) is rendered immediately;
the figures are an Inertia **deferred prop** (`result`) fetched right after
first paint.

## Building blocks (`app/Services/SituationRoom`)

| Class | Role |
| --- | --- |
| `SituationCategory` | The category registry: order, grant, launcher section, icon, wall eligibility. The launcher, routes, controller and tests read it. Transport is deliberately absent. |
| `SituationPermissions` | Grant names; `DETAIL_GRANTS` feed the cache key. |
| `SituationScope` / `SituationScopeResolver` | The organizations a query is confined to, from `OrganizationScopeService`, intersected with the focus subtree on the published hierarchy. Applied **before** any aggregation (`SituationScope::apply`). |
| `OrganizationRollup` | Groups per-organization counts into the focus's own office plus one row per direct child (each child includes its subtree). Rows in name order. |
| `SituationPeriod` / `SituationFilters` | Period presets (today, week, month, quarter, year, custom ≤ 10 years), granularity, previous period; whitelisted filters. |
| `SituationPanel` | The panel contract: `kpis`, `bar`, `hbar`, `stacked`, `line`, `donut`, `table`, `notice` (with a reason). |
| `SituationCache` | Short-lived cache keyed by part + scope fingerprint + filter fingerprint + detail grants + the viewer's employee id. Every entry records `generated_at`; a payload with a failed panel is never stored. |
| `SituationSettings` | Typed reader of the `situation_room` settings group. |
| `SituationLabels` | One EN/AM dictionary (`lang/{en,am}/situation_room.php`) for pages and exports. |
| `SituationExportService` | Builds CSV/XLSX/PDF documents from the same payload the screen shows. |
| `Analytics/*` | One class per category; shared base queries in `WorkforceQueries`, `PublicVoiceAnalytics::base()`, `DailyOperationsAnalytics::base()`, `FieldWorkAnalytics::base()`. |

## Categories

Executive Overview · Workforce Composition & Staffing · Organization Structure ·
Service Delivery · Public Complaints · Public Feedback · Tip-offs · Daily
Operations · Performance (EPMS) · Employee Movement · Field Work · Cafeteria ·
Grievance, Discipline & Appeal · Critical Attention · Trends & Comparison ·
Data Quality, and the pages added later (`SituationCategory` is the full list;
Leave, Work Experience Certificates, Letters and Institutional Reports joined on
2026-12-02). Executive Reports, Wall Mode and the Action Register are pages of
their own.

The room reads in three levels. The landing page (`/situation-room`) carries the
status, one card per area and the command section. Each area
(`/situation-room/area/{people|public_voice|operations|governance}`) shows its
figures, its charts (`briefing.area_charts`) and a table of its pages. A category
page shows numbered groups: figures, charts, tables. `AreaTabs` and `PagePills`
(`Components/SituationRoom/Areas.tsx`) are the same on every page. A page of a
module that is switched off is not listed. Attention rules (thresholds in
settings, blank until set) also cover leave requests undecided, letters past
their reply date and reports not submitted. See `situation-room-metrics-catalog.md` for every figure.

## Frontend (`resources/js`)

* `Pages/SituationRoom/{Index,Category,Wall,Reports}.tsx`, `Pages/SituationRoom/Actions/{Index,Form}.tsx`.
* `Components/SituationRoom/Panels.tsx` renders any panel; `charts/SituationChart*.tsx`
  lazy-loads the existing chart library (Recharts) — no second chart library.
* `useSituationLabels` resolves keys and bilingual names in the visitor's language.
* Filters live in the URL query; nothing about permissions or data is kept in
  browser storage.
* Sidebar: a standalone "Situation Room" category (launcher, Wall Mode,
  Executive Reports), each entry permission-gated.

## Data changes

`2026_10_14_130000_register_situation_room_permissions` and
`2026_10_14_130100_create_situation_room_actions_tables` (Community Voice and
the Action Register) and `2026_10_14_300000_create_situation_room` (additive
only): registers the per-domain grants, keeps Community Voice open to every
role that already had `situation_room.view`, grants the whole room to the four
city-wide admin roles and adds index `esf_org_type_submitted_idx`. No existing
row changes.
