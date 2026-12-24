# Polish Before Launch Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fix the deferred minors from Phases 1A–1E-b that a visitor or the owner would notice, or that make the launch less safe, before LiveEmeraldCoast.com goes public.

**Architecture:** Small, independent fixes across the existing layers. No new models. One new column (`events.time_tba`) and one new sitemap source. Each fix starts with a test that fails on `main`.

**Tech Stack:** Laravel 13, Filament 5, Pest 4, Playwright, Leaflet 1.9.4 + leaflet.markercluster 1.5.3.

**Spec:** the deferred-minor files in `docs/superpowers/deferred/` (each item is quoted by file and number below) and `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md`.

**Where:** branch `polish-before-launch` in the worktree `../LiveEmeraldCoast-polish`. It has its own stack (`LEC_STACK=lecp`, port 8111, MySQL 3321). Run every command from the worktree. Run Pint on changed files by path (`pint --dirty` does not work in a worktree's container).

## Global Constraints

- Every fix starts with a test that reproduces it and fails before the fix (AGENTS.md: "Every bug fix starts with a test that reproduces it").
- A test that already passes on `main` means the item is already fixed: record it as a ruling, keep the test, and move on.
- Changing an existing test's assertion needs the owner's approval, except list/count-only updates (standing approval). Where a fix makes an old assertion wrong, stop that item and collect it for the owner.
- Product copy is US English. Labels follow the existing sentence case ("My places").
- Sponsored and affiliate links carry `rel="nofollow sponsored"`.
- Out of scope, for the owner to decide: 1B-6 (SEO copy), 1C-1 (deleting orphaned member pictures), 1C-3 (email change verification), 1C-5 (long recurring classes), 1C-8 (duplicate matching guards), 1D-9 (a town under two areas), 1A-10 (redirects after a slug change).
- Gates at the close: Pest with coverage ≥ 95 %, Larastan level 6, Pint, Playwright (both widths, axe), Lighthouse.

## Review Focus

1. A page or post whose sponsor is cleared in the same save that edits its text: the links lose `sponsored`, and a page that was never sponsored keeps any `rel` the owner typed.
2. A Tribe feed's `next_rest_url` that is relative, or on the same host with another scheme or port: same host is followed, another host is not.
3. An Overpass `remark` that is not a runtime error (an informational note) must not fail the run.
4. Pressing Enter on a cluster that spiderfies at max zoom instead of zooming: focus still lands on a pin.
5. An event in a town hidden after the event was listed: off every list and the sitemap, and its own page still answers (no 500).

---

### Task 1: Sponsor labels and credits

Items: 1A-1, 1A-2, 1B-5, 1D-2.

**Files:**
- Modify: `app/Actions/Page/SavePageAction.php:77-80`, `app/Actions/Post/SavePostAction.php:57-58`, `app/Services/Content/ExternalLinkRel.php`, `app/Services/Content/HtmlSanitizer.php`
- Modify: `resources/views/site/blog/show.blade.php:24-27`, `resources/views/site/sections/hero/full_bleed.blade.php`
- Modify: `resources/views/site/beaches/index.blade.php`, `resources/views/site/sections/beaches_nearby/{cards,list}.blade.php`, `resources/views/components/site/conditions-strip.blade.php`
- Modify: `app/Services/Sources/Wikimedia/WikimediaClient.php:70,87-95`, `app/Services/Sources/Wikimedia/WikimediaPicturesImporter.php:123`
- Test: `tests/Feature/Content/SavePageActionTest.php`, `tests/Feature/Content/SavePostActionTest.php` (or the files that already test these Actions), `tests/Feature/Site/BlogTest.php`, `tests/Feature/Content/HeroSectionTest.php`, `tests/Feature/Site/BeachIndexTest.php`, `tests/Feature/Pictures/WikimediaPicturesImporterTest.php`

**Interfaces:**
- Produces: `HtmlSanitizer::sanitize(..., bool $sponsored, bool $unsponsor = false)`. With `$unsponsor`, `ExternalLinkRel` removes `sponsored` from external links. It keeps `nofollow` and any other rel.

- [ ] **Step 1: Write the failing tests**

```php
it('drops the sponsored rel when a page stops being sponsored', function (): void {
    $page = /* custom page, sponsored_by 'Acme', a text section linking https://example.com */;
    $saved = app(SavePageAction::class)->execute($page, [...$fields, 'sponsored_by' => null, 'sections' => $sameSections]);
    expect(json_encode($saved->sections))->not->toContain('sponsored')->toContain('noopener');
});
it('keeps a rel the owner typed on a page that was never sponsored', /* rel="sponsored" typed, sponsored_by null before and after → still sponsored */);
it('drops the sponsored rel when a post stops being sponsored', /* same for SavePostAction and body_html */);
it('shows a post cover credit once', fn () => expect(substr_count($html, $credit))->toBe(1));
it('puts the full-bleed hero credit under the headline row, not beside it', /* the credit <small> sits inside an absolutely positioned wrapper `data-hero-credit` */);
it('credits the National Weather Service under rip current chips', /* /beaches with a rip reading: "Rip current risk: National Weather Service." */);
it('credits the National Weather Service in a beaches nearby section and the conditions strip');
it('credits a Commons author from Attribution when Artist is empty', /* Artist '', Attribution 'Jane Doe' → credit starts 'Jane Doe, CC BY-SA 4.0' */);
it('falls back to Credit when Artist and Attribution are empty');
it('skips a CC BY picture that names no author', /* LicenseShortName 'CC BY 4.0', no Artist/Attribution/Credit → no media saved */);
```

- [ ] **Step 2: Run them and watch each fail** — `docker compose exec app php artisan test --compact --filter='sponsored rel|cover credit|full-bleed hero credit|National Weather Service|Commons author|falls back to Credit|names no author'`. Expected: every one fails except "keeps a rel the owner typed", which guards the fix.
- [ ] **Step 3: Implement**
  - Both Actions decide `$sponsored` with `array_key_exists('sponsored_by', $validated) ? $validated['sponsored_by'] : $model->sponsored_by`.
  - They re-sanitize when `sponsored_by` is in the input.
  - They pass `unsponsor: filled($model?->sponsored_by) && ! $sponsored`.
  - Remove the post figcaption; the picture component's credit stays.
  - Full-bleed hero: `:credit="false"` on the picture, and the credit (same markup as the component) in `absolute bottom-1 right-2` inside the section, `data-hero-credit`, text white/80.
  - Rip chip credit: one line under each list, `Rip current risk: {{ config('lec.sources.<rip source>.credit') }}.`. In the strip, a small visible "Source: National Weather Service" after the list, when a rip item is shown.
  - Wikimedia: add `Attribution` to the filter. Fallback chain `Artist → Attribution → Credit`. The importer skips a file whose license starts with `CC BY` and whose author is empty.
- [ ] **Step 4: Run the tests and the whole suite** — same filter, then `docker compose exec app php artisan test --parallel --compact`. Expected: pass.
- [ ] **Step 5: Commit** — `fix: sponsor rel follows the sponsor, credits once and beside their data`

### Task 2: Words visitors read

Items: 1B-2, 1B-10, 1C-6, 1C-10, 1D-5, 1D-8, 1E-b-5.

**Files:**
- Modify: `resources/views/site/sections/beach_access_map/map.blade.php:28`, `resources/views/site/sections/beaches_nearby/{cards,list}.blade.php`
- Modify: `resources/views/site/sections/beach_conditions/panel.blade.php:99`
- Modify: `app/Services/Content/LiveSections/EventsInAreaSection.php`, `resources/views/site/sections/events_in_area/{cards,list}.blade.php`
- Create: migration `add_time_tba_to_events` (`boolean`, default false). Modify: `app/Models/Event.php`, `app/Services/Sources/Events/TicketmasterImporter.php:73`, `resources/views/site/partials/event-card.blade.php:26`, `resources/views/site/sections/events_in_area/list.blade.php:17`, `app/Support/EventTimes.php`, `database/factories/EventFactory.php`
- Modify: `app/Http/Controllers/Site/PlaceReportController.php`, `resources/views/site/places/report.blade.php`
- Modify: `app/Filament/Account/Resources/MyPlaces/Pages/ListMyPlaces.php` (and the events and photos lists if they title-case too)
- Modify: `resources/views/site/places/index.blade.php:65`

- [ ] **Step 1: Write the failing tests**

```php
it('hides an empty beach map from visitors and shows the note in a preview', /* visitor: no "No beach is chosen for this map." and no empty section; preview: the note */);
it('hides an empty beaches nearby section from visitors and shows the note in a preview');
it('leaves out the water quality link when the results address is empty', /* results_url '' → no "see the latest results" */);
it('says nothing is listed this weekend when only the weekend is empty', fn () => $html->toContain('Nothing is listed for this weekend yet.')->not->toContain('No upcoming events are listed for this area yet.'));
it('stores a Ticketmaster show with no set time as time TBA', /* timeTBA or noSpecificTime → is_all_day true (it still covers the whole day in windows), time_tba true */);
it('labels a time TBA event "Time TBA", not "All day"', /* card, list row and EventTimes line */);
it('keeps the report box closed after a newsletter sign-up on a place page', /* post /newsletter with back = place URL, follow → <details> without open */);
it('titles the account lists in sentence case', fn () => /* "My places", "My events", "My photos" headings */);
it('names the hidden list heading after the page', /* /eat → sr-only "Places to eat", /stay → "Places to stay" */);
```

- [ ] **Step 2: Run and watch them fail** (filter on the names above). An item already right on `main` becomes a ruling.
- [ ] **Step 3: Implement.**
  - The empty-beach notes render only when `$context->isPreview`. Otherwise the section renders nothing.
  - The panel line shows the link only when `filled($site->results_url)`. Without it, the line ends "by the Florida Department of Health."
  - `EventsInAreaSection` passes `empty`: `Nothing is listed for this weekend yet.` for the weekend window, else the current text.
  - `time_tba` is set by Ticketmaster when `timeTBA` or `noSpecificTime` is true. Display: `time_tba ? 'Time TBA' : (is_all_day ? 'All day' : time)`.
  - The report flash key becomes `report_status`, in the controller and the view.
  - `getTitle()` returns the sentence-case label.
  - The sr-only h2 uses `$heading`.
- [ ] **Step 4: Run the tests and the whole suite.** Expected: pass. After the migration: `docker compose exec app php artisan migrate && docker compose restart worker scheduler`.
- [ ] **Step 5: Commit** — `fix: owner notes stay in previews, truer event and weekend wording, report box opens only for reports`

### Task 3: Search engines

Items: 1A-9, 1C-11, 1C-12, 1E-a-2.

**Files:**
- Modify: `app/Http/Controllers/Site/BlogController.php`, `app/Repositories/PostCategoryRepository.php` (new `withPublishedPosts(): Collection`)
- Modify: `app/Repositories/EventRepository.php:28-36` (`listed()` also requires a visible town)
- Modify: `app/Services/Seo/Sitemap/TownSitemapSource.php:37`
- Create: `app/Services/Seo/Sitemap/NewsletterSitemapSource.php`, registered where the other sources are tagged

- [ ] **Step 1: Write the failing tests**

```php
it('lists only blog categories that have a published post', /* empty category not linked on /blog */);
it('answers 404 past the last blog page', fn () => $this->get('/blog?page=999')->assertNotFound());
it('answers 404 past the last page of a category');
it('leaves events of a hidden town off the lists and the sitemap', /* /events?area=all, a section, sitemap.xml */);
it('still opens the page of an event in a hidden town', fn () => $this->get('/events/'.$slug)->assertOk());
it('leaves a noindex town\'s weekend page out of the sitemap');
it('lists the newsletter page in the sitemap', fn () => $xml->toContain(url('/newsletter')));
```

- [ ] **Step 2: Run and watch them fail.**
- [ ] **Step 3: Implement.**
  - `abort_if($posts->currentPage() > 1 && $posts->isEmpty(), 404)`.
  - Categories via `withPublishedPosts()`, using the same published rule as `publishedPaginated`.
  - `listed()` adds `whereIn('town_id', Town::query()->select('id')->where('is_visible', true))`.
  - The weekend entry moves inside the `isListed` branch.
  - The newsletter source yields `/newsletter` with no last change.
- [ ] **Step 4: Run the tests and the whole suite.**
- [ ] **Step 5: Commit** — `fix(seo): no empty blog pages or categories, hidden towns and noindex weekends stay out, newsletter in the sitemap`

### Task 4: Imports that fail safe

Items: 1D-1, 1C-13, 1D-3. (1B-7 is already done: `retry_after` 660 and `QueueLimitsTest`.)

**Files:**
- Modify: `app/Services/Sources/Osm/OverpassPlacesImporter.php:85-91`, `app/Services/Sources/Events/Feeds/TribeReader.php:49-55`, `app/Services/Sources/Viator/ViatorClient.php:107-112`

- [ ] **Step 1: Write the failing tests**

```php
it('fails an Overpass run whose remark reports a runtime error', /* 200, elements [one place], remark "runtime error: Query timed out" → SourceException, no place hidden */);
it('accepts an Overpass answer with an informational remark', /* remark "Note: ..." → imports */);
it('does not follow a Tribe next page on another host', /* next_rest_url https://evil.test/... → one request only, Http::assertSentCount(1) */);
it('follows a Tribe next page on the feed\'s own host');
it('waits at most 60 seconds for Viator\'s Retry-After', /* Retry-After 3600 → Sleep fake asserts ≤ 60 s */);
```

- [ ] **Step 2: Run and watch them fail.** The "accepts" and "follows" tests guard the fix and may pass.
- [ ] **Step 3: Implement.**
  - Overpass: `str_contains(strtolower((string) $response->json('remark')), 'runtime error')` → `SourceException::badResponse($source, 'Overpass stopped early: '.$remark)`.
  - Tribe: resolve a relative `next` against the feed URL. Follow it only if its host equals the feed URL's host (case-insensitive).
  - Viator: `min(60, …)` seconds.
- [ ] **Step 4: Run the tests and the whole suite.**
- [ ] **Step 5: Commit** — `fix(imports): partial Overpass answers fail, Tribe paging stays on its host, Viator waits at most a minute`

### Task 5: Privacy and limits

Items: 1E-a-1, 1C-2.

**Files:**
- Modify: `bootstrap/app.php` (middleware priority: `ValidateSignature` before `SubstituteBindings`)
- Modify: `app/Actions/Event/SubmitEventAction.php:42`

- [ ] **Step 1: Write the failing tests**

```php
it('answers 403 to a bad signature whether or not the subscriber exists', /* /newsletter/confirm/999999?signature=x and /newsletter/confirm/{real}?signature=x → both 403; same for unsubscribe */);
it('still opens a correctly signed link');
it('counts withdrawn events toward the daily limit', /* submit 10, withdraw 5, 11th submit → refused */);
```

- [ ] **Step 2: Run and watch them fail.**
- [ ] **Step 3: Implement.**
  - `$middleware->prependToPriorityList(SubstituteBindings::class, ValidateSignature::class)`. If Laravel's priority list does not reorder route middleware as expected, bind the subscriber inside the controller after the check instead.
  - The submit limit also refuses when `RateLimiter::tooManyAttempts("submit-event:{$member->id}", $limit)`. It calls `RateLimiter::hit(…, 86400)` on each accepted submission, and keeps the count query.
- [ ] **Step 4: Run the tests and the whole suite.**
- [ ] **Step 5: Commit** — `fix: signed links don't reveal subscribers, withdrawing doesn't reset the daily limit`

### Task 6: The owner's dashboard and launch check

Items: 1E-b-1, 1E-b-2, 1E-b-6, 1A-3, 1D-4.

**Files:**
- Modify: `app/Services/Launch/LaunchCheck.php:162,195-203`
- Modify: `app/Filament/Admin/Resources/HouseAds/HouseAdResource.php:112-117`
- Modify: `app/Filament/Admin/Pages/SiteSettings.php:84` (Select of visible towns, `exists` rule)
- Modify: `app/Filament/Admin/Resources/Places/Pages/EditPlace.php:42`

- [ ] **Step 1: Write the failing tests**

```php
it('counts an event 13 days and 23 hours out as within the 14 days', /* travelTo; the only event of an area then → no "no events" */);
it('warns when the category sponsor leaves a category page uncovered', /* one fishing-only category ad → warn naming "Eat, Stay" */);
it('passes the category sponsor when eat, stay and things to do each have an ad');
it('shows which category pages an own ad targets', /* list column "Category pages": "Eat, Stay" / "All" */);
it('offers only visible towns as the default town', /* Select options; a hidden slug fails validation */);
it('says the unlock also overwrites the managing business\'s changes', /* claimed place: modal text names the business */);
```

- [ ] **Step 2: Run and watch them fail.**
- [ ] **Step 3: Implement.**
  - `$until->utc()`.
  - The category sponsor slot is checked per category: `pick(CategorySponsor, [], $today, [$key])` for `eat`, `stay` and `do`. The warning names the uncovered pages ("Category sponsor on Eat, Stay").
  - New column `Category pages`, using `AdCategories` labels, "All" when empty.
  - The setting becomes `Select::make('site.default_town_slug')`. Its options come from the visible towns (via `TownRepository::allVisible()`), with `->rule(Rule::exists('towns', 'slug')->where('is_visible', true))`.
  - Unlock description when claimed: "The next import overwrites the changes made to this place, yours and {business}'s, with OpenStreetMap's data."
- [ ] **Step 4: Run the tests and the whole suite.**
- [ ] **Step 5: Commit** — `fix(dashboard): launch check counts the full 14 days and every category page; clearer own ads and settings`

### Task 7: Fewer queries on busy pages

Items: 1B-1 (rip risk per beach, duplicate column), 1C-14.

**Files:**
- Modify: `app/Services/Conditions/BeachConditionsService.php:82` (new `ripTodayFor(Collection $beaches): array<int, ?RipCurrentRisk>` keyed by beach id), `app/Http/Controllers/Site/BeachIndexController.php:41`, `app/Services/Content/LiveSections/BeachesNearbySection.php:76`
- Modify: `app/Repositories/EventRepository.php` (`listedInTowns` and `paginateListedInTowns` eager-load `image`)
- Modify: the beach access point table query (eager-load `duplicateOf`)

- [ ] **Step 1: Write the failing tests** — query counts with `DB::enableQueryLog()`:

```php
it('reads rip risk for all beaches on /beaches in one query', /* 3 vs 8 beaches → same query count */);
it('loads event card pictures in one query', /* weekend page with 3 vs 9 events with images → same count */);
it('loads duplicate names on the access point table in one query');
```

- [ ] **Step 2: Run and watch them fail.**
- [ ] **Step 3: Implement.** Batch the surf-zone readings with `ConditionsReadingRepository::findMany()`. `ripToday()` delegates to the batch for one beach.
- [ ] **Step 4: Run the tests and the whole suite.**
- [ ] **Step 5: Commit** — `perf: one query for rip risks, event pictures and duplicate names`

### Task 8: Maps

Items: 1E-b-9, 1E-b-11, 1E-b-8, 1E-b-12, 1E-b-10.

**Files:**
- Modify: `resources/js/map.js`, `tests/Browser/beaches.spec.ts`

- [ ] **Step 1: Write the failing browser tests**

```ts
test('focus moves to a pin after Enter opens a cluster', /* focus largest cluster, Enter, wait for no anim class; document.activeElement matches TARGETS inside the map box */);
test('pins fanned out at max zoom clear their faded circle', /* stacked seed pins → spiderfied markers ≥ 24 px from the circle centre */);
```

  If the seed has no two pins on one point, add a pair at the same coordinates to `lec:browser:seed` (list/count tests follow under the standing approval).

- [ ] **Step 2: Run them and watch them fail** — `docker compose --profile e2e run --rm playwright npx playwright test beaches.spec.ts -g "focus moves|fanned out"`.
- [ ] **Step 3: Implement.**
  - `map.js`: on `clusterkeypress` remember a flag. On the next `animationend` (or `spiderfied`), focus the first marker icon inside the view and set its `tabindex` to 0.
  - `spiderfyDistanceMultiplier: 2`.
  - Spec: replace the fixed 600 ms waits with a helper `settled(page)` that waits until no `.leaflet-cluster-anim` or `.leaflet-zoom-anim` is left in the map.
  - The beach-page test's fallback uses `inView`.
- [ ] **Step 4: Run the whole browser suite** (warm the sign-in pages first).
- [ ] **Step 5: Manual check (1E-b-10).** On the dev data in this stack, open the densest beach pages at 390 px and check that no circle covers a pin. Write the result in `docs/manual-testing/2026-12-polish.md`.
- [ ] **Step 6: Commit** — `fix(maps): keyboard focus follows an opened cluster, fanned pins clear their circle, tests wait on the map`

### Task 9: Close

- [ ] **Step 1:** In each deferred file, mark the items done here as "Done in the pre-launch polish". Leave the owner-decision items as they are.
- [ ] **Step 2:** Run the gates: coverage ≥ 95 %, Larastan, `pint --test`, the Playwright suite, Lighthouse after `lec:browser:seed`.
- [ ] **Step 3: Commit** — `docs: the pre-launch polish closes its deferred items`
