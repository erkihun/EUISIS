# ADR 0041: A Super Admin may return the published structure version to draft

- Status: accepted; built
- Date: 2026-11-29
- Owner request: "give access for super admin to የፀደቀን መዋቅር ስሪት መልሶ ረቂቅ ማድረግ"
  (returning the approved structure version to draft).

## Context

A hierarchy (structure) version is `draft`, `published` or `archived`. Publishing
is the approval: it records `approved_by` and `approval_date`, archives the
version in force and closes it the day before the new one takes effect. Until
now nothing could undo a publication, so a version published by mistake or too
early stayed in force.

## Decision (taken by default under the delegated-decisions rule)

1. **Who:** only the Super Admin role, checked by role in the request and the
   action (not a new permission, so no other role receives it through the
   default role catalog). City Admin and others get 403.
2. **What:** only the version that is `published`. It becomes `draft` again;
   `approved_by` and `approval_date` are cleared, so it must be published again.
3. **The structure in force:** the version this one replaced is put back in
   force (`published`, `effective_to` cleared). It is found as the archived
   version with an approval date whose `effective_to` is the day before this
   version's `effective_from`. A draft archived by hand has no approval date and
   is never brought back. With no such version nothing is published, and
   `HierarchyVersionResolver` falls back to the latest draft, as before the
   first publication.
4. **Record:** an audit row `hierarchy_version_returned_to_draft` on the
   returned version, and a `hierarchy_version_updated` row on the restored one.
   The organization scope cache is cleared.

## Not done

- No integration event is sent: partners that consumed
  `hierarchy_version.published` are not told the version left force. Adding an
  event changes the partner catalog (`EventCatalog`) and is left for when a
  partner needs it.
- Closure paths of the returned version are kept; publishing rebuilds them.

## Code

`App\Actions\Organizations\ReturnHierarchyVersionToDraftAction`,
`ReturnHierarchyVersionToDraftRequest`, route `hierarchy-versions.return-to-draft`,
button on `HierarchyVersions/Show`, test
`tests/Feature/HierarchyVersions/HierarchyVersionReturnToDraftTest.php`.
