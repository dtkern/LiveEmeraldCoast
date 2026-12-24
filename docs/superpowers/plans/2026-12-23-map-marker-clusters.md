# Map Marker Clusters Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the marker spreading from 1E-b with numbered clusters, so every pin is drawn on its own spot and pins that would touch merge into one tappable circle.

**Architecture:**
- `resources/js/map.js` puts each map's markers into one `L.markerClusterGroup`, with a 32 px navy cluster icon that carries an accessible name. `spread()` and its popup-offset code go.
- The map Blade component gains a `clusterNoun` prop, written as `data-cluster-noun`, so a cluster can say "26 beaches here. Zoom in."

**Tech Stack:** Leaflet 1.9, leaflet.markercluster 1.5.3, Vite, Tailwind 4, Blade, Pest, Playwright, Lighthouse.

**Spec:** `docs/superpowers/specs/2026-12-23-map-marker-clusters-design.md`

## Global Constraints

- **Branch.** Work on `phase-1e-b-sponsor-lighthouse-launch`, which is PR #5.
- **Dependency.** `leaflet.markercluster` is pinned exactly to `1.5.3` in `dependencies`. Import only `MarkerCluster.css`, not `MarkerCluster.Default.css`.
- **Sizes and look.**
  - Markers stay 24 px, anchored at their point (`iconAnchor: [12, 12]`), with Leaflet's default popup offset.
  - Cluster icons are 32 px, with `maxClusterRadius: 32`.
  - Cluster style is a navy `#0c2d3a` circle, a 3 px foam `#a8ece3` border, a white bold count and the marker's shadow, in class `lec-cluster`.
- **Cluster behaviour.** `zoomToBoundsOnClick: true`, `spiderfyOnMaxZoom: true`, `showCoverageOnHover: false`, and `animate: false` under `prefers-reduced-motion: reduce`.
- **Cluster name.**
  - Exactly `"{count} {noun} here. Zoom in."`, as both `aria-label` and `title`.
  - The noun is "beaches" on `/beaches`, "beach accesses" in the beach access map section, and "places" by default (place and event pages).
- **Approved test changes (owner, 2026-12-23).**
  - "map markers are at least 24 px" and "map markers never overlap" cover `.lec-marker, .lec-cluster`.
  - The beach-page test's `toHaveCount(cardCount)` becomes "single pins plus cluster counts equal the cards".
  - "a moved marker's popup points at the marker that was tapped" is removed.
  - No other test may be weakened.
- **Commands.** Every PHP command runs in the container. Run `vendor/bin/pint --dirty` after PHP changes.
- **Builds and browser runs.**
  - After a JS/CSS change, build with `docker compose --profile e2e run --rm playwright npm run build`.
  - Run browser checks after `docker compose exec app php artisan lec:browser:seed`.
  - Warm `/admin/login` and `/account/login` with curl before Playwright.

## Review Focus

1. **Reduced motion.** A visitor who turns motion off gets no cluster animation when tapping a circle. Pinned by the "clusters don't animate when motion is reduced" test in Task 1.
2. **Single-marker maps.** A place or event page draws its one pin and no circle. Pinned by the "a single-pin map draws its pin and no cluster" test in Task 1.
3. **Zooming back out.** After zooming in and out, the circles re-merge and still never overlap. Pinned by the "zooming in and back out keeps every target clear" test in Task 1.
4. **Pins from a split circle.** A pin that appears after a circle splits opens its own popup with its directions link. Pinned by the "a cluster shows how many it holds and zooms in when tapped" test in Task 1.
5. **Same-point pins.** Pins on exactly the same point fan out at max zoom (`spiderfyOnMaxZoom`). The seed has no such pair, so the final reviewer checks the option is set. There is no browser test.

---

### Task 1: Numbered clusters on every map

**Files:**
- Modify:
  - `package.json` and `package-lock.json` (the dependency)
  - `resources/views/components/site/map.blade.php` (the `clusterNoun` prop)
  - `resources/views/site/beaches/index.blade.php` (`cluster-noun="beaches"`)
  - `resources/views/site/sections/beach_access_map/map.blade.php` (`cluster-noun="beach accesses"`)
  - `resources/js/map.js`
  - `resources/css/site.css` (`.lec-cluster`)
- Test:
  - `tests/Feature/Site/MapComponentTest.php`
  - `tests/Feature/Site/BeachIndexTest.php`
  - `tests/Feature/Content/BeachAccessMapSectionTest.php`
  - `tests/Browser/beaches.spec.ts`
  - `tests/Browser/places.spec.ts`

**Interfaces:**
- Produces:
  - Blade `<x-site.map … cluster-noun="…">`, rendering `data-cluster-noun="…"`, default `places`.
  - In `map.js`, the private `clusterIcon(cluster: L.MarkerCluster, noun: string): L.DivIcon`.
  - DOM classes `.lec-marker` (single pin) and `.lec-cluster` (circle, its text is the count).

- [ ] **Step 1: Write the failing Pest tests**

In `MapComponentTest.php`:
```php
it('names what its clusters hold, places by default', function (): void {
    expect(Blade::render('<x-site.map label="Test" :lat="30.4" :lng="-86.5" list="x" />'))->toContain('data-cluster-noun="places"');
    expect(Blade::render('<x-site.map label="Test" :lat="30.4" :lng="-86.5" list="x" cluster-noun="beaches" />'))->toContain('data-cluster-noun="beaches"');
});
```

In `BeachIndexTest.php`, a new test "calls the map's clusters beaches":
- Do the same setup as the existing map test.
- `get('/beaches')->assertSee('data-cluster-noun="beaches"', false)`.

In `BeachAccessMapSectionTest.php`, a new test "calls the access map's clusters beach accesses":
- `renderLiveSection('beach_access_map', 'map', ['beach_id' => $beach->id])` contains `data-cluster-noun="beach accesses"`.

- [ ] **Step 2: Run them and watch them fail**

Run: `docker compose exec app php artisan test --compact --filter='names what its clusters hold|calls the map|calls the access map'`
Expected: 3 FAIL, because `data-cluster-noun` is missing.

- [ ] **Step 3: Add the `clusterNoun` prop**

- In the component, add `'clusterNoun' => 'places'` to `@props`, written as `data-cluster-noun="{{ $clusterNoun }}"`. Mention it in the component's comment.
- Pass `cluster-noun` from the two views.

- [ ] **Step 4: Run the Pest tests**

Run: `docker compose exec app php artisan test --compact --filter='Map|BeachIndex|BeachAccessMap'`
Expected: PASS.

- [ ] **Step 5: Change and write the Playwright tests in `beaches.spec.ts`**

Helpers in the spec:
- `clusterCounts(page)` gives the integer texts of the visible `.lec-cluster`.
- `expectNoOverlap(page, label)` is the existing pairwise box check, over `.lec-marker, .lec-cluster`.

Changed (approved):
- **"map markers are at least 24 px".** The locator is `.lec-marker, .lec-cluster`.
- **"map markers never overlap, so each keeps its 24 px target".** Same paths, locator `.lec-marker, .lec-cluster`, through `expectNoOverlap`.
- **Beach-page test.**
  - Replace `expect(markers).toHaveCount(cardCount)` with `expect(await page.locator('.lec-marker').count() + sum(clusterCounts)).toBe(cardCount)`, scoped to the map.
  - Before `markers.first().click()`, if the map shows no `.lec-marker`, click the first `.lec-cluster` and wait for one. Then click `.lec-marker` first.

Removed (approved):
- "a moved marker's popup points at the marker that was tapped".

New tests:
- **"every pin sits on its own spot".**
  - Paths `/`, `/beaches` and `/beaches/navarre-beach`. Wait 400 ms after the first marker shows.
  - Every `.lec-marker` has `style.marginLeft === '-12px'` and `style.marginTop === '-12px'`.
- **"a cluster shows how many it holds and zooms in when tapped".** On `/beaches`:
  - The first `.lec-cluster` has an integer text n ≥ 2.
  - Its accessible name is `${n} beaches here. Zoom in.` (`toHaveAttribute('aria-label', …)` and `title`).
  - Record `.lec-marker, .lec-cluster` count c. Click the cluster and wait 600 ms. The count is now > c.
  - Click the first `.lec-marker`. Its `.leaflet-popup` holds a link.
- **"a cluster opens from the keyboard".** On `/beaches`:
  - Focus the first `.lec-cluster` (`.focus()`), press Enter and wait 600 ms.
  - The `.lec-marker, .lec-cluster` count rose.
- **"zooming in and back out keeps every target clear".** On `/beaches`:
  - Click the first cluster and wait 600 ms.
  - Click `.leaflet-control-zoom-out` as many times as it took to zoom in, at least once, waiting 600 ms each time.
  - `expectNoOverlap(page, 'after zoom out')`.
- **"clusters don't animate when motion is reduced".**
  - `page.emulateMedia({ reducedMotion: 'reduce' })` before `goto('/beaches')`.
  - Click the first cluster. Immediately after, `.leaflet-cluster-anim` has count 0.

In `places.spec.ts`, a new test **"a single-pin map draws its pin and no cluster"**:
- Use the same place page as the existing map test.
- The map has 1 `.lec-marker` and 0 `.lec-cluster`, and `style.marginLeft` is `-12px`.

- [ ] **Step 6: Run the browser tests and watch the new ones fail**

Run: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test beaches places`
Expected:
- FAIL: "every pin sits on its own spot", the four cluster tests and the beach-page test, because there are no `.lec-cluster` and the margins are spread.
- PASS: "a single-pin map…", which is already true, so it guards against regression.

- [ ] **Step 7: Add the dependency**

Run: `docker compose --profile e2e run --rm --entrypoint "" playwright npm install --save-exact leaflet.markercluster@1.5.3`
Expected: `package.json` `dependencies` has `"leaflet.markercluster": "1.5.3"`, and the lock file is updated.

- [ ] **Step 8: Cluster the markers in `map.js` and style `.lec-cluster`**

`map.js`:
- **Loading the plugin.** The plugin is UMD and reads a global `L`. Set `window.L = L` in a tiny module `resources/js/leaflet.js` (`import L from 'leaflet'; window.L = L; export default L;`). Then `map.js` imports `./leaflet.js`, `leaflet.markercluster` and `leaflet.markercluster/dist/MarkerCluster.css`, in that order.
- **Building the group.** Markers are created as today, minus the spread. Add them to `L.markerClusterGroup({ maxClusterRadius: 32, showCoverageOnHover: false, zoomToBoundsOnClick: true, spiderfyOnMaxZoom: true, animate: !matchMedia('(prefers-reduced-motion: reduce)').matches, iconCreateFunction: (cluster) => clusterIcon(cluster, noun) })`. The noun is `element.dataset.clusterNoun || 'places'`. Add the group to the map.
- **`clusterIcon`.** Returns `L.divIcon({ className: 'lec-cluster', html: <the count as text>, iconSize: [32, 32] })`. Its `createIcon` is wrapped so the element gets `aria-label` and `title`: `"{count} {noun} here. Zoom in."`.
- **Removals.** Remove `spread()`, `MARKER_GAP`, the `zoomend viewreset` handler and `popupAnchor` (back to the default). Update the doc comments.
- **Fitting the view.** `fitBounds` stays as it is.

`site.css`, next to `.lec-marker`:
- `.lec-cluster` with `@apply flex items-center justify-center rounded-full border-[3px] border-foam bg-navy text-sm font-bold text-white shadow-md;`.

- [ ] **Step 9: Build and run the browser tests**

Run: `docker compose --profile e2e run --rm playwright npm run build && docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test beaches places`
Expected: all PASS, in both projects.

If the overlap check fails on a seeded page:
- Raise `maxClusterRadius`, never shrink the icons.
- Ledger it as a ruling.

- [ ] **Step 10: Commit**

```bash
git add package.json package-lock.json resources/js/leaflet.js resources/js/map.js resources/css/site.css resources/views/components/site/map.blade.php resources/views/site/beaches/index.blade.php resources/views/site/sections/beach_access_map/map.blade.php tests/Feature/Site/MapComponentTest.php tests/Feature/Site/BeachIndexTest.php tests/Feature/Content/BeachAccessMapSectionTest.php tests/Browser/beaches.spec.ts tests/Browser/places.spec.ts
git commit -m "feat(maps): numbered clusters instead of spread markers, every pin on its own spot"
```

### Task 2: Docs and the gate

**Files:**
- Modify:
  - `docs/superpowers/deferred/2026-12-phase1e-b-minors.md`
  - `docs/manual-testing/2026-12-phase1e-b.md`

**Interfaces:**
- Consumes: the `.lec-cluster` behaviour from Task 1.

- [ ] **Step 1: Update the deferred file**

- Mark the owner decision "clusters or drift" as settled: clusters, on 2026-12-23, per the design.
- Remove the minor about `spread()` cost and snapping.

- [ ] **Step 2: Manual check on a phone width**

In Chrome at about 400 px wide, on `/beaches` and `/beaches/navarre-beach`:
1. Circles show counts.
2. A tap zooms in.
3. A single pin's popup opens.
4. Zooming out re-merges the pins.

Replace the drift note in `docs/manual-testing/2026-12-phase1e-b.md` with this check and its result.

- [ ] **Step 3: Run the gate**

- Pest with coverage: `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95`. Expected: pass, ≥ 95.
- Larastan: `docker compose exec app vendor/bin/phpstan analyse`. Expected: no errors.
- Pint: `docker compose exec app vendor/bin/pint --test`. Expected: pass.
- Playwright: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test`. Expected: all pass, with the same skips as before.
- Lighthouse: `docker compose --profile e2e run --rm playwright npm run lighthouse`. Expected: no failures (≥ 90 performance, 100 for the rest).
- Node checks: `docker compose --profile e2e run --rm playwright npm run test:lighthouse`. Expected: pass.

- [ ] **Step 4: Commit**

```bash
git add docs/superpowers/deferred/2026-12-phase1e-b-minors.md docs/manual-testing/2026-12-phase1e-b.md
git commit -m "docs: clusters settle the marker drift decision; manual check"
```
