# Modules

Business modules with a clear boundary ([ADR 0016](../docs/architecture/adr/0016-module-boundaries.md),
[ADR 0017](../docs/architecture/adr/0017-module-public-contracts-and-data-ownership.md)). One application,
one deployment, one database.

```
Modules/<Name>/
    Contracts/       public API: interfaces, Contracts\Data (immutable DTOs), Contracts\Events
    Domain/          models, enums, value objects, domain rules (private)
    Application/     use cases, contract implementations (Application\Queries), policies, notifications (private)
    Infrastructure/  jobs, console commands, exports, external clients (private)
    Http/            controllers, form requests, resources, middleware (private)
    Providers/       <Name>ServiceProvider: bindings and all framework wiring, listed in bootstrap/providers.php
```

```mermaid
flowchart LR
    App["app/ (Core, platform, unmigrated modules)"] -- Contracts only --> TC["Transport\\Contracts"]
    Other["other Modules/*"] -- Contracts only --> TC
    TP["Transport\\Providers"] -- binds --> TA["Transport\\Application"]
    TA -- implements --> TC
    TA --> TD["Transport\\Domain"]
    TH["Transport\\Http"] --> TA
    TI["Transport\\Infrastructure"] --> TA
    Transport["Transport (all layers)"] -- App\Backbone contracts, commands, events --> Core["Core (App\\Backbone)"]
```

Rules, all enforced by `tests/Feature/Architecture`:

- Outside code (`app/` and other modules) uses only a module's `Contracts` (`ModulePublicApiTest`).
  Uses that existed when a module moved and could not be replaced in the same change are frozen in
  `tests/Feature/Architecture/module-internal-use-baseline.php` (empty today); that list may only
  shrink.
- Contracts are interfaces plus final data; they expose no model, builder, response, form request or
  internal class. The one model a module may publish is a read model in `Contracts\ReadModels`: a
  final class extending `App\Support\Database\ReadOnlyModel` on the module's own table, for other
  modules' Eloquent relations and eager loads. Every write through it (save, delete, query-builder
  update, insert, create) throws `ReadOnlyModelException`. `Illuminate\Http\Request` may pass through as request context (audit, IP), as in
  the Core's own contracts.
- Every contract is bound in the module's provider; modules do not depend on each other in a cycle.
- Every model, and so every table, has one owner in [`ownership.php`](ownership.php)
  (`ModuleOwnershipTest`). Only the owner writes it; outside code creating a module's records
  (`create`, `firstOrCreate`, `insert`, `new`) fails `ModulePublicApiTest`. Outside SQL on a module's tables is allowed only
  for the read-only readers listed in `ModulePublicApiTest`, which may not write.
- Class names from before a move live only in the bridge: [`legacy-class-map.php`](legacy-class-map.php)
  (loaded lazily by [`legacy-aliases.php`](legacy-aliases.php)) and the morph map in the module's provider.
- Inside a module: `Domain` uses only `Domain` and `Contracts`; `Application` and `Infrastructure`
  never use `Http` (`ModuleBoundariesTest`).

Progress and the order of the remaining modules: [`MIGRATION.md`](MIGRATION.md).

## Public contracts

| Module | Contract | Returns | Used by |
| --- | --- | --- | --- |
| Transport | `EmployeeTransportActivity::forEmployee($employeeId, $today)` | `Data\EmployeeTransportSummary` | My Portal |
| Transport | `TransportOperationalMetrics::snapshot($now)` | `?Data\TransportOperationsSnapshot` | system telemetry |
| Transport | `TransportDataQuality::summary()` | list of `{code, count, severity}` | data-quality report |
| Transport | `Data\TripStatus` constants | the trip status values | Situation Room reports |
| Cafeteria | `EmployeeCafeteriaActivity::forEmployee($employeeId, $today)` | My Portal's cafeteria card (array) | My Portal |
| Providers | `PortalLocationSource::selection($request)` (implemented by Cafeteria) | `Data\PortalLocationSelection` | provider-portal context |
| Providers | `ProviderRegistry::register(NewProvider, ?ProviderOwnerAccount)` | the new provider's id | Transport and Cafeteria provider registration |
| Providers | `ProviderRegistry::enableService(...)`, `updateDetails(...)` | — | Cafeteria payees |
| Providers | `ProviderRegistry::revise($id, Data\ProviderRevision)`, `archive($id)` | — | Transport provider admin page |
| Providers | `ProviderPortalAccount::own($request)`, `find($id)`, `passwordRules($request)`, `updateOwn(...)`, `changeOwnPassword(...)`, `homeUrl($request)` | `?Data\PortalAccount`, rules, —, bool (was forced), url | the portal profile page (Cafeteria), the portal export policy |
| Providers | `ProviderPortalSession::providerId($request)`, `providerHasService($id, $code)`, `providerPayload($request)` | id, bool, layout props | Cafeteria and Transport portal pages |
| Providers | `ProviderPortalSession::actor($request)`, `can($request, $permission)`, `actorHasService($request, $code)` | `?Data\PortalActor`, bool, bool | portal scans, trips, invoices, settlement disputes, exports, form requests |
| Providers | `ProviderDirectory::offering($serviceCode, $activeOnly)`, `hasService($id, $code)`, `find($id)`, `activeServiceCodes($id)` | picker rows, bool, `?Data\ProviderSummary`, service codes | Transport admin pickers, form requests, services |
| Providers | `ReadModels\ProviderRecord` (scopes `ofType($typeCode)`, `offering($serviceCode)`; `assignedOrganization`), `ReadModels\ProviderUserRecord` (read-only models of `providers`, `provider_users`) | Eloquent records that refuse writes | Transport and Cafeteria models' `provider()`, `payee()`, `submittedBy()`, `scannedBy()` relations; Transport's provider admin page; Cafeteria payee pages, settlements, reports |
| Entitlements | `ServiceDeliveryRegistry::ensureServiceType(...)`, `createProvider(...)`, `recordTransaction(...)`, `grantEntitlement(...)`, `recalculateEntitlementsFor($employeeId)`, `serviceTypeId($code)` | owned record ids | Providers service enablement, Cafeteria service-point/scan writes, the entitlement admin page, transfers |
| Entitlements | `CardServiceAuthorization::verifyToken(...)`, `authorizeCard(...)` | verification result, `Data\ServiceAuthorizationOutcome` | card verification, offline sync and NFC APIs |
| Entitlements | `ReadModels\ServiceTypeRecord` (`active()` scope), `ServicePointRecord`, `ServicePointUserRecord`, `EntitlementRecord`, `ServiceTransactionRecord`; `Data\EntitlementStatus`, `Data\ServiceDeliveryChannel` | Eloquent records that refuse writes; published values | Core and platform models' relations (employee entitlements, position and organization service types, terminals, bound applications), Cafeteria and Providers relations, admin pickers, code rules, dashboards, My Portal |
| Cafeteria | `CafeteriaTerminalScan::scan(...)` | `?Data\CafeteriaScanOutcome` | NFC API |
| Cafeteria | `CafeteriaDirectory::locations()` | list of locations | entitlement and NFC terminal pages |
| Cafeteria | `CafeteriaStaffAssignments::hasActiveAssignment($userId)` | bool | `User::hasProviderPortalAccess()` |
| Cafeteria | `Data\TransactionStatus` constants | the transaction status values | Situation Room reports |
| Leave | `App\Contracts\EmployeeLeaveProvider::fullDayLeaveDates(...)` (the platform's seam, bound to Leave's `ApprovedLeaveProvider` while the `leave` feature is on) | approved full-day leave dates per employee | the daily-activity calendar, the field-work conflict check |
| Leave | `EmployeeLeaveSummary::forEmployee($employeeId, $today)` | balances, pending requests and the next leave (array) | My Portal |
| Leave | `Data\LeaveStatus`, `Data\LeaveRoles` | published values | reports, the default role matrix |
| WorkExperience | `Data\WorkExperienceStatus`, `Data\WorkExperienceRoles` | published values | the default role matrix |
| PersonnelFiles | `EmployeePersonnelFiles::summaryFor($userId, $employeeId)`, `canOpenFor(...)` | the file at a glance (`Data\PersonnelFileSummary`) or null when the viewer may not see it | the employee page |
| PersonnelFiles | `Data\PersonnelFileStatus`, `Data\PersonnelFileRoles` | published values | the default role matrix |
| Attendance | `EmployeeAttendance::summaryFor($employeeId, $from, $to)` | days present, late, absent, on leave, minutes late and worked over a period (`Data\AttendanceSummary`) | Pay (phase 2) |
| Attendance | `Data\AttendanceStatus`, `Data\AttendanceRoles` | published values | the default role matrix |
| Field work | `FieldWorkGpsPolicy::maxGeofenceRadius()` | int (metres) | map configuration, organization profile validation |
| Field work | `Data\FieldWorkStatus`, `Data\FieldWorkRoles`; `ReadModels\FieldWorkTypeRecord` | published values; a read-only model | Situation Room reports, the default role matrix |
| Daily work | `DailyWorkReviewers::coverage($user)`, `directManager($employee, $assignment, $date)` | `Data\DailyActivityCoverage`, `?User` | Performance and Field work team views; Assessment evaluators and Field work supervisors |
| Assessment | `Data\AssessmentCoverageValues::GENDER_VALUES` | published values | Situation Room workforce panel |
| Grievance | `GrievanceCaseLinks::canView`, `handlesCurrent`, `assignedIds`, `recordEvent`, `audit`, `notifyUsers`, `deadlineAlertTarget`, `referableEvidence`, `evidenceFiles` | bool, id subquery, rows, files | administrative tribunal, court-ms referrals and status sync, statutory deadline alerts |
| Grievance | `GrievanceCourtRecords::filedBy`, `ownIds`, `courtFile` | rows, ids, snapshots and PDFs | employee court filing |
| Grievance | `ReadModels\GrievanceRecord`, `GrievanceCategoryRecord`, `GrievanceCommitteeRecord`, `GrievanceCommitteeMemberRecord`; `Data\GrievanceStatus`, `CommitteeType`, `GrievanceCommitteeRole`, `GrievanceCommitteeSelectionSource`, `GrievanceRoles` | read-only models; published values | tribunal cases, Discipline committees, Performance appeals and calibration, statutory committee rules |
| Discipline | `DisciplineCases::penalisedSince(...)`, `deliveredCasesOf(...)`, `ownDeliveredCaseIds(...)`, `courtSnapshots(...)`, `deadlineAlertTarget($caseId)` | bool, case rows, ids, snapshots, alert target | statutory committee rules, employee court filing, statutory deadline alerts |
| Daily work | `EmployeeDailyWork::today()`, `dashboard($employeeId)` | date string, the panel array | My Portal |
| Daily work | `DailyWorkOutputs::finalQuantity(...)` | `{count, quantity}` | Performance KPI actuals |
| Daily work | `DailyWorkCalendarSettings::workWeekDays()`, `timezone()`, `today()` | settings | platform work calendar, task standards |
| Communication | `Data\CommunicationRoles`, `Data\CommunicationTelemetry` | published values | the default role matrix, system telemetry |
| Daily work | `Data\DailyActivityStatus`, `Data\DailyActivityDayStatus`, `Data\DailyActivityRoles`; `ReadModels\DailyActivityLogRecord`, `DailyActivityItemRecord`, `DailyActivityReviewerAssignmentRecord` | published values; read-only models | Situation Room, sign-up, the role matrix; Performance evidence, work structure, Assessment evaluators |
| Performance | `EmployeePerformance::portalSummary($user, $employeeId)`, `closeForAssignmentChange($old, $new, $actor)` | the panel array or null; owner command | My Portal, transfer completion |
| Performance | `PositionPerformance::positionPlans($user, $positionId, $organizationId)`, `currentPlanItemCounts($ids)`, `positionServiceInUse($id)` | plan rows, counts, bool | position page, position services |
| Performance | `ReadModels\PerformanceRatingScaleRecord`, `EmployeePerformanceAgreementRecord`; `Data\AgreementStatus`, `AppealStatus`, `CalibrationStatus`, `PlanStatus`, `ResultStatus`, `ReviewStatus`, `ReviewType`, `PerformanceRoles` | read-only models; published values | Assessment form versions, Core competency ratings, Intelligence and Situation Room reports, the role matrix |
| Feedback | `FeedbackVisibility::visibleTargetTypes($user)`, `applyTargetScope($query, $user)`; `FeedbackSettings::enabled()`, `allowAttachments()`, `enabledTypes()`, `situationRoomRules()` | target types, a narrowed query; the policy values | Situation Room scope, panels and attention wall; Intelligence reports; production readiness; the public assistant |
| Feedback | `FeedbackDataQuality::run()`, `FeedbackAnswerStatistics::ratingSummaryOf(...)`, `choiceSummaryOf(...)`, `labels(...)` | findings (read-only); aggregates | production readiness, Intelligence data quality; Situation Room public voice |
| Feedback | `FeedbackReportExports::queue(...)`, `markReady(...)`, `markFailed(...)` | the export id; owner commands | the Situation Room institutions export |
| Feedback | `PublicFeedbackTargets::employee($token, $locale)`, `organization($token, $locale)`; `PublicOrganizationServices::serviceOptions(...)` | `?Data\PublicFeedbackTarget`; service choices | the public assistant on QR pages |
| Feedback | `EmployeeFeedbackQr::ensureActiveFor($employee, $actor, $request)`; `OrganizationFeedbackQrPermissions::can($user, $ability, $organization)` | `?Data\EmployeeFeedbackQrLink`; bool | employee profile, organization profile |
| Feedback | `ReadModels\ServiceFeedbackRecord`, `EmployeeFeedbackTokenRecord`, `FeedbackReportExportRecord`; `Data\ServiceFeedbackType`, `ServiceFeedbackStatus`, `PublicFeedbackTargetType`, `PublicIntakeChannel`, `PublicTipType`, `FeedbackTokenStatus` | read-only models; published values | Core employee and position-service relations, the ID card's feedback link, dashboard, Performance KPI actuals, Situation Room and Intelligence |
| Public site | `PublicSitePages::navigation()`, `footerLinks()`, `sections($page)`, `forgetCache()`; `PublicSiteRebranding::setHomeIntroTitles($titles)` | safe-rendered links and sections; owner command | shared Inertia props, the ID checker's verify page, the branding migration |
| Public site | `ReadModels\PublicPageSectionRecord`, `PublicFaqRecord`, `PublicServiceRecord` (`visible()` scopes) | read-only models | the branding migration's report, the public assistant |
| Recruitment | `ReadModels\VacancyAnnouncementRecord`, `VacancyApplicationRecord`, `VacancyAnnouncementPositionRecord`; `Data\VacancyAnnouncementStatus`, `VacancyApplicationStatus` | read-only models; published values | the Core transfer record, the position establishment page |
| Transfer | `EmployeeTransferActivity::forEmployee($employeeId)`; `TransferAnnouncementListings::publishedCount()`, `openPublicSummaries($limit)` | My Portal's card arrays; count; public summaries | My Portal, the navigation badge, the public announcements page |
| Transfer | `ReadModels\TransferApplicationRecord`; `Data\TransferAnnouncementStatus`, `TransferApplicationStatus` | read-only model; published values | the Core employee's relation |
| Service monitoring | `ServiceMonitoringIndicators::snapshot($organizationIds, $from, $to)`; `Data\ServiceMonitoringRoles` | `Data\ServiceMonitoringIndicatorSnapshot` (counts only); published permission sets | Situation Room `service_monitoring` category; the default role matrix |

| Reporting | `ReportingCompliance::summary($organizationIds, $asOf)`; `Data\ReportingRoles`; `Events\ReportSubmittedV1`, `ReportApprovedV1`, `ReportingDeadlineMissedV1` | `Data\ComplianceSummary` (counts and rates only); published permission sets; integration events (at-least-once, through the module's outbox) | the default role matrix; no other caller yet |
| ID cards | `EmployeeCards`, `NfcCardScans`, `QrCodeImages`, `CardVerificationLog`, `MistakenRegistrationCards`, `CardDesigns`, `CardExports`; extension points `TerminalServices`, `CheckerPageGuidance`; read models `IdCardRecord`, `CardRequestRecord`, `CardPrintBatchRecord`, `CardVerificationRecord`, `NfcCredentialRecord`, `NfcVerificationLogRecord`, `ServiceTerminalRecord` | `Data\EmployeeCardSummary`, `NfcScanResolution`, `NewCardVerification`, `TerminalServiceRequest`, `TerminalServiceOutcome`; published values `Data\CardStatus`, `CardRequestStatus`, `CardRequestType`, `IdCardTemplate` | Cafeteria, Transport, Entitlements, Transfer, Feedback, Performance, Service monitoring, My Portal, the dashboards; the extension points are implemented by the application (ADR 0056) |

Reporting ([its README](Reporting/README.md), ADR 0038) keeps its models in `Infrastructure/Persistence` so
that its `Domain` is pure PHP, and carries its own `Database`, `Routes`, `Config` and `Lang` directories,
loaded by its provider. It reaches the Core only through `App\Backbone\Contracts`.

Transport reacts to the Core's `AssignmentChanged` and `EmployeeChanged` events and reads people and
cards through `App\Backbone` contracts (`CredentialLookup`, `ServiceEligibility`, `EmployeeDirectory`).

## Moving the next module

1. Move its files with `git mv` into the layers, change their namespaces and every reference (full
   names and escaped strings in `app/`, `Modules/`, `routes/`, `tests/`, `database/`, `config/`,
   `bootstrap/`), and add `use` lines where a class was referenced unqualified because it shared the
   old namespace. Check each changed file; never a blind repository-wide replace.
2. Add every moved class to `legacy-class-map.php` under its real old name.
3. Create `Providers/<Name>ServiceProvider` and list it in `bootstrap/providers.php`: the morph map
   (`'App\Models\Old' => New::class` for each model), policies, event listeners, middleware aliases,
   rate limiters, console commands, and relations it attaches to Core models. Remove that wiring from
   `app/Providers` and `bootstrap/app.php`.
4. For each outside caller, add the contract it needs (an interface in `Contracts`, a final DTO in
   `Contracts\Data`, an implementation in `Application`, a binding in the provider) and switch the
   caller. Writes from other modules become owner commands. Declare any remaining read-only SQL reader
   in `ModulePublicApiTest` with its reason.
5. Set the module's `home` in `ownership.php`; update `MIGRATION.md`, this file and the
   [integration matrix](../docs/architecture/module-integration-matrix.md).
6. Check the production build's left-out paths (`scripts/release/build-production-branch.sh`).
7. `composer dump-autoload`, Pint, the architecture tests, the module's tests, the full suite.
