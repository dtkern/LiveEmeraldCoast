# Phase 1E-b: deferred minors

These came from the final whole-branch review of 1E-b. None blocks the phase. Each item names the file, the problem and the fix.

## For the owner to decide

- **Map markers that drift, or numbered clusters.**
  - On a phone, the coast-wide map on `/beaches` fits 37 beaches into about 350 px. To keep every marker a separate 24 px tap target (WCAG 2.5.8, which Lighthouse's accessibility score requires), `spread()` in `resources/js/map.js` moves overlapping markers apart. At that zoom it moves them by up to about 60 px, so some sit off the coastline. Zoomed in, the shift is a few pixels. Popups follow the moved marker.
  - The common alternative: group nearby markers into one numbered bubble that zooms in when tapped. That changes "one marker per beach access" on the beach pages, which a browser test pins today.

## Launch check

1. **The 14-day event window is about 6 hours short.**
   - Where: `LaunchCheck::areaData()` builds `$until` in Chicago time and passes it to a query on a UTC column. Laravel doesn't convert it.
   - Fix: `->utc()` on `$until`, with a test for an event 13 days and 23 hours out.
2. **One category-limited ad passes "Own ads in every slot".**
   - Where: `ownAds()` picks the category sponsor slot without categories. A fishing-only ad shows ✅ while `/eat` and `/stay` have no sponsor.
   - Fix: for that slot, require a pick for each of `eat`, `stay` and `do`, and name the uncovered pages.

## Lighthouse runner

3. **`chrome-launcher` is not declared.** `tests/Lighthouse/run.mjs` imports it, but it only arrives as a dependency of `lighthouse`. Declare it as an exact devDependency, or launch Chrome through Lighthouse's own exports.

## Tests

4. **A fishing sponsor's absence from Eat and Stay is not asserted.** The code is right. In `CategorySponsorTest`, the fishing test checks only `/things-to-do`. Add `/eat` and `/stay` assertions.

## Site and dashboard

5. **The hidden list heading reads "Eat places" and "Stay places".** In `resources/views/site/places/index.blade.php`, use `$heading` ("Places to eat", "Places to stay") for the sr-only h2.
6. **The cost of `spread()` on big maps.** It runs up to 200 passes over every pair of markers on each zoom. That's fine for 37 beaches but would be slow with hundreds. During a zoom animation, markers keep their old offsets, then snap into place at the end.
7. **The own-ads list has no categories column.** In `HouseAdResource`, the table doesn't show which category pages an ad targets.
8. **A lost blank line.** In `docs/superpowers/deferred/2026-12-phase1e-a-minors.md`, the blank line before `## Site` is missing.
