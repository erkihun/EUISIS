# Executive Situation Room — Wall Mode

A full-screen display for an operations room (`/situation-room/wall`,
grant `situation_room.wall_mode` + `situation_room.view`).

* **Aggregates only.** The server builds the wall from every category the
  account may see except Data Quality, Communication and Critical Attention
  (the first two are about how the system is kept and used; the alert rules
  are on the side rail). Per category it keeps the headline figures and up
  to four charts. Tables and every `*_employees` panel are dropped **on the
  server**, whatever the account's grants. Tested in
  `SituationRoomActionsAndExportsTest`.
* **One board, no screens (2026-12-02 redesign).** Everything is on one page,
  grouped so that figures of different areas never share a card:
  * across the top, the city-wide headline figures;
  * the **command lane**: what needs attention (in words), how the public's
    voice was answered (received, closed, still open, share closed in its
    colour band), this period against the last, and the city-wide trend charts;
  * one **lane per area of the room** (people and structure, community voice,
    operations, governance), each in its own colour. A lane holds its own
    full-width tiles first, aligned across lanes, followed by its charts.
    Each tile shows that area's two leading figures (four in the expanded
    final tile of an odd-sized lane). A tile with something
    recorded is lit in the lane's colour.
  Only the chart slots turn, each through the charts of its own lane, and each
  chart names the area it belongs to. A chart with nothing but zeros is left
  out; a zero figure is drawn quietly so what has happened stands out; a figure
  that only says "not configured" is not drawn.
* **Look.** The wall follows the app's theme and has its own surface in each
  (`.sr-wall` and `.dark .sr-wall` in `app.css`): navy cards in dark, white
  cards on a cool blue-white board in light, with clear section borders, rings
  for shares and filled trend charts. Colours that cannot come from CSS (chart
  series, area accents, bands) are two palettes in `Wall.tsx` (`PALETTES`),
  chosen by `useDocumentTheme`; write new wall colours with the `--wall-*`
  variables, never `text-white` or a fixed dark hex. Inter and Noto Sans Ethiopic keep figures
  and Amharic labels legible. Horizontal charts put labels above their bars
  and values beside them; the number of visible rows follows the available
  height, with a count of the rows shown. The header carries the same theme menu as every other page
  (`ThemeToggle`).
* **Period.** Today, week, month, quarter or year, switched from the header.
* **Scale.** The board is designed at 1920 x 1080 and zoomed as a whole to the
  display (`useFrame` in `Wall.tsx`): one to one on full HD, twice the size on
  4K. A window under 1700 x 900 gets an ordinary scrolling page instead. The
  number of chart slots in a lane follows the height left under its area cards
  (`slotsFor`).
* **Scope.** The wall shows the signed-in account's scope (optionally focused
  with `?organization_id=`), like any other page. Use a dedicated account whose
  scope matches the room the screen is in.
* **Rotation and refresh.** The chart slots turn every `wall_rotation_seconds`
  (default 30); the figures reload every `wall_refresh_seconds` (default 300)
  as a partial reload — no full page reload, no flicker. The footer shows when
  the figures were computed.
* **Controls.** Previous / next chart, pause (also Space, ← →), full screen,
  language, exit. Large type, no sidebar.
* **Nothing stored in the browser** beyond the existing language preference.
* Small-group rule applies as everywhere else.

## Kiosk setup

1. Create a user with `situation_room.view` + `situation_room.wall_mode` and the
   category grants to display, scoped to the organization the room covers.
2. Sign in on the display, open Wall Mode, press **Full screen**.
3. Session timeouts follow the security settings; plan re-authentication for
   long-running displays.

## Open points

- **D8: kiosk session.** The user session times out as it does everywhere.
  A display account with a longer session, or a signed display link, needs a
  decision. Neither is built.
- The Community Voice view no longer has a wall of its own: its KPIs, trend
  and breakdowns appear on this wall through the Public Complaints, Public
  Feedback and Tip-offs screens, so there is one wall to configure and audit.
