# Phase 1D — Places, Stays and Things to Do Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The guide covers where to eat, where to stay and what to do.

- **Imports:**
  - Restaurants, cafés, bars, hotels, campgrounds and attractions come in by themselves from OpenStreetMap.
  - Tours and activities come in from Viator once its key is set.
- **Pages:**
  - Each place and activity has its own page.
  - The lists are `/eat`, `/stay` and `/things-to-do`.
  - Town and beach pages get "Places to eat nearby" and "Things to do nearby".
- **Booking:**
  - Hotels carry Booking.com and Expedia links.
  - Towns carry a GetYourGuide link.
  - Each partner is switched on when the owner pastes its link from the partner's own tool.
- **Pictures:** pictures come from the owner, the provider, a business that claimed its page, Wikimedia Commons, or a stock picture per category. That is the spec's order.
- **Visitors:** they can report a problem. Three "closed" reports hide a place until the owner looks.
- **Businesses:** they claim their page with a member account and keep their hours, phone, website and photos current.
- **Google Places:** a switch, off.

**Architecture:**
- **Imports:** they use the 1B/1C framework (`Importer`, `RunImportAction`, `ImportSource`, Data feeds and `SourceHttp::client()`).
  - **OpenStreetMap:** one Overpass query brings every place kind, and `PlaceSync` does the rest. That covers kinds, town, owner and claimant locks, hiding what went missing, and the guard against an empty or failed answer.
  - **Viator:** a daily, bounded product search per area makes `activities` rows (see the Viator research below).
- **Public pages:** they follow the events pattern: thin controllers, `SeoMetaBuilder`, `JsonLdBuilder`, a sitemap source, live sections and automatic sections.
- **Members:** claims and reports go through Actions, with the owner's queues in the dashboard. Claimants use the existing `/account` panel.

**Tech Stack:** PHP 8.4, Laravel 13, Filament 5 (two panels), MySQL 8.4, Blade, Tailwind CSS 4 (Vite), Alpine, Leaflet 1.9, Pest 4, Playwright + `@axe-core/playwright`, Pint, Larastan level 6, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md`. The sections this plan implements:
- 6.1, "Every place, beach, event and activity has a location (lat/lng) and a town"
- 6.2:
  - the rows "Restaurants, attractions", "Things to do" and "Places to stay";
  - "Pictures" items 1, 3, 4, 5 and 6;
  - "Reporting problems";
  - "Provider accounts";
  - "Rules for every import".
- 6.3, "Every item has its own page", and the main sections Eat, Stay and Things to do
- 6.4, the live sections "Things to do nearby" and "Places to eat nearby", and the structured data Restaurant/LocalBusiness, LodgingBusiness and TouristAttraction
- 6.9, "Beaches, places, events and activities: browse, enrich, hide, override imported data", and "Data feeds: … API keys and budget caps"
- 6.10, item 3, affiliate commissions

Earlier plans, whose Interfaces blocks describe the code this plan extends:
- `docs/superpowers/plans/2026-12-19-phase1a-foundation.md`
- `docs/superpowers/plans/2026-12-21-phase1b-beaches-and-conditions.md`
- `docs/superpowers/plans/2026-12-21-phase1c-events-and-members.md`

**Runs alongside plan 1E-a** (`docs/superpowers/plans/2026-12-22-phase1e-a-ads-signup-legal-deploy.md`), which is on its own branch and Docker stack. The contract:
- **Ad slots:** this plan places no ad slot. 1E-b puts the category sponsor on this plan's list pages.
- **The affiliate note** links `route('pages.show', 'affiliate-disclosure')`. 1E-a creates that page.
- **Where each plan edits:**
  - This plan adds routes, which turns on the menu and tab items already in `config/lec/navigation.php` (`places.eat`, `places.stay`, `activities.index`). It edits neither the footer nor the area above it.
  - 1E-a owns the footer.
- **Migrations:** this plan's are dated `2026_12_23_1xxxxx`.
- **Expected small merge conflicts:**
  - `AppServiceProvider`;
  - `BrowserSeedCommand`;
  - `SectionRegistryTest` and the automatic-section count tests;
  - `DatabaseSeeder`.

**Source research (2026-12-22):**
- **OpenStreetMap via Overpass** (`https://overpass-api.de/api/interpreter`, free, no key; ODbL, needs "© OpenStreetMap contributors"):
  - Live counts for the bbox `(29.9,-87.65,31.0,-85.35)`:
    - 1,673 places to eat: 841 restaurants, 570 fast food, 108 cafés, 82 bars, 50 ice cream, 22 pubs.
    - 1,065 places to stay: 486 `tourism=apartment`, 298 hotels, 126 RV parks, 80 motels, 69 campsites.
    - 409 things to do: 120 golf courses, 116 marinas, 71 attractions, 33 museums, 21 mini golf, 13 arcades, 11 theme parks, 9 viewpoints, 8 galleries, 3 zoos, 3 water parks, 1 aquarium.
  - **Tag coverage:**
    - Places to eat: name 97 %, cuisine 72 %, street 65 %, city 60 %, website 47 %, phone 41 %, hours 36 %, brand 42 %.
    - Places to stay: name 58 %, website 17 %.
    - Things to do: name 51 %, wikidata 3 %.
  - **Traps:**
    - The server answers "502/504, at capacity" under load: retry, and fail the run, never treat it as empty.
    - Ways come with a `center`, not `lat`/`lon`.
    - Some motels also carry `amenity=inn`, so read `tourism`, then `leisure`, then `amenity`.
    - `tourism=apartment` mixes condo resorts with long-term apartment complexes ("Crystal Lake Apartments in Pensacola, FL"), and the spec says "Vacation rentals have no open data source". It is left out.
    - `addr:city` often names a place we don't list ("Wright", "Eglin Air Force Base"), or is missing.
    - The bbox reaches inland (DeFuniak Springs).
  - A trimmed live answer is committed as `tests/Fixtures/http/osm/places.json` (18 elements, including the traps above). Next to it are `empty.json` and `busy.html` (the 504 body).
- **Viator Partner API v2**, from docs.viator.com/partner-api/technical (read 2026-12-22) and the "Golden Path – Basic Access Affiliate Partners" guide:
  - Base `https://api.viator.com/partner`; sandbox `https://api.sandbox.viator.com/partner`.
  - Headers: `exp-api-key`, `Accept: application/json;version=2.0` (a missing version answers 400 `INVALID_HEADER_VALUE`), and `Accept-Language: en-US`.
  - Basic-access affiliates may use `/products/search`, `/products/{code}`, `/products/tags`, `/destinations`, `/locations/bulk`, `/attractions/*`, `/search/freetext` and `/exchange-rates`. They may not use `/products/modified-since` or `/products/bulk`.
  - **"/products/search … must not be used to ingest the catalog."** The Golden Path has an affiliate build destination pages from `/products/search` previews (title, thumbnail, short description, rating, review count, price) that link to viator.com through `productUrl`.
  - Affiliate query parameters: `campaign-value` (≤ 200 characters, appended to `productUrl`) and `target-lander`.
  - Rate limits are per endpoint over a rolling 10 seconds, with `RateLimit-*` and `Retry-After` headers on a 429.
  - Attribution is a 30-day cookie on viator.com.
  - The key is generated by the owner at once in the Viator partner account (Tools → Affiliate API).
  - The response example is `{ "products": [ … ], "totalCount": 14 }`, with the Affiliates example in the docs.
  - **Our use:** a bounded daily search per area (the top 30 by traveler rating), stored only as long as the next run confirms it. Each preview gets a page of ours whose "Book" button opens `productUrl` unchanged. Products that drop out are hidden.
- **GetYourGuide:** the Partner API needs a partner account and approval, and its docs are not public. This plan adds the affiliate link only (see Task 6). The API adapter waits for access and is listed in the deferred file.
- **Booking.com** runs its affiliate program through CJ, and **Expedia** through the Travel Creator Program via Partnerize. Neither publishes its link format.
  - So the owner pastes the link pattern the partner's own link tool gives, with placeholders. The site fills it in.
  - The pattern's host must be on an allow-list.
- **Wikimedia:**
  - Wikidata `Special:EntityData/{Q}.json` gives claim `P18`, the image file name.
  - Commons `api.php?action=query&prop=imageinfo&iiprop=url|size|extmetadata&iiurlwidth=1600` gives the license (`LicenseShortName`), `Artist` (HTML) and `LicenseUrl`.
  - Free, with a User-Agent. Record live answers for the fixtures in Task 7.

## Global Constraints

- Everything in `AGENTS.md` applies:
  - Layering: thin entry points → Action/Service → Repository → Model.
  - Code: `declare(strict_types=1)`, `final` classes, typed everything, PHPDoc over inline comments.
  - Data: `id` BIGINT, UTC storage and `America/Chicago` display, enum columns `VARCHAR(32)` cast to backed enums, lat/lng `DECIMAL(10,7)`, FKs `RESTRICT` unless stated.
  - US English, `lec:*` commands, `LEC_` env prefix.
- "External calls go through `Illuminate\Http\Client`, no vendor SDKs." Every outside call goes through `SourceHttp::client()`. The test suite never touches the network; every importer test fakes HTTP with a fixture.
- Spec 6.2 import rules, verbatim:
  - "An import never overwrites what the owner edited by hand."
  - "items a source stops returning are hidden, not deleted"
  - "No scraping where terms forbid it."
- Spec 6.2, verbatim:
  - Places: "Every stored image records its source, license and credit line, and the credit is shown where the license requires it."
  - Reporting problems: "every place page has a "Report a problem" link (closed, wrong hours, wrong location). Reports go to the owner's queue; three reports of "closed" hide the place until the owner reviews it."
  - Provider accounts: "A section whose source isn't connected still works: "Things to do" and "Stay" show OSM attractions and hotels without booking buttons, and the buttons appear once the owner is approved."
  - Google: "Google Places is off at launch … the code keeps a switch to turn it on later as live, visitor-only enrichment under a monthly cap (Google's terms allow storing only the place ID, require Google attribution, and forbid showing its data on a non-Google map)."
- **Listed place** (the one rule every list, section, sitemap and count uses, `PlaceRepository::listed()`):
  - `is_visible`, with `missing_since` and `hidden_by_reports_at` both null;
  - its town is visible.
- **Listed activity** (`ActivityRepository::listed()`):
  - `is_visible`, with `missing_since` null;
  - its town is visible;
  - its program is switched on (Viator connected).
- **Links:**
  - Affiliate and booking links carry `rel="nofollow sponsored noopener"` and sit next to the note "We may earn a commission when you book through these links." The note links the affiliate disclosure page.
  - A place's own website link carries `rel="nofollow noopener"`.
  - A claimant's links must be http(s) (`SafeLink::web`).
- **Credits are shown where the data is shown:**
  - "© OpenStreetMap contributors" (linked to `https://www.openstreetmap.org/copyright`) on every OSM place page, list and section.
  - "Viator" on activity pictures and cards.
  - Wikimedia: "Photo: {artist}, {license}, via Wikimedia Commons", linked to the file page.
  - Stock: the credit stored with the picture.
- Look: the palette and AA rules from `AGENTS.md`.
- Quality gate when the plan closes:
  - `php -d memory_limit=3G artisan test --parallel --coverage --min=95`
  - `phpstan analyse` (level 6)
  - `pint --test`
  - Playwright at 390 and 1366 px, including the new `/account` pages, with no serious or critical axe violations.
  - Never weaken a test to make it pass. The owner's standing approval covers updating tests that only list or count registered items (section lists, automatic-section counts) when a task adds an item on purpose.
- Manual checks: the executor does them in a browser on the local stack (`http://localhost:8110`) and records the results. The owner is not asked to do them.
- Commit after every task on the working branch `phase-1d-places-stays-things-to-do`. Messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. After changing PHP that a job runs: `docker compose restart worker scheduler`.

## Review Focus

1. **A closed, gone or reported place never shows as open.**
   - Hidden everywhere: a place missing from the last good import, one hidden by three "closed" reports from three different visitors, and one in a hidden town. "Everywhere" means `/eat`, `/stay`, `/things-to-do`, the nearby sections and the sitemap.
   - Its page answers 404.
   - Two reports from the same visitor count once.
   - Tests in Tasks 1, 2 and 8.
2. **A busy or broken Overpass answer never hides the coast's places.**
   - A 504 or 429 fails the run, after retries, and hides nothing.
   - An answer under 50 % of the places on file fails the run when ≥ 100 are on file.
   - Tests in Task 1.
3. **Owner and claimant edits survive the next import.**
   - A renamed place, a claimant's hours, phone or website, and the owner's hidden flag survive an import.
   - An owner unlock gives a field back to OSM.
   - Tests in Tasks 1 and 8.
4. **Booking links appear only for switched-on programs and never let a visitor's text change the link.**
   - The name and town are URL-encoded into the owner's pattern.
   - A pattern on a host outside the allow-list is refused when it is saved.
   - With every program off, `/stay` and a hotel page show no "Book" or "Check rates" button and no affiliate note.
   - Tests in Task 6.
5. **A claim or a report can't be abused.**
   - A member can edit only places whose claim was approved for them. Another place's edit URL answers 404.
   - A second pending claim on the same place by the same member is refused.
   - The report form takes at most 3 posts a minute per visitor.
   - Tests in Task 8.

---

### Task 1: Places and the OpenStreetMap import

**Files:**
- Create: migration `2026_12_23_100000_create_places_table`.
- Create: `app/Enums/{PlaceKind,PlaceCategory}.php`, `app/Models/Place.php`, `database/factories/PlaceFactory.php`, `app/Repositories/PlaceRepository.php`.
- Create: `app/Data/PlaceData.php`, `app/Services/Places/{PlaceSync,PlaceTownResolver,OsmTags}.php`, `app/Services/Sources/Osm/OverpassPlacesImporter.php`.
- Modify: `app/Enums/ImportSource.php` (`OsmPlaces = 'osm_places'`), `config/lec/sources.php`, `app/Providers/AppServiceProvider.php` (tag the importer).
- Test: `tests/Feature/Places/OverpassPlacesImporterTest.php`, `tests/Feature/Places/PlaceSyncTest.php`, `tests/Feature/Places/PlaceTownResolverTest.php`.

**Interfaces:**
- Produces: `PlaceCategory` (`eat` "Eat", `stay` "Stay", `do` "Things to do").
- Produces: `PlaceKind`, string-backed. Each case has `label()`, `category(): PlaceCategory` and `pluralLabel()`:

  | Category | Cases (OSM value → label) |
  |---|---|
  | eat | `restaurant` "Restaurant", `fast_food` "Fast food", `cafe` "Café", `bar` "Bar" (also `pub`, `biergarten`), `ice_cream` "Ice cream" |
  | stay | `hotel` "Hotel", `motel` "Motel", `guest_house` "Guest house" (also `hostel`, `chalet`), `campground` "Campground" (`camp_site`), `rv_park` "RV park" (`caravan_site`) |
  | do | `attraction` "Attraction", `museum` "Museum", `gallery` "Gallery", `theme_park` "Theme park", `water_park` "Water park", `aquarium` "Aquarium", `zoo` "Zoo", `viewpoint` "Viewpoint", `marina` "Marina", `golf_course` "Golf course", `mini_golf` "Mini golf" (`miniature_golf`), `arcade` "Arcade" (`amusement_arcade`) |

- Produces: table `places`:
  - `kind` VARCHAR(32), `category` VARCHAR(32), with an index on (category, town_id).
  - `name` VARCHAR(160), `slug` VARCHAR(190) unique.
  - `osm_type` VARCHAR(8) and `osm_id` BIGINT, nullable, unique together. Owner-made places have none.
  - `cuisine` JSON nullable (a list of labels), `brand` VARCHAR(120) nullable.
  - `address` VARCHAR(255) nullable, `phone` VARCHAR(40) nullable, `website` VARCHAR(500) nullable, `opening_hours` VARCHAR(255) nullable.
  - `wikidata` VARCHAR(20) nullable, `google_place_id` VARCHAR(255) nullable (Task 9).
  - `description` TEXT nullable: written by the owner or claimant, plain text.
  - `town_id` FK, `latitude`, `longitude`.
  - `main_media_id` FK `media` nullable.
  - `claimed_by_id` FK `users` nullable (Task 8).
  - `is_visible` default true, `missing_since` and `hidden_by_reports_at` TIMESTAMP nullable.
  - `locked_fields` JSON nullable. The lockable fields are `name, kind, cuisine, address, phone, website, opening_hours, description, town_id, latitude, longitude, is_visible, main_media_id`.
  - Timestamps.
- Produces: `OsmTags::kindOf(array $tags): ?PlaceKind`.
  - It reads `tourism`, then `leisure`, then `amenity`.
  - It returns null for `tourism=apartment`, for unknown values, and when any key starts with `disused:`, `was:` or `abandoned:`, or `opening_hours` is `closed`.
- Produces: `OsmTags::toData(array $element): ?PlaceData`.
  - It returns null without a `name` or a kind.
  - Coordinates come from `lat`/`lon` or `center`.
  - `cuisine` is split on `;` and labeled: `_` → space, Title Case.
  - `address` is "`addr:housenumber` `addr:street`".
  - `phone` falls back to `contact:phone`, and `website` to `contact:website`. Websites must pass `SafeLink::web`; others become null.
  - `PlaceData` is `readonly`: `osmType`, `osmId`, `kind`, `name`, `cuisine`, `brand`, `address`, `city`, `phone`, `website`, `openingHours`, `wikidata`, `latitude`, `longitude`.
- Produces: `PlaceTownResolver::resolve(PlaceData $place): ?Town`.
  - A visible town whose name equals `city` (case-insensitive) and lies within 12 miles of the place wins.
  - Otherwise the nearest visible town within 12 miles.
  - Otherwise null, and the place is skipped with "Skipped {type}/{id} {name}: not near a coast town.".
- Produces: `OverpassPlacesImporter`, source `osm_places`:
  - It sends one POST to `config('lec.places.overpass_url')` with the query from `config('lec.places.query')`. The query unions the `tourism`, `leisure` and `amenity` values above in the bbox, and ends `out center tags;`.
  - It retries twice (5 s, then 15 s) on 429/502/503/504. After that it throws `SourceException` "Overpass is busy (HTTP {code}).".
  - A body that isn't JSON with `elements` throws `SourceException`.
  - Schedule `20 4 * * *`, stale after 2 days (2880 minutes). Credit "© OpenStreetMap contributors".
- Produces: `PlaceSync::sync(list<PlaceData> $places): ImportResult`.
  - **Guard:** with ≥ 100 OSM places on file and fewer than 50 % of them in the answer, it throws `SourceException` "OpenStreetMap answered {n} places, fewer than half of the {m} on file; nothing was changed.".
  - **Upsert:** new places are created, with slug `{name}-{town-slug}` and `-2`, `-3`… when taken. Existing ones get their unlocked fields updated and `missing_since` cleared.
  - **Missing:** OSM places not in the answer get `missing_since` set. They are never deleted.
  - It returns created, updated, unchanged, hidden and the warnings, capped like `EventSync`.
- Produces: `PlaceRepository::listed(): Builder<Place>` (the rule in Global Constraints), `findListedBySlug(string)`, `nearby(float $lat, float $lng, PlaceCategory $category, float $miles, int $limit): Collection<Place>` (listed places by distance), `create`, `update`, `onFileOsmCount(): int`.
- Produces: `config/lec/places.php`, with `overpass_url`, `query`, `nearby_miles` (10) and `town_radius_miles` (12).

- [ ] **Step 1: Write the failing tests**

```php
it('reads the trimmed live answer into places with kinds and towns', function (): void {
    $this->seed(AreaSeeder::class);
    Http::fake(['overpass-api.de/*' => Http::response(fixtureBody('osm/places.json'))]);
    $result = app(OverpassPlacesImporter::class)->import();
    expect(Place::where('name', "Flounder's Chowder House")->first())
            ->kind->toBe(PlaceKind::Restaurant)->category->toBe(PlaceCategory::Eat)
            ->town->slug->toBe('pensacola-beach')->cuisine->not->toBeEmpty()
        ->and(Place::where('name', 'Holiday Inn Resort Panama City Beach')->first())->kind->toBe(PlaceKind::Hotel)
        ->and(Place::where('name', 'Budget Inn Motel')->first()->kind)->toBe(PlaceKind::Motel)            // tourism before amenity
        ->and(Place::where('name', 'Air Force Armament Museum')->first())->wikidata->not->toBeNull()
        ->and(Place::where('name', 'like', 'Crystal Lake Apartments%')->exists())->toBeFalse()         // tourism=apartment left out
        ->and(Place::whereNull('name')->exists())->toBeFalse()
        ->and($result->warnings)->toContain(fn (string $w): bool => str_contains($w, 'DeFuniak Springs') && str_contains($w, 'not near a coast town'));
    // ways read their center; Waffle House (a way with no city) lands on its nearest town
});

it('fails a busy answer after retries and hides nothing', function (): void { … });  // fake 504 ×3 → SourceException "Overpass is busy (HTTP 504)."; seeded places keep missing_since null
it('refuses an answer under half of the places on file', function (): void { … });  // 120 OSM places on file, empty.json → SourceException, nothing hidden
it('keeps owner-locked fields and hides what went missing', function (): void { … }); // rename + lock name; second sync with the place renamed upstream keeps the owner's name; a place absent from the answer gets missing_since and is not listed
it('gives the slug a number when the name and town repeat', function (): void { … });  // two "Waffle House" in Panama City Beach → waffle-house-panama-city-beach, -2
```

`PlaceTownResolverTest` uses a dataset:
- a city match;
- a city that is no town (nearest wins);
- no city;
- 13 miles from every town (null).

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact --filter='OverpassPlaces|PlaceSync|PlaceTownResolver'`
Expected: FAIL (classes not found).

- [ ] **Step 3: Implement** everything in the Interfaces block. Register the importer with the registry as the 1B/1C importers are. Migrate the dev database.

- [ ] **Step 4: Run them to pass, then the whole suite, Pint and Larastan**

Run: `docker compose exec app php artisan test --parallel --compact && docker compose exec app vendor/bin/pint --dirty && docker compose exec app vendor/bin/phpstan analyse`
Expected: PASS. Data feeds lists "Places (OpenStreetMap)". Restart worker and scheduler.

- [ ] **Step 5: Live check.** Run `docker compose exec app php artisan lec:import osm_places`.
  - Expected: about 1,400 places created, with the warnings listing inland and unnamed skips.
  - Run it again: everything unchanged.
  - Record the numbers in the ledger.

- [ ] **Step 6: Commit** — `feat(places): places from OpenStreetMap with kinds, towns and owner locks`

---

### Task 2: Eat, Stay and the place page

**Files:**
- Create: `app/Http/Controllers/Site/{PlaceIndexController,PlacePageController}.php`.
- Create: `resources/views/site/places/{index,show}.blade.php`, `resources/views/site/partials/{place-card,osm-credit}.blade.php`.
- Create: `app/Services/Seo/Sitemap/PlaceSitemapSource.php`.
- Modify: `routes/site.php` (before the catch-all), `app/Services/Seo/SeoMetaBuilder.php` (`forPlace`, `forPlaces`), `app/Services/Seo/JsonLdBuilder.php` (`place`).
- Create: the admin `app/Filament/Admin/Resources/Places/PlaceResource.php` and its pages (List, Edit, Create), through `SavePlaceAction` and `UnlockPlaceAction`, modeled on the Events resource.
- Test: `tests/Feature/Places/PlacePagesTest.php`, `tests/Feature/Admin/PlaceResourceTest.php`, `tests/Feature/Seo/PlaceSitemapSourceTest.php`.

**Interfaces:**
- Produces: routes:
  - `GET /eat` → `places.eat` and `GET /stay` → `places.stay`, both `PlaceIndexController` with the category.
  - `GET /places/{slug}` → `places.show`.
  - Adding the routes turns on "Eat" and "Stay" in the menu. No navigation edit is needed.
- Produces: the list pages:
  - **Heading:** "Places to eat" or "Places to stay", with the line "On the Emerald Coast, from Panama City to Pensacola."
  - **Area chips:** as `/events` has them, including the cookie-driven default and `?area=`.
  - **Kind chips:** for example "Restaurants", "Cafés", "Bars", "Fast food" and "Ice cream" for eat, filtering with `?kind=`.
  - **Order:** distance from the visitor's town ("12 mi"), else by name.
  - **Paging:** 24 per page.
  - **Credit:** `osm-credit` at the end.
  - **Canonical:** `/eat`, or `/eat?area=X&page=n` (as `forEvents`).
- Produces: the place page:
  - **Head:** a hero with the main picture (Task 7; the gradient until then), the name and "{kind} in {town}" linking the town page.
  - **Facts:** cuisine chips, the address with a "Directions" link (Google Maps directions to the coordinates, as access-point cards do), the phone as a `tel:` link, the website (`rel="nofollow noopener"`), and "Hours: {opening_hours}" with "Hours can change; check with the business."
  - **Map:** a one-marker map, reusing the beach access map's Leaflet component.
  - **Description:** when set.
  - **Links:** "Report a problem" (Task 8), and "Is this your business? Claim this page" (Task 8).
  - **Credit:** `osm-credit`.
  - A missing, hidden or reported place answers 404.
- Produces: `JsonLdBuilder::place(Place $place, string $url, ?string $imageUrl): array`:
  - `@type`: `Restaurant` for restaurants; `CafeOrCoffeeShop`; `BarOrPub`; `FastFoodRestaurant`; `IceCreamShop`; `Hotel`, `Motel`, `LodgingBusiness` or `Campground` for stays; `TouristAttraction` (or `Museum`, `AmusementPark`, `Aquarium`, `Zoo`, `GolfCourse`, `Marina`) for things to do.
  - Also `name`, `address` (`PostalAddress` with `addressLocality` = town and `addressRegion` "FL"), `geo`, `telephone`, `url` (the website), `servesCuisine` and `image`.
  - The page also carries `BreadcrumbList`: Home › Eat/Stay/Things to do › name.
- Produces: `SeoMetaBuilder::forPlace(Place): SeoMeta`:
  - Title "{name}, {town}". The site title suffix is added as usual.
  - Description: "{kind label} in {town}, Florida{: cuisine list}. Address, hours, phone and map."
  - The share image is the main picture.
- Produces: `forPlaces(PlaceCategory, ?Area, int $page, bool $chosen)`.
- Produces: `PlaceSitemapSource`, which lists the places in `listed()`, `lastmod` `updated_at`.
- Produces: the admin `PlaceResource`:
  - Navigation: label "Places", group "Guide", icon `Heroicon::OutlinedBuildingStorefront`.
  - Columns: Name, Kind, Town, Source ("OpenStreetMap"/"Owner"), Claimed (icon), Attention ("Missing from OpenStreetMap", "Hidden by reports", "Hidden", else "OK").
  - Filters: category, kind, town, attention.
  - The form edits the lockable fields. `SavePlaceAction` locks what the owner changes on an OSM place, exactly as `SaveEventAction` does.
  - "Unlock" gives the fields back to OpenStreetMap, and "View on site" opens the page.

- [ ] **Step 1: Write the failing tests**

```php
it('lists the places to eat of the chosen area with kind chips and the OSM credit', function (): void { … });   // two eat places in Destin, one stay; /eat?area=destin shows the two, not the stay; ?kind=cafe narrows; "© OpenStreetMap contributors"
it('shows a place with its facts, map, structured data and breadcrumbs', function (): void {
    $place = Place::factory()->kind(PlaceKind::Restaurant)->create(['name' => 'Dewey Destin\'s', 'phone' => '+1 850 555 0100', 'website' => 'https://example.test', 'opening_hours' => 'Mo-Su 11:00-21:00', 'cuisine' => ['Seafood']]);
    $html = $this->get("/places/{$place->slug}")->assertOk()
        ->assertSee('href="tel:+18505550100"', false)->assertSee('rel="nofollow noopener"', false)->assertSee('Hours: Mo-Su 11:00-21:00')
        ->assertSee('Seafood')->assertSee('Report a problem')->getContent();
    expect(jsonLdBlocks($html)->pluck('@type'))->toContain('Restaurant')->toContain('BreadcrumbList');
});
it('answers 404 for a place that is missing, hidden, reported or in a hidden town', function (array $state): void { … })
    ->with([[['missing_since' => now()]], [['is_visible' => false]], [['hidden_by_reports_at' => now()]], ['hidden town']]);
it('lists listed places only in the sitemap', function (): void { … });
```

`PlaceResourceTest`:
- The owner renames an OSM place and the name gets locked; "Unlock" clears it.
- The owner creates their own place, which has no OSM id.
- A member gets 403.

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact --filter='PlacePages|PlaceResource|PlaceSitemap'`
Expected: FAIL (route `/eat` 404).

- [ ] **Step 3: Implement** everything in the Interfaces block.

- [ ] **Step 4: Run the whole suite, Pint and Larastan**

Run: `docker compose exec app php artisan test --parallel --compact && docker compose exec app vendor/bin/pint --dirty && docker compose exec app vendor/bin/phpstan analyse`
Expected: PASS.

- [ ] **Step 5: Commit** — `feat(places): Eat and Stay lists, place pages, structured data, sitemap and the owner's Places screen`

---

### Task 3: Activities from Viator

**Files:**
- Create: migration `2026_12_23_100100_create_activities_table`.
- Create: `app/Enums/{ActivityCategory,ActivitySource}.php`, `app/Models/Activity.php`, `database/factories/ActivityFactory.php`, `app/Repositories/ActivityRepository.php`.
- Create: `app/Data/ActivityData.php`, `app/Services/Activities/{ActivitySync,ActivityCategorizer}.php`, `app/Services/Sources/Viator/{ViatorClient,ViatorImporter}.php`.
- Create: `config/lec/activities.php`.
- Modify: `ImportSource` (`Viator = 'viator'`), `config/lec/sources.php` (enabled when `LEC_VIATOR_KEY` is filled), `.env.example`, `.env.testing` (a test key, as Ticketmaster has), `AppServiceProvider`.
- Create the fixtures `tests/Fixtures/http/viator/{destinations,search-destin,search-empty,error-401}.json`. Build them from the Affiliates response examples in the docs' `/products/search` and `/destinations` operations (open `https://docs.viator.com/partner-api/technical/` in a browser). Use synthetic codes and titles, keep the field names exactly as documented, and include an item whose title matches each `ActivityCategory` rule.
- Test: `tests/Feature/Activities/ViatorImporterTest.php`, `tests/Feature/Activities/ActivityCategorizerTest.php`.

**Interfaces:**
- Produces: `ActivitySource` (`viator` "Viator").
- Produces: `ActivityCategory`, each with `label()`. `ActivityCategorizer::for(string $title): ActivityCategory` checks title keywords in this order, case-insensitive, whole words:

  | Case | Label | Keywords |
  |---|---|---|
  | `fishing` | "Fishing trips" | fishing, charter |
  | `dolphins` | "Dolphin cruises" | dolphin |
  | `snorkeling` | "Snorkeling and diving" | snorkel, snorkeling, scuba, dive |
  | `paddling` | "Kayaks and paddleboards" | kayak, paddleboard, paddle |
  | `water_sports` | "Water sports" | parasail, parasailing, jet ski, waverunner, banana boat, tube, tubing |
  | `cruises` | "Boat tours and cruises" | cruise, boat, sail, sailing, pontoon, crab island |
  | `food_drink` | "Food and drink" | food, wine, brewery, beer, tasting, cooking |
  | `outdoors` | "Outdoors" | bike, segway, hike, nature, eco, horseback |
  | `tours` | "Tours" | every other title |

- Produces: table `activities`:
  - `source` VARCHAR(32), `external_id` VARCHAR(64), unique together.
  - `title` VARCHAR(255), `slug` VARCHAR(190) unique, `category` VARCHAR(32), `summary` TEXT nullable.
  - `image_url` VARCHAR(500) nullable: hotlinked, never copied.
  - `rating` DECIMAL(2,1) nullable, `review_count` INT default 0.
  - `price_from` DECIMAL(10,2) nullable, `currency` CHAR(3) default 'USD', `duration_minutes` INT nullable.
  - `booking_url` VARCHAR(1000).
  - `town_id` FK, `latitude`, `longitude` (the town's).
  - `is_visible` default true, `missing_since` nullable, `locked_fields` JSON nullable. The lockable fields are `title, category, summary, is_visible, town_id`.
  - Timestamps.
- Produces: `config/lec/activities.php` `areas`, a list of `['viator' => '{Viator destination name}', 'town' => '{our town slug}']`:
  - Panama City Beach → `panama-city-beach`;
  - Santa Rosa Beach → `santa-rosa-beach`;
  - Destin → `destin`;
  - Fort Walton Beach → `fort-walton-beach`;
  - Navarre → `navarre`;
  - Pensacola → `pensacola`.

  Also `per_destination` (30) and `campaign` (`env('LEC_VIATOR_CAMPAIGN', 'lec')`).
- Produces: `ViatorClient`:
  - It is built on `SourceHttp::client()` with the base URL from `config('lec.viator.base_url')`, default production, and the three headers from the research, the key being `LEC_VIATOR_KEY`.
  - `destinations(): list<array>` calls `GET /destinations`.
  - `search(string $destinationId, int $count): list<array>` calls `POST /products/search?campaign-value={campaign}` with `filtering.destination`, sorting by `TRAVELER_RATING` descending, `pagination` `{start: 1, count}` and `currency: USD`.
  - A 401 throws `SourceException` "Viator refused the API key.".
  - A 429 is retried once after `Retry-After`, then throws.
- Produces: `ViatorImporter`, source `viator`:
  - For each configured area, it finds the destination by exact name. When several share the name, it takes the one closest to the town, using its center when the destinations answer has one. A name with no match gives the warning "No Viator destination named {name}." and that area is skipped.
  - It searches each destination and maps each product to `ActivityData`, then calls `ActivitySync`.
  - Schedule `40 4 * * *`, stale after 2 days. Credit "Viator". It is enabled only with a key.
- Produces: `ActivitySync::sync(ActivitySource, list<ActivityData>): ImportResult`.
  - It works as `PlaceSync`, keyed by (source, external_id), with locks and `missing_since` for products that drop out.
  - It has the same empty guard: ≥ 30 on file and less than half answered.
  - `booking_url` is stored exactly as Viator gives it, after `SafeLink::web`.
- Produces: `ActivityRepository::listed()`, `findListedBySlug()`, `nearby(lat, lng, miles, limit)` and `inTowns(list<int>)`.

- [ ] **Step 1: Write the failing tests**

```php
it('turns a destination search into activities with categories, towns and the booking link', function (): void {
    $this->seed(AreaSeeder::class);
    config(['lec.activities.areas' => [['viator' => 'Destin', 'town' => 'destin']]]);
    Http::fake([
        'api.viator.com/partner/destinations' => Http::response(fixtureBody('viator/destinations.json')),
        'api.viator.com/partner/products/search*' => Http::response(fixtureBody('viator/search-destin.json')),
    ]);
    app(ViatorImporter::class)->import();
    Http::assertSent(fn ($r) => $r->hasHeader('exp-api-key') && $r->header('Accept')[0] === 'application/json;version=2.0'
        && str_contains($r->url(), 'campaign-value=lec') && ($r['pagination']['count'] ?? null) === 30);
    expect(Activity::where('category', ActivityCategory::Dolphins)->exists())->toBeTrue()
        ->and(Activity::first())->town->slug->toBe('destin')->booking_url->toStartWith('https://www.viator.com/');
});
it('categorizes titles by the first matching rule', function (string $title, ActivityCategory $category): void { … })->with([…]);  // one row per rule plus "Crab Island Pontoon Adventure" → cruises, "Sunset Dolphin Cruise" → dolphins
it('warns about a destination it cannot find and imports the rest', function (): void { … });
it('fails on a refused key without touching activities', function (): void { … });   // error-401.json, status 401
it('hides products that drop out of the top results', function (): void { … });
```

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact --filter='Viator|ActivityCategorizer'`
Expected: FAIL.

- [ ] **Step 3: Implement** everything in the Interfaces block.

- [ ] **Step 4: Run the whole suite, Pint and Larastan.** Expected: PASS. Data feeds shows "Things to do (Viator)" as "Not connected." without a key.

- [ ] **Step 5: Commit** — `feat(activities): Viator destination searches into activities, with categories and towns`

---

### Task 4: Things to do

**Files:**
- Create: `app/Http/Controllers/Site/{ActivityIndexController,ActivityPageController}.php`.
- Create: `resources/views/site/activities/{index,show}.blade.php`, `resources/views/site/partials/{activity-card,affiliate-note}.blade.php`.
- Create: `app/Services/Seo/Sitemap/ActivitySitemapSource.php`.
- Create: the admin `ActivityResource` (List and Edit, through `SaveActivityAction` and `UnlockActivityAction`).
- Modify: `routes/site.php`, `SeoMetaBuilder` (`forActivity`, `forActivities`), `JsonLdBuilder` (`activity`).
- Test: `tests/Feature/Activities/ActivityPagesTest.php`, `tests/Feature/Admin/ActivityResourceTest.php`.

**Interfaces:**
- Produces: routes `GET /things-to-do` → `activities.index` (this turns on "Things to do" and the "Do" tab) and `GET /things-to-do/{slug}` → `activities.show`.
- Produces: the list page "Things to do":
  - Area chips.
  - Category chips: the `ActivityCategory` labels that have listed activities, plus "Attractions", "Museums", "Golf", "Marinas" and "Mini golf and arcades" from the OSM `do` kinds, filtering with `?category=`.
  - **Two parts on one page:**
    - "Tours and activities" lists activities by rating, each card with the picture, title, rating with "({n} reviews)", "From ${price}", the duration, and the credit "Viator".
    - "Attractions and places to go" lists OSM `do` places by distance.
  - With no listed activities (Viator not connected), only the second part shows, and nothing says "Book".
  - The affiliate note shows under the activities part.
  - The OSM credit shows at the end.
- Produces: the activity page:
  - The hero picture (`image_url`, credit "Photo: Viator"), title, "In {town}", rating, price, duration and summary.
  - The button "Book on Viator", linking `booking_url`, `rel="nofollow sponsored noopener"`.
  - The affiliate note.
  - "More things to do in {town}": up to 4 activities in the same town.
  - A missing or hidden activity answers 404.
- Produces: `affiliate-note` partial: "We may earn a commission when you book through these links." with "How this works" linking `route('pages.show', 'affiliate-disclosure')`.
- Produces: `JsonLdBuilder::activity(Activity, string $url): array`: `@type` `TouristTrip`, with `name`, `description`, `image`, `offers` (`price`, `priceCurrency`, `url`) and `aggregateRating` when there are reviews. The page also carries `BreadcrumbList`.
- Produces: the admin `ActivityResource`:
  - Navigation: label "Activities", group "Guide".
  - Columns: Title, Category, Town, Rating, From, Attention.
  - The owner can retitle, recategorize or hide an activity, with locks.

- [ ] **Step 1: Write the failing tests**

```php
it('lists activities and attractions with chips, the affiliate note and both credits', function (): void { … });
it('shows only attractions and no booking words when Viator is not connected', function (): void {
    Place::factory()->kind(PlaceKind::Museum)->create(['name' => 'Gulf Coast Museum']);
    $this->get('/things-to-do')->assertOk()->assertSee('Gulf Coast Museum')
        ->assertDontSee('Book on Viator')->assertDontSee('We may earn a commission');
});
it('shows an activity with its booking link, note and structured data', function (): void {
    $a = Activity::factory()->create(['title' => 'Sunset Dolphin Cruise', 'booking_url' => 'https://www.viator.com/tours/x?pid=P1&mcid=42383&medium=api&campaign=lec']);
    $html = $this->get("/things-to-do/{$a->slug}")->assertOk()
        ->assertSee('href="'.e($a->booking_url).'"', false)->assertSee('rel="nofollow sponsored noopener"', false)
        ->assertSee('We may earn a commission')->getContent();
    expect(jsonLdBlocks($html)->pluck('@type'))->toContain('TouristTrip');
});
it('answers 404 for a missing or hidden activity', function (): void { … });
```

- [ ] **Step 2: Run them to fail.** Expected: FAIL (route missing).
- [ ] **Step 3: Implement** everything in the Interfaces block.
- [ ] **Step 4: Run the whole suite, Pint and Larastan.** Expected: PASS.
- [ ] **Step 5: Commit** — `feat(activities): Things to do, activity pages and the owner's Activities screen`

---

### Task 5: Nearby sections on town, area and beach pages

**Files:**
- Create: `app/Services/Content/LiveSections/{PlacesToEatNearbySection,ThingsToDoNearbySection}.php`.
- Create: `resources/views/site/sections/places_to_eat_nearby/{cards,list}.blade.php` and `resources/views/site/sections/things_to_do_nearby/cards.blade.php`.
- Modify: `AppServiceProvider` (register both sections and the automatic sections), `database/seeders/HomePageSeeder.php` (things to do on the home page).
- Test: `tests/Feature/Places/NearbySectionsTest.php`. Update the registry and count tests under the standing approval.

**Interfaces:**
- Consumes: `PlaceRepository::nearby()`, `ActivityRepository::nearby()` and `inTowns()`, and `PageContext`, as `BeachesNearbySection` uses it.
- Produces: `places_to_eat_nearby`:
  - Label "Places to eat nearby"; field `limit` (default 6, 3–12).
  - It takes listed `eat` places within `nearby_miles` of the context's beach or town, nearest first, each card with the kind, cuisine and distance.
  - It ends with "See all places to eat", linking `/eat?area={area}`, and the OSM credit.
  - With none, it renders nothing.
- Produces: `things_to_do_nearby`:
  - Label "Things to do nearby".
  - It shows activities in the context's towns first, by rating, then `do` places by distance, up to `limit`.
  - It links "See all things to do" and shows the affiliate note when an activity is shown.
- Produces: automatic sections:
  - town pages: things to do at 35, eat at 40;
  - beach pages: things to do at 50, eat at 55;
  - area pages: things to do at 30.

- [ ] **Step 1: Write the failing tests**
  - A beach page lists the 3 nearest eat places, and not one 11 miles away.
  - A town page shows a Viator activity before an attraction.
  - Hidden or reported places never appear.
  - With nothing nearby, the heading is absent.
  - The home seeder adds `things_to_do_nearby`.
- [ ] **Step 2: Run them to fail.** Expected: FAIL (unknown section).
- [ ] **Step 3: Implement** everything in the Interfaces block.
- [ ] **Step 4: Run the whole suite.** Expected: PASS, with only the list and count tests updated, recorded in the ledger.
- [ ] **Step 5: Commit** — `feat(places): Places to eat nearby and Things to do nearby on town, area and beach pages`

---

### Task 6: Affiliate programs: booking links and their switches

**Files:**
- Create: `app/Services/Affiliates/{AffiliateLinks,LinkPattern}.php` and `app/Enums/AffiliateProgram.php`.
- Modify: `app/Filament/Admin/Pages/SiteSettings.php` (the section "Affiliate programs"), `app/Services/Settings/Settings.php` (the defaults), `app/Actions/Setting/SaveSettingsAction.php` (validation), the place page view (the stay buttons), the town page (the GetYourGuide link).
- Test: `tests/Feature/Affiliates/AffiliateLinksTest.php`, `tests/Feature/Admin/AffiliateSettingsTest.php`.

**Interfaces:**
- Produces: `AffiliateProgram`, each with `label()`, `settingKey()` and `allowedHosts()`:

  | Case | Label | Allowed hosts |
  |---|---|---|
  | `booking` | "Booking.com" | `booking.com`, `www.booking.com`, and the CJ link hosts `www.anrdoezrs.net`, `www.dpbolvw.net`, `www.jdoqocy.com`, `www.kqzyfj.com`, `www.tkqlhce.com` |
  | `expedia` | "Expedia" | `expedia.com`, `www.expedia.com`, `prf.hn` |
  | `getyourguide` | "GetYourGuide" | `getyourguide.com`, `www.getyourguide.com` |

- Produces: settings `affiliates.{program}.pattern` (string) and `affiliates.{program}.on` (bool). Both default empty and off.
  - The Settings page explains each pattern: "Paste a link from {label}'s link tool and put {query} where the search text goes. {lat} and {lng} are also filled in."
  - Saving refuses three things:
    - a pattern that isn't https: "The link must start with https://.";
    - a host outside the list: "Use a link from {label}'s own link tool (allowed: {hosts}).";
    - `on` without a pattern.
- Produces: `LinkPattern::fill(string $pattern, string $query, float $lat, float $lng): string`. Each placeholder is replaced with `rawurlencode` of its value, so a name can never add parameters.
- Produces: `AffiliateLinks`:
  - `forStay(Place $place): list<array{program: AffiliateProgram, label: string, url: string}>`. The query is "{name}, {town}, FL". It returns the switched-on `booking` and `expedia` links, labeled "Check rates on Booking.com" or "Check rates on Expedia".
  - `forTown(Town $town): ?array`. The query is "{town}, Florida", and the label "More tours on GetYourGuide".
  - `anyOn(): bool`.
- Produces: the views:
  - Stay place pages show the stay links as buttons (`rel="nofollow sponsored noopener"`) with the affiliate note.
  - The things-to-do list and town pages show the GetYourGuide link under the activities when it is on.
  - With every program off, no buttons and no note appear.

- [ ] **Step 1: Write the failing tests**

```php
it('fills the pattern with an encoded query so a name cannot add parameters', function (): void {
    expect(LinkPattern::fill('https://www.booking.com/searchresults.html?ss={query}&aid=123', 'Bob & Sons Inn, Destin, FL', 30.39, -86.49))
        ->toBe('https://www.booking.com/searchresults.html?ss=Bob%20%26%20Sons%20Inn%2C%20Destin%2C%20FL&aid=123');
});
it('shows the switched-on booking buttons on a hotel page only', function (): void { … });   // booking on, expedia off → one button, the note; a restaurant page shows none
it('refuses a pattern outside the allow-list or without https', function (string $pattern, string $message): void { … })->with([…]);
it('shows no booking words anywhere with every program off', function (): void { … });   // /stay, a hotel page, /things-to-do, a town page
```

- [ ] **Step 2: Run them to fail.** Expected: FAIL.
- [ ] **Step 3: Implement** everything in the Interfaces block.
- [ ] **Step 4: Run the whole suite, Pint and Larastan.** Expected: PASS.
- [ ] **Step 5: Commit** — `feat(affiliates): Booking.com, Expedia and GetYourGuide links, switched on per program`

---

### Task 7: Pictures: Wikimedia Commons and a stock picture per category

**Files:**
- Create: `app/Services/Pictures/PictureResolver.php`, `app/Services/Sources/Wikimedia/{WikimediaClient,WikimediaPicturesImporter}.php`, `app/Actions/Media/StoreRemotePictureAction.php`.
- Modify:
  - `ImportSource` (`WikimediaPictures = 'wikimedia_pictures'`), `config/lec/sources.php`;
  - migration `2026_12_23_100200_add_wikidata_to_towns_and_beaches` (`wikidata` VARCHAR(20) nullable);
  - the Town and Beach admin forms (the Wikidata field);
  - `SiteSettings` (the section "Category pictures": one `MediaPicker` per `PlaceCategory` and per `ActivityCategory`, settings `pictures.category.{value}`);
  - the place card and page, the activity card and page, and the town and beach heroes, to show the resolved picture.
- Fixtures: `tests/Fixtures/http/wikimedia/{entity-Q…,entity-no-p18,imageinfo-cc-by-sa,imageinfo-nc}.json`, recorded live. The entity is the Air Force Armament Museum's `wikidata` from `osm/places.json`. `imageinfo-nc` is a real file under a non-commercial license.
- Test: `tests/Feature/Pictures/PictureResolverTest.php`, `tests/Feature/Pictures/WikimediaPicturesImporterTest.php`.

**Interfaces:**
- Produces: `PictureResolver::for(Place|Activity|Town|Beach $subject): ?ResolvedPicture`, a readonly DTO with `media: ?Media`, `url: ?string`, `credit: ?string` and `creditUrl: ?string`. It follows spec order, stopping at the first found:
  1. The owner's main picture (`main_media_id` set by the owner, source `OwnerUpload`).
  2. For towns and beaches, the approved member main photo already in place (1C).
  3. The provider's picture: for activities, `image_url` with the credit "Viator".
  4. For places, the claimant's main photo (Task 8).
  5. A Wikimedia picture stored on the subject (source `Wikimedia`).
  6. The category's stock picture from settings.
  7. Null, which keeps the existing gradient.
- Produces: `WikimediaPicturesImporter`, source `wikimedia_pictures`:
  - Each run takes up to 40 subjects with a `wikidata` id and no stored picture: places, towns and beaches.
  - For each, it reads P18 and then the Commons imageinfo. It accepts only CC0, public domain, "CC BY {n}" and "CC BY-SA {n}". It skips NC, ND and unknown licenses with a warning naming the file.
  - It stores the 1600 px thumbnail through `StoreRemotePictureAction`, using the existing media pipeline (GD WebP), with source `Wikimedia`, the license, the credit "{artist}, {license}, via Wikimedia Commons" (the artist with tags stripped) and the credit URL (the file's description page). It sets the subject's `main_media_id` without locking it.
  - Schedule `0 5 * * *`. Credit "Wikimedia Commons".
- Produces: `StoreRemotePictureAction::execute(string $url, MediaSource $source, ?string $license, ?string $credit, ?string $creditUrl, string $alt): Media`.
  - It downloads through `SourceHttp::client()`.
  - It refuses a body that isn't an image or is over 12 MB, with `SourceException`.

- [ ] **Step 1: Write the failing tests**
  - The resolver walks the order above with one subject per step.
  - The importer stores a CC BY-SA picture with its credit and skips the NC one with a warning.
  - An entity without P18 is skipped quietly.
  - A second run takes no subject that already has a picture.
  - The place page shows "Photo: {credit}" linked to the file page.
- [ ] **Step 2: Run them to fail.** Expected: FAIL.
- [ ] **Step 3: Implement** everything in the Interfaces block.
- [ ] **Step 4: Run the whole suite, Pint and Larastan.** Expected: PASS.
- [ ] **Step 5: Live check.** Run `lec:import wikimedia_pictures` once, open a place that got a picture, and check its credit. Record the result in the ledger.
- [ ] **Step 6: Commit** — `feat(pictures): Wikimedia Commons pictures with credits, and a stock picture per category`

---

### Task 8: Report a problem, and claimed listings

**Files:**
- Create: migrations `2026_12_23_100300_create_place_reports_table` and `2026_12_23_100301_create_place_claims_table`.
- Create: `app/Enums/{PlaceReportReason,PlaceReportStatus}.php`, `app/Models/{PlaceReport,PlaceClaim}.php` with factories, `app/Repositories/{PlaceReportRepository,PlaceClaimRepository}.php`.
- Create: `app/Actions/PlaceReport/{ReportPlaceAction,DismissPlaceReportsAction,ConfirmPlaceClosedAction}.php`.
- Create: `app/Actions/PlaceClaim/{ClaimPlaceAction,ApprovePlaceClaimAction,RejectPlaceClaimAction}.php` and `app/Actions/Place/UpdateClaimedPlaceAction.php`.
- Create: `app/Http/Controllers/Site/PlaceReportController.php`.
- Create: the admin `PlaceReportResource` and `PlaceClaimResource`.
- Create: the account panel's `MyPlaces` resource (List, Edit) and `ClaimPlace` page (`/account/places/claim/{place:slug}`).
- Modify: the place page (the report form and the claim link), `app/Notifications/SubmissionReviewed.php` (kind "claim").
- Test: `tests/Feature/Places/ReportPlaceTest.php`, `tests/Feature/Account/ClaimPlaceTest.php`, `tests/Feature/Account/MyPlacesScopeTest.php`.

**Interfaces:**
- Produces: `PlaceReportReason`:
  - `closed` "It's closed for good";
  - `wrong_hours` "The hours are wrong";
  - `wrong_location` "It's in the wrong place on the map";
  - `other` "Something else".
- Produces: `PlaceReportStatus` (`open`, `dismissed`, `confirmed`).
- Produces: table `place_reports`:
  - `place_id` FK CASCADE, `reason`, `note` VARCHAR(500) nullable, `status` default open;
  - `reporter_hash` CHAR(64): `hash_hmac('sha256', ip, app.key)`, never the IP itself;
  - `resolved_at` nullable, timestamps.
- Produces: `ReportPlaceAction::execute(Place, PlaceReportReason, ?string $note, string $reporterHash): PlaceReport`.
  - A reporter who already has an open report with the same reason on the place gets that report back; no new row.
  - Three open `closed` reports from different `reporter_hash` set `hidden_by_reports_at`.
- Produces: `DismissPlaceReportsAction::execute(Place)` (reports dismissed, `hidden_by_reports_at` cleared) and `ConfirmPlaceClosedAction::execute(Place)` (reports confirmed, `is_visible` false and locked, `hidden_by_reports_at` cleared).
- Produces: `POST /places/{slug}/report` → `places.report`, with `throttle:3,1` and a honeypot like 1E-a's.
  - The form is a `<details>` labeled "Report a problem" on the place page: reason radios, an optional note (500) and "Send report".
  - Every accepted post answers "Thanks! We'll take a look." It never reveals counts.
- Produces: the admin `PlaceReportResource`:
  - Navigation: "Reports", group "Guide", with the open-place count as the badge.
  - One row per place with open reports: Place, Reasons (counts per reason), Hidden ("Hidden by reports"/—), Last report.
  - Actions: "Keep showing" (dismiss), "Mark closed" (confirm), and "Edit place".
- Produces: table `place_claims`:
  - `place_id` FK CASCADE, `user_id` FK CASCADE;
  - `role` VARCHAR(120) ("Your role at the business"), `contact` VARCHAR(160) ("A business phone or email we can check");
  - `status` (`ReviewStatus` pending/approved/rejected), `review_note` nullable, `reviewed_at` nullable, timestamps.
- Produces: `ClaimPlaceAction::execute(User $member, Place $place, string $role, string $contact): PlaceClaim`. It refuses a place already claimed ("This page is already managed by its business.") and a second pending claim by the same member ("You've already asked to manage this page.").
- Produces:
  - `ApprovePlaceClaimAction::execute(PlaceClaim)` sets `places.claimed_by_id`, rejects any other pending claims on the place, and sends `SubmissionReviewed` (kind "claim", "You now manage {place}").
  - `RejectPlaceClaimAction::execute(PlaceClaim, ?string $note)` sends `SubmissionReviewed` with the note.
- Produces: `UpdateClaimedPlaceAction::execute(User $member, Place $place, array $data): Place`.
  - It requires `claimed_by_id === $member->id`, else throws `AuthorizationException`.
  - It edits `opening_hours` (≤ 255), `phone` (≤ 40), `website` (`SafeLink::web`), `description` (≤ 2,000, plain text) and the main photo (an upload through the existing member media path, source `Member`, the credit being the member's display name).
  - It locks every field it changes, and the change shows at once.
- Produces: the account panel:
  - "My places" lists the member's claimed places and their claims with status.
  - Edit is scoped by `PlaceRepository::claimedByQuery($member)`, so another place's edit URL answers 404.
  - "Is this your business? Claim this page" on the place page links `/account/places/claim/{slug}`. Signed-out visitors go through login.
- Produces: the admin `PlaceClaimResource`: "Claims", group "Members", with the pending count as the badge, the Approve and Reject (note) actions, and columns Place, Member, Role, Contact, Status, Asked.

- [ ] **Step 1: Write the failing tests**

```php
it('hides a place after three closed reports from three visitors', function (): void {
    $place = Place::factory()->create();
    foreach (['10.0.0.1', '10.0.0.1', '10.0.0.2'] as $ip) {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->post("/places/{$place->slug}/report", ['reason' => 'closed'])
            ->assertSessionHas('status', "Thanks! We'll take a look.");
    }
    expect($place->fresh()->hidden_by_reports_at)->toBeNull();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->post("/places/{$place->slug}/report", ['reason' => 'closed']);
    expect($place->fresh()->hidden_by_reports_at)->not->toBeNull();
    $this->get("/places/{$place->slug}")->assertNotFound();
    expect(PlaceReport::pluck('reporter_hash')->every(fn ($h) => strlen($h) === 64 && ! str_contains($h, '10.0.0')))->toBeTrue();
});
it('shows the place again when the owner keeps it, and hides it for good when the owner confirms', function (): void { … });
it('limits reports to three a minute', function (): void { … });
it('lets an approved claimant edit hours, phone and website, kept through the next import', function (): void { … });
it('refuses a second claim and a claim on a managed page', function (): void { … });
it('answers 404 on another place\'s edit page in the account', function (): void { … });   // Filament::setCurrentPanel('account') as in 1C
```

- [ ] **Step 2: Run them to fail.** Expected: FAIL.
- [ ] **Step 3: Implement** everything in the Interfaces block.
- [ ] **Step 4: Run the whole suite, Pint and Larastan.** Expected: PASS. Restart the worker (queued mail).
- [ ] **Step 5: Commit** — `feat(places): Report a problem with automatic hiding, and businesses claiming their page`

---

### Task 9: The Google Places switch (off)

**Files:**
- Create: `app/Services/Sources/Google/GooglePlacesClient.php`, `app/Services/Budget/MonthlyBudget.php`, `resources/views/site/partials/google-enrichment.blade.php`.
- Modify: `SiteSettings` (the section "Google Places": `google_places.on` default false, `google_places.monthly_cap` default 0), the place page, and the admin Place form (the `google_place_id` field, with the helper "Only the place ID is stored, as Google's terms require.").
- Test: `tests/Feature/Places/GooglePlacesSwitchTest.php`.

**Interfaces:**
- Produces: `MonthlyBudget::take(string $key, int $cap): bool`. It counts in the cache per `Y-m` in Chicago time, with a 40-day lifetime, and returns false once the count reaches `$cap`.
- Produces: `GooglePlacesClient::details(string $placeId): ?array`.
  - It calls `GET https://places.googleapis.com/v1/places/{id}` with the headers `X-Goog-Api-Key` (`LEC_GOOGLE_PLACES_KEY`) and `X-Goog-FieldMask: currentOpeningHours.openNow,rating,userRatingCount,googleMapsUri`.
  - It returns null on any error, so the page renders without it.
  - Nothing it returns is stored.
- Produces: the place page enrichment:
  - It renders only when the switch is on, a key is set, the place has a `google_place_id`, and `MonthlyBudget::take('google_places', cap)` passes.
  - It shows "Open now" or "Closed now", and "★ {rating} ({count}) on Google" linking `googleMapsUri`, with the text "Information from Google".
  - It never shows on our Leaflet map.
  - It runs on page view only: never in imports, lists or sections.
- Produces: Data feeds shows "Google Places: off" / "on, {n} of {cap} calls this month".

- [ ] **Step 1: Write the failing tests**
  - Off by default: no HTTP call is sent, even with a place id.
  - On, with a key and a cap of 2: the enrichment shows twice, then stops on the third view, with no third call.
  - An API error renders the page without the enrichment.
  - Nothing new is in the database after a view.
- [ ] **Step 2: Run them to fail.** Expected: FAIL.
- [ ] **Step 3: Implement** everything in the Interfaces block.
- [ ] **Step 4: Run the whole suite, Pint and Larastan.** Expected: PASS.
- [ ] **Step 5: Commit** — `feat(places): the Google Places switch, off, with a monthly cap and Google attribution`

---

### Task 10: Browser suite, manual check and the gate

**Files:**
- Modify: `app/Console/Commands/BrowserSeedCommand.php`. Add Actions `SeedBrowserPlacesAction` and `SeedBrowserActivitiesAction`:
  - three places in Destin: "E2E Harbor Grill" (restaurant), "E2E Gulf Hotel" (hotel), "E2E Fishing Museum" (museum);
  - two activities in Destin: "E2E Sunset Dolphin Cruise", "E2E Deep Sea Fishing";
  - the Booking.com pattern `https://www.booking.com/searchresults.html?ss={query}&aid=e2e`, switched on.
- Modify: `tests/Feature/Console/BrowserSeedCommandTest.php` (counts under the standing approval).
- Create: `tests/Browser/places.spec.ts` and `tests/Browser/activities.spec.ts`. Extend `tests/Browser/admin.spec.ts` (Places, Reports) and `tests/Browser/account.spec.ts` (claim a place).
- Create: `docs/manual-testing/2026-12-phase1d.md`.

- [ ] **Step 1: Extend the seed command test.** It is idempotent and seeds the items above. Run it to fail, implement, then run it to pass.
- [ ] **Step 2: Write the Playwright specs.** Both projects, `getByRole`/`getByLabel`, axe on every page:
  - **`places.spec.ts`:**
    - `/eat` shows the area chips, "E2E Harbor Grill" and the OSM credit;
    - the place page shows the map region, "Report a problem" and structured data;
    - sending a "wrong hours" report shows "Thanks! We'll take a look.";
    - `/stay` and "E2E Gulf Hotel" show "Check rates on Booking.com" with the affiliate note.
  - **`activities.spec.ts`:**
    - `/things-to-do` shows both parts and the category chips;
    - an activity page shows "Book on Viator" with `rel` containing `sponsored`;
    - "Things to do" is in the menu (desktop) and "Do" in the tabs (mobile).
  - **`account.spec.ts`:** the member claims "E2E Fishing Museum" and sees the claim in "My places" as "Waiting for review".
  - **`admin.spec.ts`:** the owner approves the claim (desktop only), and opens Places and Reports.
- [ ] **Step 3: Run the browser suite**

Run: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test`
Expected: every spec passes in both projects.

- [ ] **Step 4: Run the full gate**

Run: `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95 && docker compose exec app vendor/bin/phpstan analyse && docker compose exec app vendor/bin/pint --test`
Expected: all green, with coverage ≥ 95 %. Close gaps with tests, never exclusions.

- [ ] **Step 5: Write the manual check, then do it yourself** in a real browser at `http://localhost:8110`. Record each result, each step ending ✅ or ❌ with a note:
  1. Run `lec:import osm_places` live. Open `/eat` and `/stay` at 390 px, and three places in different towns. Check the names, kinds, addresses and pins against openstreetmap.org.
  2. Open a beach page and a town page. Check "Places to eat nearby" and "Things to do nearby" show near things with distances.
  3. Report a place closed from three different browsers (or with three cleared sessions and `REMOTE_ADDR` varied through the dev proxy if needed). Check it disappears, then "Keep showing" in Reports brings it back.
  4. As a member, claim a place. Approve the claim as the owner, change its hours as the member, run `lec:import osm_places` again, and check the hours are kept.
  5. Paste a Booking.com pattern in Settings, switch it on, and check a hotel page's button opens the encoded search.
- [ ] **Step 6: Commit** — `test: places and things-to-do browser suite, seed data and the 1D gate`

---

## Before launch (owner, not code)

- **Viator:**
  - Sign up as a Viator affiliate.
  - Generate the API key at once in the partner account (Tools → Affiliate API), and set `LEC_VIATOR_KEY` on the server.
  - "Things to do" then fills with tours the next morning.
  - Optionally set `LEC_VIATOR_CAMPAIGN`.
- **Booking.com (through CJ) and Expedia (Travel Creator Program):**
  - Apply to each. Once approved, copy a search link from each partner's link tool into Settings → Affiliate programs, with `{query}` where the search text goes, and switch it on.
  - Expedia's program is aimed at creators. Ask whether a guide website qualifies.
- **GetYourGuide:**
  - Join the affiliate program and paste its search link pattern the same way.
  - Ask for Partner API access. The API adapter is a deferred item.
- **Stock pictures:** pick one per category in Settings → Category pictures (Unsplash or Pexels, with the photographer's credit filled in).
- **Google Places** stays off. Turning it on needs a Google Cloud key with billing and a monthly cap.
