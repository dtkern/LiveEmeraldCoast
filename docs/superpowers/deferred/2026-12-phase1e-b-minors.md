# Phase 1E-b: deferred minors

These came from the final whole-branch review of 1E-b. None blocks the phase. Each item names the file, the problem and the fix.

## Settled by the owner

- **Map markers that drifted: numbered clusters (2026-12-23).**
  - On a phone, `spread()` pushed every pin on `/beaches` off its beach, by up to 79.5 px (about 52 miles at that zoom).
  - The owner chose numbered clusters on every map, merging only nearby markers. See `docs/superpowers/specs/2026-12-23-map-marker-clusters-design.md`. `spread()` is gone.

## Launch check

1. ✅ **Done in the pre-launch polish.** **The 14-day event window is about 6 hours short.**
   - Where: `LaunchCheck::areaData()` builds `$until` in Chicago time and passes it to a query on a UTC column. Laravel doesn't convert it.
   - Fix: `->utc()` on `$until`, with a test for an event 13 days and 23 hours out.
2. ✅ **Done in the pre-launch polish.** **One category-limited ad passes "Own ads in every slot".**
   - Where: `ownAds()` picks the category sponsor slot without categories. A fishing-only ad shows ✅ while `/eat` and `/stay` have no sponsor.
   - Fix: for that slot, require a pick for each of `eat`, `stay` and `do`, and name the uncovered pages.

## Lighthouse runner

3. **`chrome-launcher` is not declared.** `tests/Lighthouse/run.mjs` imports it, but it only arrives as a dependency of `lighthouse`. Declare it as an exact devDependency, or launch Chrome through Lighthouse's own exports.

## Tests

4. **A fishing sponsor's absence from Eat and Stay is not asserted.** The code is right. In `CategorySponsorTest`, the fishing test checks only `/things-to-do`. Add `/eat` and `/stay` assertions.

## Site and dashboard

5. ✅ **Done in the pre-launch polish.** **The hidden list heading reads "Eat places" and "Stay places".** In `resources/views/site/places/index.blade.php`, use `$heading` ("Places to eat", "Places to stay") for the sr-only h2.
6. ✅ **Done in the pre-launch polish.** **The own-ads list has no categories column.** In `HouseAdResource`, the table doesn't show which category pages an ad targets.
7. ✅ **Done in the pre-launch polish.** **A lost blank line.** In `docs/superpowers/deferred/2026-12-phase1e-a-minors.md`, the blank line before `## Site` is missing.

## Map clusters

From the final review of the cluster change (2026-12-23).

8. ✅ **Done in the pre-launch polish.** **Fixed waits after a cluster tap.** In `tests/Browser/beaches.spec.ts`, each tap waits 600 ms. The map's zoom and the plugin's transition take about 550 ms, so a loaded machine could make the tests flaky. Wait on a condition instead, for example no `.leaflet-cluster-anim` or `.leaflet-zoom-anim` left.
9. ✅ **Done in the pre-launch polish.** **Keyboard focus is lost after Enter on a cluster.** The focused circle is removed, and the next Tab goes to the zoom controls rather than the new pins. When a cluster opens from the keyboard, focus the first target inside the view once the group fires `animationend`. The list below the map stays the accessible version.
10. ✅ **Done in the pre-launch polish (see docs/manual-testing/2026-12-polish.md).** **Circles may overlap pins on real, denser pages.** The plugin groups markers on a grid and draws each circle at its markers' center, so `CLUSTER_RADIUS = 40` doesn't guarantee clearance. Only the three seeded pages are checked. Before launch, check the densest real beach pages at 390 px, or seed a dense access cluster.
11. ✅ **Done in the pre-launch polish (no change needed: a stacked pair fans out at least 28 px).** **Fanned-out pins overlap their faded circle.** At max zoom, two pins on the same point fan out about 16 px, inside the 32 px circle. Taps still work. Set `spiderfyDistanceMultiplier: 2`.
12. ✅ **Done in the pre-launch polish.** **The beach-page test clicks the first pin in the page.** After its fallback cluster tap, it uses `markers.first()`, which can sit just past the map's edge. Use the spec's `inView` helper.
13. **The spec names a "home beaches map".** There is none: `/` shows the beach access map section, which correctly says "beach accesses". Plan step 8 also said to remove `popupAnchor`, which was wrong; see the ruling in PR #5.
