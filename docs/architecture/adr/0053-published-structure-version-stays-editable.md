# ADR 0053: A published structure version stays editable

- Status: accepted; built
- Date: 2026-12-02
- Owner request: the publish confirmation said «ይፋ የሆኑ ስሪቶች ለሪፖርት ይውላሉ፤ በቀጥታ
  ማስተካከል አይቻልም።» and the owner asked that a version can still be edited after
  it is published.

## Context

A hierarchy (structure) version is `draft`, `published` or `archived`. Until now
only a draft could be changed: the policy, the form requests, the actions and
the screens all checked `status === draft`. To correct the structure in force a
Super Admin had to send it back to draft (ADR 0041), which takes it out of force,
or a new draft had to be copied, changed and published.

## Decision

1. **A draft and the published version are editable; an archived version is
   not.** `HierarchyVersionStatus::isEditable()` is the one rule. An archived
   version is history and has a snapshot (`archive_snapshot`), so it stays as
   recorded.
2. **Who:** unchanged. Details need `hierarchy-versions.update`; the tree needs
   `hierarchy-versions.manageTree` plus the `organization-edges.*` permission of
   the action. No role gains or loses anything. Publishing and archiving still
   take a draft only.
3. **Record:** unchanged. Every edit writes its audit row
   (`hierarchy_version_updated`, `hierarchy_relation_created`,
   `hierarchy_relation_updated`, `hierarchy_relation_removed`) with old and new
   values. The version keeps `approved_by` and `approval_date` of its
   publication; it is not approved again.
4. **Reports and scope stay correct.** Scope, roll-ups and reports read the
   closure paths of the published version. They were built only at publication,
   so they are now rebuilt, in the same transaction, after every link added,
   changed or removed on the published version
   (`HierarchyClosureBuilder`, shared with the publish action), and the scope
   cache is cleared.
5. **The checks made at publication also hold for each edit.** Duplicate links,
   circular links and the organization-type rule were already checked on every
   edit. One more is added for the published version: a link cannot be removed
   or changed when that would leave an active organization out of the tree (and
   out of every administrator's scope). The organization is placed under another
   parent first, or archived or merged.
6. **Dates.** When the start date of the published version is moved, the closing
   date of the version it replaced moves with it (the day before), with its own
   audit row, so the periods never overlap and "return to draft" still finds the
   version to bring back. The start date cannot move to before the replaced
   version began.

## Replaces

- The draft-only rule for editing. ADR 0041 (return to draft) stays: it is now
  for withdrawing a version, not the only way to correct one.
- ADR 0006 point 10 speaks of the standalone Core platform screens and is not
  changed by this.

## Not done

- No integration event is sent for an edit of the published version. Partners
  receive `hierarchy_version.published` once; adding an event changes the
  partner catalog (`EventCatalog`) and is left for when a partner needs it.
- No second approval of an edit. If the owner later wants edits of the published
  structure to be approved, that is a change-request workflow, not this rule.

## Code

`App\Enums\HierarchyVersionStatus::isEditable`, `HierarchyVersionPolicy`,
`OrganizationEdgePolicy`, `UpdateHierarchyVersionRequest`, the three
`*OrganizationEdgeRequest` classes, `UpdateHierarchyVersionAction`,
`OrganizationTreeService` (`assertEditableVersion`,
`assertNoActiveOrganizationLeavesPublishedTree`, `refreshPublishedTree`),
`App\Services\Hierarchy\HierarchyClosureBuilder`, the tree node permissions in
`OrganizationScopeService` and `HierarchyTreeService`, confirmation text
`confirmations.publishedVersionsStayEditable`, tests in
`tests/Feature/HierarchyVersionCrudTest.php`.
