# Phase 1E-b: deferred minors

These came from the final whole-branch review of 1E-b. None blocks the phase. Each item names the file, the problem and the fix.

## Settled by the owner

- **Map markers that drifted: numbered clusters (2026-12-23).**
  - On a phone, `spread()` pushed every pin on `/beaches` off its beach, by up to 79.5 px (about 52 miles at that zoom).
  - The owner chose numbered clusters on every map, merging only nearby markers. See `docs/superpowers/specs/2026-12-23-map-marker-clusters-design.md`. `spread()` is gone.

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
6. **The own-ads list has no categories column.** In `HouseAdResource`, the table doesn't show which category pages an ad targets.
7. **A lost blank line.** In `docs/superpowers/deferred/2026-12-phase1e-a-minors.md`, the blank line before `## Site` is missing.
