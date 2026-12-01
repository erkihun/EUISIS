# ADR 0051: The Administrative Court has no website of its own

- Status: accepted; built
- Date: 2026-12-01
- Deciders: product owner (the rule), engineering (what goes and what stays)

## Context

court-ms was a system of its own with a public website (home page, news,
resources, terms, user manual) and four screens to manage it: Announcements,
Landing Page, About and Terms. Since ADR 0020 the court is a module of the
system. The owner said (2026-12-01) that, being a module, the court has no
website of its own, so those four screens serve no purpose.

## Decision

1. **The four screens are removed**, with their routes, controllers and the
   "Court public site" part of the Tribunal Court menu: Announcements,
   Landing Page (slides, services, steps, FAQs, resources, metrics, footer,
   court members, user manual), About, Terms.
2. **The public pages they fed are removed too**: `/court/home`,
   `/court/news`, `/court/resources`, `/court/terms`, `/court/user-manual`.
   With the portal in the system (Flow 6), `/court` now leads to the system's
   front page instead of the court's home page.
3. **Permissions.** `court.about.manage` and `court.announcements.manage` are
   retired (catalog, Court Administrator role, and the database rows by
   migration). `court.settings.manage` stays: it shows service health on the
   court dashboard.
4. **Kept.** The hearing board shown in the court building
   (`/court/signage`), the lawyer sign-in, and the parties' portal where it is
   still open.

## Not done here, on purpose

- **No table is dropped and no row deleted.** `court_announcements`,
  `court_terms_and_conditions`, `court_about_pages`, `court_home_*` and
  `court_applicant_term_acceptances` stay, with their models. They are empty
  in the local database; a production copy of court-ms may hold content.
  Dropping them is a separate, irreversible step for the owner to order.
- **Three places still read those tables** and now have no screen that
  changes them: the hearing board shows stored announcements and the
  registry's hours, phone and address; filing a case asks the applicant to
  accept the terms *if published terms exist*, and the case print-out carries
  them; the applicant sign-in page shows an About text if one exists. With the
  tables empty none of these shows anything. If content is ever imported, it
  stays in force until removed by hand.

## Consequences

- Anything the court wants the public to read belongs on the system's own
  public site and announcements.
- The removed code is in git history (`Modules/Court/Http/Controllers/Admin/
  {Announcement,LandingPage,About,TermsAndConditions}Controller.php`,
  `PublicHomeController.php`, `TermsDisplayController.php`,
  `UserManualController.php`, and the React pages under
  `resources/js/Pages/Court/{About,Announcements,Landing,Terms,Public}`).

## Operational impact

One migration deletes the two permission rows. Tests:
`tests/Feature/Court/NoCourtWebsiteTest.php`; the tests of the removed pages
were deleted, the hearing board's tests kept.
