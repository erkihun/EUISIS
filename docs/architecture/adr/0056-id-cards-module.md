# ADR 0056: ID cards are a module of their own

- Status: accepted; built
- Date: 2026-12-06
- Owner request (2026-12-06): "Why is ID card management not a module of its
  own?" and then: "Start, but do it as a proper modular monolith."

## Context

`Modules/ownership.php` already named `IdCards` as the owner of fourteen models
(cards, card requests, print batches and printer profiles, templates and print
snapshots, replacements, verifications, the public ID checker's codes, NFC
credentials and logs, service terminals), but the code lived in `app/`: about
125 PHP classes spread over actions, services, requests, controllers, models,
policies, observers and console commands. `Modules/MIGRATION.md` listed it
among the last to move, because eight other modules and some thirty platform
files used its classes directly.

A plain move would have left two cycles: the card code called Entitlements and
Cafeteria (the NFC API sends a verified card to a service; the terminal
registry shows the service point and cafeteria of a terminal), and both of
those modules read card records.

## Decisions

1. **The code moves to `Modules/IdCards`**, in the six layers of ADR 0016. No
   table, route name, permission name, translation key or screen changes. Old
   class names stay loadable through `Modules/legacy-class-map.php`, and the
   models keep their stored names through the morph map in
   `IdCardsServiceProvider`.

2. **Direction of dependency: services depend on cards, never the reverse.**
   The module names no other business module.

3. **The module fills the Core's credential contracts.** `CardCredentialStatus`,
   `CredentialLookup`, `CredentialVerification` and `ServiceEligibility`
   (`App\Backbone\Contracts`) are bound by `IdCardsServiceProvider` to adapters
   in `Modules\IdCards\Application\Adapters`. `CardCredentialStatus::evaluate()`
   took the card model and had no caller outside the card code; it left the
   Core contract and stays a method of the adapter.

4. **Its public API** (`Modules\IdCards\Contracts`):

   | Contract | For |
   | --- | --- |
   | `Data\CardStatus`, `CardRequestStatus`, `CardRequestType`, `IdCardTemplate` | published values (dashboards, settings, reports) |
   | `ReadModels\IdCardRecord`, `CardRequestRecord`, `CardPrintBatchRecord`, `CardVerificationRecord`, `NfcCredentialRecord`, `NfcVerificationLogRecord`, `ServiceTerminalRecord` | relations and counts in other modules and the Core employee (`activeIdCard`, `cardRequests`); every write throws |
   | `EmployeeCards` | My Portal's card summary; after a transfer: review the printed details, open a reprint request; the audit subjects of an employee's cards |
   | `NfcCardScans` | which card an NFC credential names, for attended scans (cafeteria till, transport boarding) |
   | `QrCodeImages` | QR symbols for links other modules print (feedback QR pages, employee profile) |
   | `CardVerificationLog` | owner command: the record of a card checked for a service (written by Entitlements) |
   | `MistakenRegistrationCards` | owner commands for the Core's deletion of a mistaken registration: are the cards a history; untie and remove the request and unprinted card |
   | `CardDesigns`, `CardExports` | the active card design for the browser; whether PNG export is available |
   | `TerminalServices` | **extension point**, see 5 |
   | `CheckerPageGuidance` | **extension point**: the wording around the public ID checker, see 5 |

5. **`TerminalServices` breaks the cycle.** The module registers terminals and
   verifies the card presented at one; it holds a terminal's service point and
   cafeteria as ids only. What those are, and whether the service is allowed,
   is answered through `TerminalServices`, which the application binds to
   `App\Services\ServiceTerminals\TerminalServiceRouter`. That class is the one
   place that knows both sides: meals go to `CafeteriaTerminalScan`, every other
   service to `CardServiceAuthorization` (Entitlements). `ServiceTerminal` lost
   its `provider()` relation, and Cafeteria no longer hangs `cafeteriaProvider`
   on it.

   The public ID checker shows wording kept in Public Site Management. Public
   site depends on Transfer, Transfer on Entitlements and Entitlements on
   cards, so naming `PublicSitePages` in the module closed a cycle. The
   checker asks `CheckerPageGuidance` instead, bound by the application to
   `App\Services\ServiceTerminals\IdCheckerPageGuidance`.

6. **Ownership corrections.**
   - Stay in `app/` (they use no card internals): `CardVerificationController`
     and `VerifyCardApiRequest` (the service-authorization API, which calls
     Entitlements).
   - Move into the module: `EmployeePortalNotifier` (its only notice is the
     reprint notice), `EmployeeServiceEligibilityService` and
     `CardBasedServiceEligibility` (card-based eligibility),
     `CardRequestEligibility`.
   - The reprint queue and print preparation actions left
     `EmployeePortalReviewController` for the module's `CardReprintController`;
     the route names are unchanged.

7. **Two small platform seams replace direct knowledge of card classes.**
   - `App\Support\Rbac\RoleBypassRule`: a record states what a Super Admin's
     bypass may not do. `CardRequest` implements it (nobody approves the request
     they submitted; a closed request is not reopened); the Gate no longer names
     `CardRequest`.
   - `App\Services\Integration\Events\PartnerVisibleCard`: a marker the card
     model carries, so the integration-event projector emits `id_card.*` events
     without naming the module.

8. **Audit rows never name a read model.** `WriteAuditLogAction` records the
   owner's model class when it is handed a published read model, so a card
   audited by Entitlements is stored under the same name as one audited by the
   card office.

9. **ID card settings are a page of the module** (owner, 2026-12-06: "now
   that ID cards are a module, `system-settings?tab=id_cards` is not needed;
   give it its own settings under ID Cards"). `GET/PATCH /id-cards/settings`
   (`id-cards.settings`, `id-cards.settings.update`,
   `IdCardSettingsController`, page `IdCards/Settings`), listed in the ID
   Cards menu. The stored keys (group `id_cards`), the validation rules and
   the permission `system-settings.manageIdCards` are unchanged, so no role
   and no saved value moves; someone with `system-settings.view` only reads
   the page. System Settings no longer lists the group
   (`SystemSettingsPageNav::GROUPS_EDITED_ELSEWHERE`), the route
   `system-settings.id-cards.update` is gone, and
   `/system-settings?tab=id_cards` redirects to the new page.

10. **The city and bureau names are General settings** (owner, 2026-12-06).
    `city_name_en/am` and `bureau_name_en/am` sat in the `id_cards` group, but
    the sign-in page, the sidebar and the provider portal show them too. They
    moved to the `general` group (migration
    `2026_12_06_200000_move_card_header_names_to_general_settings`, values
    kept; public keys `general.city_name_*`, `general.bureau_name_*`). A card
    template that leaves its header blank still inherits the city name. The
    bureau name is not drawn on the card, so the template editor no longer
    offers it; stored template values are left as they are.

## Consequences

- Other modules cannot change a card: they hold `IdCardRecord`, and the
  architecture tests refuse any use of the module's internals from outside.
- A new service that reads cards at a terminal is added in
  `TerminalServiceRouter`, not in the ID card module.
- Deploying: no migration. `composer dump-autoload`, `php artisan
  optimize:clear`, and drain the queue first, as for every module move.
