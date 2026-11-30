# ADR 0045: The first institution of a structure version shows the totals of everything under it

- Status: accepted; built
- Date: 2026-11-30
- Owner request (Amharic, 2026-11-30): the first institution of a structure
  version (today the Addis Ababa City Administration) is the sum of all
  institutions, not an institution of its own. Show its consolidated figures
  (number of institutions, employees, every figure of every institution), the
  same kind of data the City-wide Viewer sees, and keep it simple. Show them
  even before the structure version is approved, with a warning that it must
  be approved.

## Before

- The institution page counted only records registered directly on that
  institution. The City Administration holds none, so its page showed zeros.
- The page and the dashboard read the tree only from a published version. With
  only a draft (the local `psemsdb` has one draft and no published version),
  the City Administration had no parent, no institutions under it, and
  selecting it on the dashboard counted nothing below it.

## Decisions

1. **Which institution.** The one in the version that has institutions under
   it and none above it (`StructureTree::isRoot`). No flag to set: a new
   version works the same way.
2. **Which version.** The published version, otherwise the latest draft
   (`HierarchyVersionResolver::resolveDefault`, as ADR 0041 already does
   elsewhere). The tree is read from the version's edges, which a draft has;
   closure paths are written only on publish.
3. **Warning.** When the figures come from a draft, the institution page and
   the dashboard say that version "…" is not approved yet and must be approved
   for the figures to be official, with a link to the version for those who
   may open it.
4. **What the page shows.** The same statistics block as every institution,
   counted over the whole tree: units, positions (held and vacant), employees
   by status, ID cards, users in scope, the number of institutions under it,
   and a table with one row per institution directly under it carrying its
   whole branch (a sub-city row includes its woredas). A button opens the
   dashboard filtered to it, which is the City-wide Viewer's dashboard for the
   same set of institutions. Each record is counted once, at the institution it
   belongs to.
5. **Lists.** The position registry, the position status page and the
   employee list, filtered by the first institution, list every record under
   it (`StructureTree::listFilterIds`); filtered by any other institution they
   keep to that institution's own records, as before.
6. **Cost.** The totals are grouped counts over the tree's institutions,
   shared for five minutes (`Cache::flexible`, like the dashboard figures).

## Not changed

- Access scoping still uses only the published version's closure paths; a
  draft never widens what a scoped user may see. On the dashboard the draft
  tree is intersected with the institutions the viewer may already see.
- Records can still be registered on the first institution; blocking that was
  discussed and left for later.

## Security impact

No new access. Totals only, no person-level data. The draft tree only groups
institutions the viewer can already open.
