# Map marker clusters — design

Short design for a small change on the 1E-b branch (PR #5), before merge.

## Why

To pass the 24 px target-size check, 1E-b pushes overlapping markers apart (`spread()` in `resources/js/map.js`). On a phone this puts every pin on the `/beaches` overview off its beach. The farthest is 79.5 px, about 52 miles at that zoom, and the median is 33 px. On a beach page an access pin can land on the wrong street. A pin must sit on its own spot.

## Decided by the owner

- Numbered clusters replace the spreading, on every map.
- Tight grouping: only markers that would touch merge. Everything else stays its own pin.
- Built with Leaflet.markercluster.

## Approaches considered

1. **Leaflet.markercluster (picked).**
   - The Leaflet project's cluster plugin: zoom on tap, animated splitting, a fan-out for markers on the same point at max zoom, and keyboard-reachable cluster icons.
   - Costs about 10 KB on map pages.
   - Its last release was in 2021; it works with Leaflet 1.9.
2. **Our own grouping in `map.js`.**
   - No dependency.
   - We would build the fan-out, keyboard handling and zoom on tap ourselves, without animation, and carry more code and tests.
3. **Supercluster plus our own drawing.**
   - Built for thousands of points, which the site never has.
   - The most code of the three.

## Design

- **Dependency.** Add `leaflet.markercluster` (exact version, 1.5.3) to `dependencies`.
  - Import it in `map.js`, which `site.js` already loads only on pages with a map.
  - Import its `MarkerCluster.css` (animations) but not `MarkerCluster.Default.css`.
- **Markers.**
  - Each marker is unchanged: 24 px, on its point, with its title, alt, keyboard focus and popup. The popup uses Leaflet's default offset again.
  - Markers go into one `L.markerClusterGroup` per map instead of straight onto the map.
  - `spread()`, `MARKER_GAP`, the popup offset code and the `zoomend` handler are removed.
- **Grouping (my call).**
  - Cluster icons are 32 px circles, so they can hold two digits.
  - `maxClusterRadius` is 32, so markers merge only when the circles would touch.
  - The no-overlap browser test decides whether that is enough. If seeded pages still overlap, raise the radius; don't shrink the targets.
- **Tap.**
  - A cluster zooms to its markers (`zoomToBoundsOnClick`).
  - At max zoom it fans out (`spiderfyOnMaxZoom`).
  - No coverage polygon on hover (`showCoverageOnHover: false`).
- **Motion.** Animations are off under `prefers-reduced-motion` (`animate: false`).
- **Look (my call).**
  - A navy `#0c2d3a` circle with a 3 px foam `#a8ece3` border, a white bold count, and the marker's shadow, matching the mockup the owner saw.
  - Class `lec-cluster` in `resources/css/site.css`, next to `.lec-marker`.
- **Name (my call).**
  - Each cluster icon gets an `aria-label` and a `title` such as "26 beaches here. Zoom in."
  - The noun comes from a new `data-cluster-noun` on the map element, set by each view: "beaches" on `/beaches` and the home beaches map, "beach accesses" on a beach page, and "places" by default.
  - Enter on a focused cluster zooms in, like a tap.
- **Out of scope.**
  - Lists, popups, tiles, place and event maps. Those have one marker; they go through the cluster group like every map, and one marker never clusters.
  - Any server or PHP change other than the views' `data-cluster-noun`.

## Must not happen

- A pin drawn away from its point.
- A cluster you can't open with the keyboard.
- Lighthouse below 90 / 100 / 100 / 100 on any audited page.
- Serious or critical axe violations.

## Tests

Pest:
- The map component and views render `data-cluster-noun`.

Playwright, in `tests/Browser/beaches.spec.ts`:
- **New: "every pin sits on its own spot".** On `/`, `/beaches` and `/beaches/navarre-beach`, each `.lec-marker` has its default anchor margins, so it is drawn on its point.
- **New: "a cluster shows how many it holds and zooms in when tapped".** On phone `/beaches`, a `.lec-cluster` shows a number. Its accessible name is "N beaches here. Zoom in." Tapping it raises the map's zoom and shows more icons than before.
- **New: keyboard.** Focus a cluster and press Enter; the map zooms in.
- **Changed (needs owner approval): "map markers are at least 24 px"** and **"map markers never overlap"** cover `.lec-marker` and `.lec-cluster` together.
- **Changed (needs owner approval):** the beach-page test's `markers toHaveCount(cardCount)` becomes "single pins plus the numbers on the clusters equal the access cards". On a phone, the accesses partly merge at the fitted zoom.
- **Removed (needs owner approval):** "a moved marker's popup points at the marker that was tapped". Markers no longer move, so the behavior it tests is gone.

Gates:
- Pest, Larastan, Pint, the whole Playwright suite, and Lighthouse as a phone after `lec:browser:seed`.

## Docs

- `docs/superpowers/deferred/2026-12-phase1e-b-minors.md`: the clustering-versus-drift owner decision is settled as clusters. Drop the `spread()` cost minor.
- `docs/manual-testing/2026-12-phase1e-b.md`: replace the drift note with a cluster check on a phone.
