# Phase 1E-b — Category Sponsor, Lighthouse and Launch Readiness Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Close Phase 1 so the owner can launch:
- **Category sponsor:** the last ad slot ("category sponsor", for example "Fishing trips") shows the owner's own ads on Eat, Stay and Things to do.
- **Lighthouse:** every public page type meets fixed Lighthouse scores on a phone, checked by one command.
- **Launch readiness:** `lec:launch:check` says what still blocks a launch, and a checklist walks the owner through everything outside the code.

**Architecture:**
- **Category sponsor:**
  - Own ads (`HouseAd`) gain `categories`, a list of category keys:
    - the place categories `eat`, `stay` and `do`;
    - the activity categories (`fishing`, `dolphins`, …).

    These are the same keys as the "Category pictures" settings.
  - `HouseAdRepository::pick()` filters by category only when the caller passes categories.
  - `SponsoredCards::forCategory()` feeds the Eat/Stay list and the Things to do list. Each shows the `inline` sponsored card under its chips.
- **Lighthouse:**
  - A Node runner in the Playwright container audits a fixed list of seeded pages with the `lighthouse` package, as a phone (Lighthouse's default).
  - It fails on any page under the thresholds.
  - The baseline run (2026-12-22, below) decides the fixes in Task 2.
- **Launch readiness:**
  - `LaunchCheck` (a Service) returns one result per check, each Pass, Warn or Fail.
  - The `lec:launch:check` command prints the results and exits 1 on any Fail.
  - `docs/launch-checklist.md` gathers every "before launch" item the earlier phases left, in the order to do them.

**Tech Stack:** PHP 8.4, Laravel 13, Filament 5, MySQL 8.4, Blade, Tailwind CSS 4 (Vite), Alpine, Leaflet, Pest 4, Playwright + `@axe-core/playwright`, Lighthouse 12 (npm, dev only), nginx, Caddy 2.

**Spec:** `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md`. The sections this plan implements:
- 6.7: "home page feature, area page sponsor, category sponsor (for example "Fishing trips"), sponsored "Beach conditions" section"; "Every ad is labeled "Sponsored""; "Unsold slots rotate the owner's own ads".
- 7, Phase 1: "the owner's own ads shown in every ad slot", and "Done when the site is live with fresh data across all six areas and the owner can publish a beach page with live sections."
- 3, the anti-goals "Stale data" and "Ads that are not clearly labeled".

Earlier plans, whose Interfaces blocks describe the code this plan extends:
- `docs/superpowers/plans/2026-12-22-phase1e-a-ads-signup-legal-deploy.md`, for `AdSlot`, `HouseAd`, `SponsoredCards`, the sponsored-card partial, `ProductionFilesTest` and the runbook;
- `docs/superpowers/plans/2026-12-22-phase1d-places-stays-things-to-do.md`, for `PlaceIndexController`, `ActivityIndexController` and the browser seed of places.

**Where it runs:**
- In the main checkout, on branch `phase-1e-b-sponsor-lighthouse-launch`, cut from `main` at 154d752.
- One stack (`lec_*`, http://localhost:8110).

**Lighthouse baseline** (2026-12-22, dev stack after `lec:browser:seed`, mobile, outside hosts blocked):
- **Scores:**
  - Performance is 89–99; the home page is the lowest (89–92, LCP 3.0–3.4 s).
  - Accessibility is 97–100; Best practices and SEO are 100 everywhere.
- **Failing audits:**
  - `target-size` on the Leaflet markers (22 × 22 px) of the home page and beach maps;
  - `heading-order` on `/eat` and `/stay` (h1, then the cards' h3);
  - `uses-long-cache-ttl` and `uses-text-compression` everywhere: nginx sets no cache lifetime and no compression; production compresses only at Caddy;
  - on the home page, the hero image's request starts about 2 s late: LCP "load delay", although it already has `fetchpriority="high"`.
- **Not acted on:**
  - `unused-javascript`: 49 KiB of `site.js`, and the map bundle on pages with a map;
  - the hotlinked feed pictures on `/events`. Those are an owner question, under "Owner questions" at the end of this plan.

## Global Constraints

- Everything in `AGENTS.md` applies. In particular:
  - every PHP command runs in the container (`docker compose exec app …`);
  - `declare(strict_types=1)`, final classes, typed everything;
  - writes go through an Action, and every database read or write through a Repository;
  - US English;
  - the test suite never touches the network;
  - "Never weaken a test to make it pass";
  - Pint `--dirty` after PHP changes; Larastan level 6;
  - coverage ≥ 95 % at plan close.
- Sponsored content is always labeled "Sponsored". Every ad link carries `rel="nofollow sponsored noopener"`, which the existing partial already does.
- Text passes WCAG AA. The axe checks in Playwright allow no serious or critical violations.
- Migrations of this plan are dated `2026_12_24_1xxxxx`.
- Commit messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Standing approval: section-list and count-only test expectations may be updated without asking (for example, the browser seed test's list of seeded ads).

## Review Focus

1. **A category sponsor never shows on the wrong page.**
   - An ad for `fishing` is absent from `/eat`, `/stay` and the unfiltered `/things-to-do`.
   - An ad for one area is absent from the other areas' lists.
   - An inactive or expired ad never shows.
   - Tests in Task 1.
2. **Adding categories doesn't take ads out of their other slots.** An ad in the home feature and category sponsor slots, with categories `["fishing"]`, still shows on the home page. Tests in Task 1.
3. **No ad, no trace.** A category page with no matching ad renders no "Sponsored" text, no empty box and no layout shift. Tests in Task 1, and Lighthouse's CLS in Task 2.
4. **The Lighthouse runner fails loudly.**
   - A page that answers 404 or 500, or can't be reached, is a failure, never a skipped page.
   - A failure names the page, the category, its score and the audits under 0.9.
   - Tests in Task 2.
5. **The launch check never passes a site that would launch broken, and never breaks on a fresh one.**
   - Debug on, an `http://` URL, the log mailer, "hide from search" on or a missing legal page each fails.
   - A source that is only "Not connected" (no key) warns but doesn't fail.
   - The check runs on an empty database without an exception.
   - Tests in Task 3.

---

### Task 1: The category sponsor slot on Eat, Stay and Things to do

**Files:**
- Create: `database/migrations/2026_12_24_100000_add_categories_to_house_ads.php`, `app/Support/AdCategories.php`, `tests/Feature/Ads/CategorySponsorTest.php`
- Modify: `app/Models/HouseAd.php`, `database/factories/HouseAdFactory.php`, `app/Actions/HouseAd/SaveHouseAdAction.php`, `app/Repositories/HouseAdRepository.php`, `app/Services/Ads/SponsoredCards.php`, `app/Filament/Admin/Resources/HouseAds/HouseAdResource.php`, `app/Http/Controllers/Site/PlaceIndexController.php`, `app/Http/Controllers/Site/ActivityIndexController.php`, `resources/views/site/places/index.blade.php`, `resources/views/site/activities/index.blade.php`, `app/Actions/HouseAd/SeedBrowserHouseAdsAction.php`, `tests/Feature/Console/BrowserSeedCommandTest.php`, `tests/Browser/activities.spec.ts`, `docs/superpowers/deferred/2026-12-phase1e-a-minors.md`

**Interfaces:**
- Consumes:
  - `AdSlot::CategorySponsor`;
  - `HouseAdRepository::pick(AdSlot, list<int> $areaIds, CarbonImmutable $day): ?HouseAd`;
  - `SponsoredCards::for()`;
  - the partial `site.partials.sponsored-card` with `variant` `band` or `inline`;
  - `PlaceCategory`, `ActivityCategory`, `CurrentTown`.
- Produces:
  - **The column:** `house_ads.categories`, JSON, nullable. It is cast to `array` on `HouseAd` and added to `#[Fillable]`. Null or `[]` means "every category page".
  - **`App\Support\AdCategories` (final):**
    - `options(): array<string, string>`: the key-to-label map in this order: `eat` "Eat", `stay` "Stay", `do` "Things to do", then each `ActivityCategory` as "Things to do: {label}" (for example `fishing` "Things to do: Fishing trips").
    - `keys(): list<string>`.
  - **`HouseAdRepository::pick(AdSlot $slot, array $areaIds, CarbonImmutable $day, array $categories = []): ?HouseAd`:** when `$categories` isn't empty, only ads whose `categories` are null, `[]`, or contain one of them. With `[]`, no category filter.
  - **`HouseAdRepository::findByHeadline(string $headline): ?HouseAd`** and **`HouseAdRepository::activeExcept(list<string> $headlines): Collection<int, HouseAd>`:** they move the seed's queries out of the Action (1E-a deferred minor 3, first half).
  - **`SponsoredCards::forCategory(list<string> $categories, ?Area $area): ?HouseAd`:**
    - It picks `AdSlot::CategorySponsor`.
    - The areas are `[$area->id]` when an area is given. Otherwise they are the visitor's town's areas (`CurrentTown`), or `[]`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Ads/CategorySponsorTest.php`:
  - **Setup:** seed `AreaSeeder`. Create a `Media`, and ads with `HouseAd::factory()`, giving `slots`, `categories`, `area_ids` and `headline` explicitly.
  - **"shows the category sponsor of Eat on the Eat list only":** an ad with categories `["eat"]`.
    - `/eat` contains its headline, "Sponsored" and `rel="nofollow sponsored noopener"`.
    - `/stay` doesn't contain the headline.
  - **"shows an ad without categories on every category page":** `categories` null. Its headline appears on `/eat`, `/stay` and `/things-to-do`.
  - **"shows a fishing sponsor on the fishing chip only, and a things-to-do sponsor under every chip":** ads A `["fishing"]` and B `["do"]`, fixed with `travelTo` so that `pick()` rotates on a known day.
    - `/things-to-do?category=fishing` shows A or B: assert that the shown headline is one of the two.
    - With only A active: `/things-to-do` doesn't show A, and `/things-to-do?category=fishing` shows A.
    - With only B active: `/things-to-do?category=dolphins` shows B.
  - **"keeps an area's category sponsor in its area":** `area_ids` = [the Destin area's id], categories `["eat"]`.
    - `/eat?area=destin` shows it.
    - `/eat?area=pensacola` doesn't.
  - **"never shows an ad that is off or out of its dates":** `is_active` false, or `ends_on` yesterday. `/eat` doesn't show it.
  - **"keeps showing a category ad in its other slots":** slots `[home_feature, category_sponsor]` and categories `["fishing"]`. `SponsoredCards::for(AdSlot::HomeFeature, new PageContext(null, null))` returns it.
  - **"shows nothing on a category page without an ad":** `/eat` contains neither "Sponsored" nor `data-sponsored-card`.
  - **"saves categories and refuses unknown ones":**
    - `SaveHouseAdAction` with categories `["eat", "eat", "fishing"]` stores `["eat", "fishing"]`.
    - With `["golf"]`, it throws a `ValidationException` on `categories.0` with the message "Pick categories from the list."
    - With no categories, it stores `[]`.
  - **"asks for categories only for the category sponsor slot":** on the Create page (`CreateHouseAd`), `assertFormFieldIsHidden('categories')`. After `fillForm(['slots' => ['category_sponsor']])`, `assertFormFieldIsVisible('categories')`.
  - **"lists the category keys of places and activities":** `AdCategories::keys()` equals `['eat', 'stay', 'do', ...ActivityCategory values]`, and `options()['fishing']` is "Things to do: Fishing trips".

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact tests/Feature/Ads/CategorySponsorTest.php`
Expected: FAIL. The `categories` column is missing, along with `AdCategories` and `forCategory`.

- [ ] **Step 3: Implement**
  - **Data:** the migration, then the model's cast and fillable, and the factory default `categories => null`.
  - **`AdCategories`:** build it from the two enums. No separate list.
  - **`SaveHouseAdAction`:**
    - Add `categories` to FIELDS and to `current()`.
    - Rules: `['nullable', 'array']` and `categories.*` `['string', Rule::in(AdCategories::keys())]`, with the message `categories.*.in` "Pick categories from the list."
    - Store the unique values as a list; nothing becomes `[]`.
  - **`pick()`:** add the category filter: `whereNull('categories')->orWhereJsonLength('categories', 0)->orWhereJsonContains(...)` for each key, inside one `where` group, applied only when `$categories !== []`.
  - **`SponsoredCards::forCategory()`:** as in Interfaces.
  - **Controllers:** each passes `'sponsor'` to its view.
    - `PlaceIndexController`: `forCategory([$category->value], $area)`.
    - `ActivityIndexController`: `forCategory($activityCategory === null ? ['do'] : [$activityCategory->value, 'do'], $area)`. Place-group chips count as `['do']`.
  - **Views:**
    - `places/index` and `activities/index`: `@if ($sponsor)`, then `<div class="mx-auto mt-4 max-w-7xl px-4 md:px-6">@include('site.partials.sponsored-card', ['ad' => $sponsor, 'variant' => 'inline'])</div>`, directly under the kinds `<nav>`. Where a page has no kinds nav, it goes under the areas nav.
    - Ruling for the executor to keep: the inline card, at the top. It is labeled, small and above the results. A full band before the list would push the results a screen down on a phone.
  - **Dashboard:** in `HouseAdResource`, after the Areas select, add `Select::make('categories')->label('Category pages')->multiple()->options(AdCategories::options())->visible(fn (Get $get): bool => in_array('category_sponsor', (array) $get('slots'), true))->helperText('Leave empty to show it on every category page.')`. Make `slots` `->live()`.
  - **Deferred file:** in `docs/superpowers/deferred/2026-12-phase1e-a-minors.md`, remove item 5, "Category sponsor can be picked but shows nowhere". It is fixed here.

- [ ] **Step 4: Run them to pass**

Run: `docker compose exec app php artisan test --compact tests/Feature/Ads/CategorySponsorTest.php`
Expected: PASS.

- [ ] **Step 5: The browser seed and the browser check**
  - **`SeedBrowserHouseAdsAction`:**
    - Add `'category_sponsor' => 'E2E fishing sponsor'` with categories `["fishing"]`; the other three keep `[]`.
    - Look ads up through `findByHeadline()` and `activeExcept()`.
  - **`BrowserSeedCommandTest`:** "seeds one running own ad per placed slot…" now expects four headlines and slot lists. This is a list update under the standing approval. It also checks that `categories` of the fishing ad is `["fishing"]`.
  - **`activities.spec.ts`:** a new test, "the fishing chip shows its sponsor, labeled". Open `/things-to-do?area=destin&category=fishing`. Then:
    - `getByText('Sponsored', { exact: true })` is visible;
    - the link `/E2E fishing sponsor/` has `rel` matching `/sponsored/`;
    - axe passes;
    - `/things-to-do?area=destin` has no "E2E fishing sponsor".

Run: `docker compose exec app php artisan test --compact --filter='BrowserSeedCommandTest|CategorySponsorTest' && docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test tests/Browser/activities.spec.ts`
Expected: PASS in both projects.

- [ ] **Step 6: Commit** — `feat(ads): the category sponsor slot on Eat, Stay and Things to do`

---

### Task 2: Lighthouse thresholds and the fixes they need

**Files:**
- Create: `tests/Lighthouse/run.mjs`, `tests/Lighthouse/pages.mjs`, `tests/Lighthouse/check.mjs`, `tests/Lighthouse/check.test.mjs`, `tests/Feature/Site/PerformanceMarkupTest.php`
- Modify:
  - `package.json`, `package-lock.json`, `.gitignore`
  - `docker/nginx/default.conf`, `tests/Feature/Deploy/ProductionFilesTest.php`
  - `resources/js/map.js`, `resources/css/site.css`, `tests/Browser/beaches.spec.ts`
  - `resources/views/site/places/index.blade.php`
  - `resources/views/components/site/picture.blade.php`, the site layout's `<head>`
  - `AGENTS.md`

**Interfaces:**
- Consumes:
  - the seeded pages of `lec:browser:seed`: `/e2e-page`, `/blog/e2e-post`, the E2E places and activities, and the event "E2E Boat Parade";
  - `productionFile()` in `ProductionFilesTest`.
- Produces:
  - `npm run lighthouse`, runnable as `docker compose --profile e2e run --rm playwright npm run lighthouse`. It exits 0 only when every page meets the thresholds.
  - `tests/Lighthouse/check.mjs` exports `failures(report, thresholds): string[]`.
  - `THRESHOLDS = { performance: 90, accessibility: 100, 'best-practices': 100, seo: 100 }`.

**Runner rules** (decided here; not open to the executor):
- **Package:** `lighthouse` as an exact-pinned devDependency: `npm i -D -E lighthouse@12`, run in the Playwright container.
- **Chrome:** the Playwright image's Chromium. `CHROME_PATH` is the first match of `/ms-playwright/chromium-*/chrome-linux*/chrome`, with flags `--headless=new --no-sandbox`.
- **Reaching the site:**
  - Audit `http://localhost:{port}`, where `{port}` comes from `PLAYWRIGHT_APP_URL` (default `http://localhost:8110`).
  - Before auditing, the runner starts a TCP forward from `127.0.0.1:{port}` to `webserver:80` with Node's `net` module. Page and media URLs then share APP_URL's host, and `localhost` counts as a secure origin.
- **No outside traffic:** add the Chrome flag `--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE localhost`. Nothing outside the stack loads, including tiles and feed pictures.
- **Form factor:** Lighthouse's default mobile, with simulated throttling, categories performance, accessibility, best-practices and seo.
- **Pages** (`pages.mjs`):
  - `/`, `/beaches`, `/beaches/navarre-beach`, `/events`, `/towns/destin`, `/towns/destin/this-weekend`, `/areas/destin`;
  - `/eat`, `/stay`, `/things-to-do`, `/places/e2e-harbor-grill-destin`, `/places/e2e-gulf-hotel-destin`, `/things-to-do/e2e-sunset-dolphin-cruise`;
  - `/blog`, `/blog/e2e-post`, `/newsletter`, `/privacy`, `/e2e-page`;
  - the event page: the first `href` on `/events?area=destin` whose path starts with `/events/e2e-boat-parade`. Not found is a failure.
- **Each page:**
  - First a plain `fetch`: anything but 200 is a failure, "{path} answered {status}".
  - Then the audit. Each category under its threshold is one failure line: "{path}: {category} {score} < {threshold} ({audit ids scoring < 0.9})".
  - Reports are written to `lighthouse-report/{slug}.html`, which is git-ignored.
  - All failures print at the end; the exit code is 1 when there are any.

- [ ] **Step 1: Write the failing checks**
  - **`tests/Lighthouse/check.test.mjs`,** using `node:test` and `node:assert`, run by `node --test tests/Lighthouse/`:
    - `failures()` on a report with performance 0.89 returns one line containing "performance 89 < 90" and the id of an audit scoring 0.5;
    - on a report scoring 1 everywhere, it returns `[]`;
    - on a report missing a category, it returns a line "… seo missing".
  - **`ProductionFilesTest`:**
    - "caches the built assets for a year and the media for 30 days": `docker/nginx/default.conf` contains a `location ^~ /build/assets/` block with `Cache-Control "public, max-age=31536000, immutable"`, and the `/storage/` block contains `expires 30d`.
    - "compresses text in nginx": it contains `gzip on;`, and `gzip_types` includes `text/css` and `application/javascript`.
    - "repeats the security headers in every location that adds a header": each `location` block with an `add_header` also has `X-Content-Type-Options`. This is nginx's add_header inheritance rule.
  - **`PerformanceMarkupTest`:**
    - "preloads the home hero picture": with the seeded home page and a hero picture, `/` has in `<head>` a `<link rel="preload" as="image"` with `imagesrcset`, `imagesizes="100vw"` and `fetchpriority="high"`, before the stylesheet's `<link`. Only one such preload per page.
    - "gives the Eat and Stay lists an h2 before their cards": in the HTML of `/eat` with one listed place, the first `<h2` comes before the first `<h3`.
  - **`beaches.spec.ts`:** "map markers are at least 24 px": on `/beaches/navarre-beach`, every `.lec-marker` has a `boundingBox()` width and height ≥ 24.

- [ ] **Step 2: Run them to fail**

Run: `docker compose --profile e2e run --rm playwright node --test tests/Lighthouse/ ; docker compose exec app php artisan test --compact --filter='ProductionFilesTest|PerformanceMarkupTest'`
Expected: FAIL. `check.mjs` is missing, the nginx directives are missing, there is no preload, and the h3 comes first.

- [ ] **Step 3: Implement the fixes**
  - **nginx:**
    - `gzip on; gzip_vary on; gzip_types text/css application/javascript application/json image/svg+xml;` at server level.
    - `location ^~ /build/assets/ { add_header Cache-Control "public, max-age=31536000, immutable" always; ` plus the four security headers, ` try_files $uri =404; }`.
    - `expires 30d;` in the `/storage/` block.
    - Caddy's `encode` leaves responses that are already encoded alone.
  - **Markers:** `map.js` uses `iconSize: [24, 24], iconAnchor: [12, 12]`; `.lec-marker` in `site.css` follows (WCAG 2.5.8, 24 px).
  - **Heading order:** `places/index` gets `<h2 class="sr-only">{{ $category->label() }} places</h2>` before the cards grid.
  - **Hero preload:**
    - `x-site.picture` with `eager` pushes, once per request (`@once` plus `@push('preload')`), a `<link rel="preload" as="image" href="{src}" imagesrcset="{srcset}" imagesizes="{sizes}" fetchpriority="high">`.
    - The layout prints `@stack('preload')` in `<head>`, before `@vite`.
  - **Runner:** `check.mjs`, `pages.mjs` and `run.mjs` as in "Runner rules". `package.json` scripts: `"lighthouse": "node tests/Lighthouse/run.mjs"`, `"test:lighthouse": "node --test tests/Lighthouse/"`. Add `lighthouse-report/` to `.gitignore`.
  - **AGENTS.md:** item 6 under "Test suite (mandatory)": "**Lighthouse** — `docker compose --profile e2e run --rm playwright npm run lighthouse` after `lec:browser:seed`: every audited page scores at least 90 for performance and 100 for accessibility, best practices and SEO, as a phone. Run at plan close."

- [ ] **Step 4: Run the checks and the audit**

Run: `docker compose --profile e2e run --rm playwright npm run test:lighthouse && docker compose exec app php artisan test --compact --filter='ProductionFilesTest|PerformanceMarkupTest' && docker compose restart webserver && docker compose --profile e2e run --rm playwright npm run build && docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test tests/Browser/beaches.spec.ts && docker compose --profile e2e run --rm playwright npm run lighthouse`
Expected:
- every check passes;
- the audit prints no failures and exits 0;
- the home page's performance is ≥ 90 on three runs in a row.

If an audit still fails:
- Fix the page, test first wherever the fix can be pinned in Pest or Playwright, and record a `Ruling:` for anything that can't.
- Never lower a threshold or drop a page without the owner's approval.

- [ ] **Step 5: Commit** — `perf: Lighthouse thresholds for every page type, with caching, compression, 24 px markers, a hero preload and the list headings`

---

### Task 3: `lec:launch:check` and the launch checklist

**Files:**
- Create: `app/Enums/LaunchCheckLevel.php`, `app/Data/LaunchCheckResult.php`, `app/Services/Launch/LaunchCheck.php`, `app/Console/Commands/LaunchCheckCommand.php`, `tests/Feature/Console/LaunchCheckCommandTest.php`, `docs/launch-checklist.md`
- Modify: repositories as listed in Interfaces, `docs/runbook.md`

**Interfaces:**
- Consumes:
  - `SourceHealth::all(): list<SourceStatus>`, where `isStale` and `problem` apply and `ImportSource::isEnabled()` decides "Not connected.";
  - `PageRepository::findPublishedBySlug()` and `home()`;
  - `Settings::get()`;
  - `HouseAdRepository::pick()`;
  - `AreaRepository::ordered()`.
- Produces:
  - **`LaunchCheckLevel`:** a backed enum with `Pass = 'pass'`, `Warn = 'warn'`, `Fail = 'fail'`.
  - **`LaunchCheckResult`:** readonly, with `(string $label, LaunchCheckLevel $level, ?string $detail = null)`.
  - **`LaunchCheck::run(): list<LaunchCheckResult>`**, in the order of the table below.
  - **The command `lec:launch:check`:**
    - one line per result, "✅", "⚠️" or "❌", then the label and " — {detail}" when there is one;
    - then "{n} blocking, {m} to look at.";
    - exit 1 when any result is Fail, else 0.
  - **New repository reads** (each a small method, tested through the command):
    - `UserRepository::ownerExists(): bool`;
    - `EventRepository::listedUpcomingCountInTowns(list<int> $townIds, CarbonImmutable $until): int`;
    - `PlaceRepository::listedCountInTowns(list<int> $townIds): int`;
    - `BeachRepository::visibleCountInTowns(list<int> $townIds): int` (counts what `visibleInTowns()` lists).

**The checks** (labels and details are exact copy):

| # | Label | Fail when | Warn when |
|---|---|---|---|
| 1 | "Production mode" | `app.env` ≠ `production` or `app.debug` true ("APP_ENV=… APP_DEBUG=…") | — |
| 2 | "Secure address" | `app.url` doesn't start with `https://` ("APP_URL is {url}") | — |
| 3 | "Mail can leave the server" | `mail.default` is `log` or `array` ("MAIL_MAILER is {value}") | — |
| 4 | "Visible to search engines" | setting `seo.noindex_all` is on ("Settings → SEO defaults → Hide the whole site from search engines") | — |
| 5 | "Home page published" | `PageRepository::home()` is null or unpublished | — |
| 6 | "Legal pages published" | any of `privacy`, `terms`, `affiliate-disclosure` isn't published (detail lists the missing ones) | — |
| 7 | "An owner can sign in" | no owner user ("Run lec:owner {email}") | — |
| 8 | "Contact for the data sources" | `lec.sources.contact` is empty ("Set LEC_SOURCES_CONTACT") | — |
| 9 | "Data feeds are fresh" | any enabled source is stale or never ran (detail: the labels, comma-separated) | any source is not connected (detail: the labels) |
| 10 | "Fresh data in every area" | an area of `AreaRepository::ordered()` has no visible beach, no listed place, or no listed event in the next 14 days, Chicago time (detail: "{area}: no events, no places") | — |
| 11 | "Map tiles" | — | `lec.maps.tile_url` is empty ("Maps show without a background") |
| 12 | "Default share image" | — | setting `seo.default_og_media_id` is empty |
| 13 | "Own ads in every slot" | — | a slot of `AdSlot::cases()` has no ad running today for every area (detail: slot labels) |
| 14 | "Affiliate programs" | — | none of `AffiliateProgram::cases()` is switched on ("No booking links yet") |

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Console/LaunchCheckCommandTest.php`:
  - **"fails a fresh database without crashing":** with no seed, `lec:launch:check` exits 1. The output contains "❌ Home page published" and "❌ Legal pages published", and no exception.
  - **"passes a site that is ready":**
    - Set config: `app.env` `production`, `app.debug` false, `app.url` `https://liveemeraldcoast.com`, `mail.default` `smtp`, `lec.sources.contact` `ops@example.test`.
    - Seed: `AreaSeeder`; per area one listed beach, one listed place and one event in 3 days; the home page and the three legal pages (`InstallLegalPagesAction`); an owner.
    - For every enabled source, one successful import run now.
    - One running ad per slot; a default share image; one affiliate program on.
    - It exits 0, and every line starts with ✅. Ticketmaster and Viator without keys make a ⚠️ line under 9, which still exits 0. Assert that exact ⚠️ line.
  - **"fails each blocker on its own":** a dataset of the ready state with one change, asserting the ❌ line and exit 1:
    - `app.debug` true;
    - `app.url` `http://…`;
    - `mail.default` `log`;
    - `seo.noindex_all` on;
    - the `terms` page unpublished: the detail names "terms";
    - an area without events: the detail names that area.
  - **"warns but passes without tiles, share image, ads or affiliates":** the ready state minus those four gives four ⚠️ lines and exit 0.

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact tests/Feature/Console/LaunchCheckCommandTest.php`
Expected: FAIL. The `lec:launch:check` command doesn't exist yet.

- [ ] **Step 3: Implement** the enum, the data class, the service with the 14 checks in table order, the command and the repository reads.
  - The service only reads, so no Action.
  - Config values are read with `config()`; settings through `Settings`.

- [ ] **Step 4: Run them to pass**

Run: `docker compose exec app php artisan test --compact tests/Feature/Console/LaunchCheckCommandTest.php`
Expected: PASS.

- [ ] **Step 5: Write `docs/launch-checklist.md`**, for the owner, in the order to do things. Each item says where and how in one or two lines. It gathers every "Before launch (owner, not code)" item of the deferred files from 1B, 1C, 1D and 1E-a, and the 1D plan's list:
  1. **Server:**
     - VPS and DNS (runbook 1–2);
     - the mail service with SPF, DKIM and DMARC (runbook 7);
     - `.env` keys: `LEC_SOURCES_CONTACT`, `LEC_MAP_TILE_URL`, and Stadia Maps' domain authentication;
     - the first deploy (runbook 3).
  2. **Accounts and keys:** each with what turns on when it's set.
     - Ticketmaster, including the question to Ticketmaster about an ad-supported guide;
     - Viator;
     - Booking.com via CJ, Expedia, GetYourGuide;
     - Google Places stays off.
  3. **In the dashboard:**
     - review the three legal pages (a draft, not legal advice) and set `site.contact_email`;
     - add the "Events in this area" and "Sponsored card" sections to an existing home page;
     - own ads for each slot, the category sponsor included;
     - the stock picture per category;
     - the default share image and social profiles;
     - turn off "Hide the whole site from search engines".
  4. **Check:** run `docker compose exec app php artisan lec:launch:check` on the server until no ❌ is left. Read each ⚠️.
  5. **After launch:**
     - verify the domain in Google Search Console and Bing Webmaster Tools, and submit `/sitemap.xml`;
     - send a test mail to a deliverability checker;
     - watch Data feeds for 48 hours;
     - do the backup restore check (runbook 6).
  6. **Waiting on others:** the event feeds that need an agreement; the beach flags and water quality permissions (from 1B and 1C).

   Add to `docs/runbook.md`, after the first deploy: "Run `docker compose exec app php artisan lec:launch:check`. It lists what still blocks the launch."

- [ ] **Step 6: Commit** — `feat(launch): lec:launch:check and the launch checklist`

---

### Task 4: The 1E-b gate and the manual check

**Files:**
- Create: `docs/manual-testing/2026-12-phase1e-b.md`

- [ ] **Step 1: Run the full gate**

Run: `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95 && docker compose exec app vendor/bin/phpstan analyse && docker compose exec app vendor/bin/pint --test && docker compose --profile e2e run --rm playwright npm run build && docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test && docker compose --profile e2e run --rm playwright npm run lighthouse`
Expected: all green, with coverage ≥ 95 % and the Lighthouse run free of failures. Close coverage gaps with tests.

- [ ] **Step 2: Write the manual check, then do it in the browser at http://localhost:8110.** Record each result as ✅ or ❌ with a note:
  1. In Ads → Own ads, create an ad for the "Category sponsor" slot with "Things to do: Fishing trips" and the Miramar Beach / Destin area. Open `/things-to-do?area=destin&category=fishing` at the narrowest window. Check:
     - the inline card, labeled "Sponsored";
     - its link opens the ad's address;
     - the card isn't on `/things-to-do?area=pensacola&category=fishing`.
  2. Open the Lighthouse HTML report of the home page (`lighthouse-report/`). Check the four scores and that the LCP element is the hero picture.
  3. Run `lec:launch:check` in development. Check:
     - the ❌ lines (production mode, secure address, mail) read clearly;
     - every other line matches the dev site's real state.
  4. Read `docs/launch-checklist.md` from top to bottom. Check that every step says where to do it, and that nothing in the deferred files' "Before launch" lists is missing.

  Afterwards, delete the dev ad created in step 1.

- [ ] **Step 3: Commit** — `test: the 1E-b gate and manual check`

---

## Owner decisions (2026-12-22)

- **Event pictures from the feeds stay as they are:** shown straight from the source's server, loaded lazily. Storing resized copies is not done for now.
- **The business's photo replaces the owner's pick.** The 1D behavior stays: a managing business's upload becomes the main photo, and the owner can put theirs back from the place page.
