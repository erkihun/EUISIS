# ADR 0043: Committee work in My Portal

- Status: accepted; built
- Date: 2026-11-29
- Owner request (Amharic, 2026-11-29): an employee who also sits on a
  committee — for example chairperson or member of the grievance committee —
  must do that committee work from My Portal with their own account; their
  profile must show the membership; and when a committee is set up and
  approved they must be told in the system, by email or by SMS.
- Decisions below were taken under the owner's standing delegation of rule
  choices (2026-10-25), integrity first.

## Before

A seat on a committee (`grievance_committee_members`) put the employee on the
panel of the committee's cases, but every case action also needed a system
role: Grievance Committee Member / Writer / Chairperson, or Disciplinary
Committee Member. An employee whose account held only the Employee role was
on the panel and could do nothing; nobody told members they had been named;
the profile said nothing about committees.

## Decisions

1. **A serving seat gives the committee role's work.** While a member's term
   is serving (status active, inside its dates) on a committee that is active,
   the member's account is treated as holding the permissions of the matching
   committee role:

   | Committee type | Seat role | Permissions (as the system role) |
   | --- | --- | --- |
   | Grievance | Chairperson | `GrievanceRoles::COMMITTEE_CHAIR_PERMISSIONS` |
   | Grievance | Writer (secretary) | `GrievanceRoles::COMMITTEE_WRITER_PERMISSIONS` |
   | Grievance | Member | `GrievanceRoles::COMMITTEE_MEMBER_PERMISSIONS` |
   | Disciplinary | any | `DisciplineRoles::COMMITTEE_MEMBER_PERMISSIONS` |

   `dashboard.view` is never given by a seat: the staff dashboard shows
   organization-wide figures. Tribunal and EPMS panels keep their own rules
   and get nothing from this.

   This is done with one `Gate::before` in the Grievance module (the owner of
   committees), backed by `Modules\Grievance\Contracts\CommitteeSeats`; the
   Discipline module states its row through `grantForType` so the modules
   keep no dependency cycle. No role rows are written, so nothing has to be
   revoked when a term ends: the next request simply no longer has the
   permission. The permissions shared with the browser include the derived
   ones, so menus match the gate.

   *Why not assign the system role automatically?* Roles are scoped (ADR
   0003) and may also be granted by hand; an automatic grant would need scope
   rows and a record of which grant came from which seat, and ending a term
   could strip a role somebody gave on purpose. Deriving from the seat keeps
   one source of truth: the committee register.

   *Why this does not widen access:* the permissions only make the member
   eligible, exactly as the role does. Every case still needs the member's own
   active, non-recused seat on that case's panel
   (`GrievanceCaseAccessService`, `DisciplinaryCaseAccess`); the complainant,
   the respondent and the accused never handle their own case. It also holds
   whatever role is active in the role switcher, because a seat is not a role.

2. **My Portal → My Committees** (`/my-portal/committees`,
   `employee.committees`) lists the signed-in employee's seats (serving first,
   then earlier terms) and the open cases now before them: grievance cases at
   a committee panel they sit on, and disciplinary cases where they hold a
   seat. Each case opens in its existing workspace; the seat decides what they
   can do there. The page shows only the signed-in person's own seats and
   takes no employee id. The menu item shows to accounts holding a committee
   permission, which every serving seat gives.

3. **My Profile shows committee memberships** in a block under the employee
   details (only when there is at least one term), with a link to My
   Committees.

4. **Members are told** (`CommitteeMembershipNotifier`):

   | Event | Notice |
   | --- | --- |
   | Member registered on a committee awaiting approval | named, will be told on approval |
   | Member registered on an active committee, or given a new role on it | appointed |
   | Committee approved | every member serving that day: approved, your role |
   | Term ended | term ended |

   Channels follow the platform notification switches: in the system
   (database) when on, email when on and the account has an address, SMS when
   SMS notifications are on, a gateway is configured and the employee record
   has a phone. Notices carry the committee's name and the member's role,
   never case content, and are sent after the change commits. An employee with
   no sign-in account can still get the SMS.

## Consequences

- Members no longer need a committee system role; existing role grants keep
  working unchanged.
- The gate runs one small query per request for an employee-linked user
  (their serving seats), remembered for that request.
- Not done: a separate copy of the case workspace inside the My Portal
  layout. The work opens in the case workspace that staff already use, so the
  rules and screens stay one.
