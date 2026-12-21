# Phase 1B — Beaches and Conditions Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every named beach on the coast gets a page with today's conditions (rip current risk, surf, weather, alerts, water temperature, tides, UV, red tide, water-quality link, "check the posted flag") and a map of its public access points; the conditions strip and the beach live sections run on real data that refreshes itself; the owner sees each data feed's health.

**Architecture:** An import framework (`Importer` contract, `RunImportAction`, `import_runs`, a scheduled job per source, a Data feeds screen) feeds two kinds of storage: **items** (beaches, access points, red tide samples, water-quality sites; owner edits win, missing items are hidden, never deleted) and **readings** (`conditions_readings`, one latest JSON reading per kind and station, read through typed DTOs). `BeachConditionsService` assembles a beach's conditions from the stations the beach links to, drops anything stale, and feeds the strip (`ConditionsProvider`) and the live sections. Beach pages follow the town-page pattern (automatic sections + an optional owner intro page). Maps are Leaflet on Stadia Maps tiles, loaded only on pages that have a map.

**Tech Stack:** PHP 8.4, Laravel 13, Filament 5, MySQL 8.4, Blade, Tailwind CSS 4 (Vite), Alpine, Leaflet 1.9, Pest 4, Playwright + `@axe-core/playwright`, Pint, Larastan level 6, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md` (sections 6.1 "Beaches vs. access points" and "Town and beach pages", 6.2 rows Weather/Rip current/Flags/Tides/UV/Red tide/Beach access, "Maps", "Rules for every import", 6.3, 6.4 live sections, 6.9 "Data feeds"). Phase 1A plan: `docs/superpowers/plans/2026-12-19-phase1a-foundation.md` (its Interfaces blocks describe the code this plan extends).

**Source research (2026-12-21, checked live):** the endpoints, fields and terms below were verified against the live services. Recorded responses are committed under `tests/Fixtures/http/{nws,noaa,epa,fwc,fdoh,fdep,walton}/`; tests fake HTTP with them and never touch the network.

## Global Constraints

- Everything in `AGENTS.md` applies: stack, layering (thin entry points → Action/Service → Repository → Model), `declare(strict_types=1)`, `final` classes, typed everything, PHPDoc over inline comments, `id` BIGINT, UTC storage and `America/Chicago` display, enum columns `VARCHAR(32)` cast to backed enums, lat/lng `DECIMAL(10,7)`, FKs `RESTRICT` unless stated, US English, `lec:*` commands, `LEC_` env prefix.
- "External calls through `Illuminate\Http\Client`, no vendor SDKs." Every outside call goes through `SourceHttp::client()` (Task 1). The test suite never touches the network (`Http::preventStrayRequests()`); every client test uses `Http::fake()` with a fixture.
- Spec 6.2 import rules, verbatim: "An import never overwrites what the owner edited by hand. The owner can enrich or override any imported item (photos, text, hide it)." "Items a source stops returning are hidden, not deleted." "The dashboard shows each source's last successful run and errors, so a broken feed is visible."
- Anti-goals (spec 3): "Stale data" and "Breaking a data provider's terms (… scraping sites that forbid it)". Consequences fixed by this plan: conditions older than their maximum age are not shown; FDOH test results (robots.txt `Disallow: /` on their Caspio hosts) are **linked, not fetched**; county flag pages are **not scraped** (none offers a feed; South Walton Fire District's terms forbid commercial use without written permission).
- Spec 6.2 flags row: "Where no feed exists, show the NWS rip current risk only. Always show 'Check the posted flag at the beach'."
- NWS requires a `User-Agent` (an empty one gets HTTP 403). Sent value: `LiveEmeraldCoast/1.0 (+{APP_URL}; {LEC_SOURCES_CONTACT})`, the contact part omitted when the env value is empty.
- Credits shown where the data is shown: "National Weather Service", "NOAA Tides & Currents", "US EPA", "FWC Fish and Wildlife Research Institute" (FWC asks to be referenced as the source), "Florida Department of Health", "Florida DEP", "Walton County TDC"; map attribution as Stadia requires (Task 9).
- Look: palette and AA rules from `AGENTS.md`. Tones: `good` = `text-flag-green`/green chip, `caution` = amber, `danger` = red, as the 1A conditions strip already does.
- Quality gate (when the plan closes): `php -d memory_limit=3G artisan test --parallel --coverage --min=95`, `phpstan analyse` (level 6), `pint --test`, Playwright at 390 and 1366 px with no serious or critical axe violations. Never weaken a test to make it pass.
- Commit after every task on `main`; messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. After changing PHP a job runs: `docker compose restart worker scheduler`.

## Review Focus

1. **A source that answers with nothing or with garbage must not wipe the site.** An item import that returns fewer than half of the items on file refuses to hide anything and fails the run; a reading import that gets an error body (ArcGIS/NOAA answer errors with HTTP 200 and an `error` key) keeps the previous reading. Tests in Tasks 3 and 4.
2. **Stale conditions must never look current.** A surf forecast issued yesterday shows yesterday's "Tomorrow" as today and never its "Today"; an observation, water temperature or UV value past its maximum age is omitted, not shown with an old number. Tests in Task 8.
3. **Owner edits survive the next import.** A renamed access point, one moved to another beach, and one the owner hid stay that way after the source runs again; "Let the import update this again" undoes the lock. Test in Task 3.
4. **Times are shown in the coast's time.** NOAA is queried in GMT (St. Joseph Point and Port St. Joe stations are on Eastern time); EPA's `DATE`, the surf zone `productdat` and "today" are Chicago dates, also between 6 PM and midnight Chicago when the UTC date has already changed. Tests in Tasks 6 and 8 at `2026-12-22 05:30 UTC` (11:30 PM Dec 21 in Chicago).
5. **A beach with nothing linked still renders.** A private beach (Alys Beach, no public access points), or one the owner adds before any import ran (no NWS link, no stations), shows its map centered on the beach, "No public access points are listed for this beach.", "Conditions are not available right now." and the flag notice — no errors. Test in Task 10.

---

### Task 1: Import framework, source HTTP and the Data feeds screen

**Files:**
- Create: migration `create_import_runs_table` (`source` VARCHAR(32), `status` VARCHAR(32), `started_at`, `finished_at` nullable, `created`/`updated`/`hidden`/`unchanged` INT UNSIGNED default 0, `warnings` JSON nullable, `error` TEXT nullable, timestamps; index `(source, started_at)`)
- Create: `app/Enums/{ImportSource,ImportRunStatus}.php`, `app/Models/ImportRun.php`, `database/factories/ImportRunFactory.php`, `app/Repositories/ImportRunRepository.php`
- Create: `app/Contracts/Importer.php`, `app/Data/{ImportResult,SourceStatus}.php`, `app/Services/Sources/{ImporterRegistry,SourceHttp,ArcGisClient,SourceHealth}.php`, `app/Exceptions/SourceException.php`
- Create: `app/Actions/ImportRun/RunImportAction.php`, `app/Jobs/RunImportJob.php`, `app/Console/Commands/ImportCommand.php`, `config/lec/sources.php`, `app/Filament/Admin/Pages/DataFeeds.php`
- Modify: `routes/console.php` (schedule), `.env.example` (`LEC_SOURCES_CONTACT=`)
- Test: `tests/Feature/Sources/RunImportActionTest.php`, `tests/Feature/Sources/ArcGisClientTest.php`, `tests/Feature/Sources/SourceHttpTest.php`, `tests/Feature/Sources/ScheduleTest.php`, `tests/Feature/Admin/DataFeedsPageTest.php`, `tests/Feature/Console/ImportCommandTest.php`

**Interfaces:**
- Produces: `ImportSource` (string-backed, values are the keys): `NwsWeather = 'nws_weather'`, `NwsAlerts = 'nws_alerts'`, `NwsSurfZone = 'nws_surf_zone'`, `NoaaTides = 'noaa_tides'`, `NoaaWaterTemp = 'noaa_water_temp'`, `EpaUv = 'epa_uv'`, `FwcRedTide = 'fwc_red_tide'`, `FdohSites = 'fdoh_sites'`, `FdepAccess = 'fdep_access'`, `WaltonAccess = 'walton_access'`; `label(): string` and `credit(): string` read `config("lec.sources.{value}")`.
- Produces: `config/lec/sources.php` — `contact` (env `LEC_SOURCES_CONTACT`, default null) and one entry per source: `label`, `credit`, `schedule` (cron, Chicago time), `stale_after_minutes`, `enabled` (default true):

| Source | Label | Credit | Schedule | Stale after (min) |
|---|---|---|---|---|
| nws_alerts | Weather alerts (NWS) | National Weather Service | `*/10 * * * *` | 30 |
| nws_weather | Weather (NWS) | National Weather Service | `5,35 * * * *` | 120 |
| nws_surf_zone | Surf zone forecast (NWS) | National Weather Service | `15,45 * * * *` | 720 |
| noaa_tides | Tides (NOAA) | NOAA Tides & Currents | `20 */6 * * *` | 1440 |
| noaa_water_temp | Water temperature (NOAA) | NOAA Tides & Currents | `25,55 * * * *` | 180 |
| epa_uv | UV index (EPA) | US EPA | `30 */3 * * *` | 1440 |
| fwc_red_tide | Red tide (FWC) | FWC Fish and Wildlife Research Institute | `0 8,18 * * *` | 2880 |
| fdoh_sites | Water-quality sites (FL Health) | Florida Department of Health | `0 4 * * 1` | 20160 |
| fdep_access | Beach accesses (Florida DEP) | Florida DEP, Florida Coastal Management Program | `30 4 * * 1` | 20160 |
| walton_access | Beach accesses (Walton County) | Walton County TDC | `45 4 * * 1` | 20160 |

- Produces: `Importer` — `source(): ImportSource`, `import(): ImportResult`. Implementations are tagged `ImporterRegistry::TAG` (`lec.importers`) in `AppServiceProvider`; `ImporterRegistry` is constructed with `iterable<Importer> $importers` (`giveTagged`, as `SitemapBuilder`) and bound as a singleton; `ImporterRegistry::for(ImportSource $source): Importer` (throws `InvalidArgumentException` "No importer for {key}."). The test helper `fakeImporter()` rebinds the registry with `app()->instance(ImporterRegistry::class, new ImporterRegistry([$fake]))`.
- Produces: `ImportResult(int $created = 0, int $updated = 0, int $hidden = 0, int $unchanged = 0, list<string> $warnings = [])`.
- Produces: `RunImportAction::execute(ImportSource $source): ?ImportRun` — returns null (no row) when the source is disabled or another run of it holds the lock (`Cache::lock("import:{$source->value}", 900)`); otherwise a `running` row, then `succeeded` with the counts and warnings, or `failed` with `error` = exception class basename + ": " + message (max 2000 chars) after `report($e)`; `finished_at` always set; afterwards deletes that source's runs older than 30 days.
- Produces: `RunImportJob(ImportSource $source)` (queued, `tries = 1`, `timeout = 600`) → `RunImportAction`. Schedule in `routes/console.php`: one `Schedule::job(new RunImportJob($source))` per enabled source with its `cron`, `->timezone(config('lec.display_timezone'))`, `->name('import:'.$source->value)`, `->withoutOverlapping()`.
- Produces: command `lec:import {source? : the source key} {--all}` — runs synchronously through `RunImportAction`, prints "{label}: {created} new, {updated} updated, {hidden} hidden, {unchanged} unchanged" plus warnings; an unknown key prints "Unknown source. Use one of: …" and exits 1; a failed run exits 1; no argument and no `--all` lists the sources with their last success.
- Produces: `SourceHttp::client(): PendingRequest` — `User-Agent` per Global Constraints, `Accept: application/json, application/geo+json`, `timeout(20)`, `connectTimeout(10)`, `retry(2, 1000, when: connection failure, 429 or 5xx, throw: true)`.
- Produces: `ArcGisClient::query(string $layerUrl, array<string, scalar> $params): list<array{attributes: array<string, mixed>, geometry: array{x: float, y: float}|null}>` — sends `f=json`, `outSR=4326` and `resultRecordCount=1000` unless given; pages with `resultOffset` while the answer has `exceededTransferLimit: true`; throws `SourceException` when the body is not JSON or has an `error` key (message "ArcGIS error {code}: {message}").
- Produces: `SourceException extends RuntimeException` — `static badResponse(ImportSource $source, string $detail): self` ("{label}: {detail}").
- Produces: `SourceHealth::all(): list<SourceStatus>`; `SourceStatus(ImportSource $source, ?ImportRun $lastRun, ?CarbonImmutable $lastSuccessAt, bool $isStale, ?string $problem)` — stale when there is no success or the last success is older than `stale_after_minutes`; `problem` = the last run's error when it failed, else "No successful run in {N} hours." (or "Never ran successfully.") when stale, else null.
- Produces: Filament page `DataFeeds` (navigation "Data feeds", icon `Heroicon::OutlinedSignal`, sort 80): a table of `SourceHealth::all()` — Source, Last success (Chicago time and "12 minutes ago"), Last run (status badge + counts), Problem (red text); row action "Run now" dispatches `RunImportJob` and notifies "Queued. Refresh in a minute."; navigation badge = number of stale sources, color danger, hidden when 0.

- [ ] **Step 1: Write the failing tests**

```php
it('records a successful run with its counts', function (): void {
    $importer = fakeImporter(ImportSource::FdepAccess, new ImportResult(created: 3, updated: 2, warnings: ['1 point without coordinates']));
    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    expect($run->status)->toBe(ImportRunStatus::Succeeded)->and($run->created)->toBe(3)
        ->and($run->warnings)->toBe(['1 point without coordinates'])->and($run->finished_at)->not->toBeNull();
});

it('records a failed run with the error and reports it', function (): void {
    fakeImporter(ImportSource::NwsAlerts, new SourceException('Weather alerts (NWS): HTTP 503'));
    $run = app(RunImportAction::class)->execute(ImportSource::NwsAlerts);
    expect($run->status)->toBe(ImportRunStatus::Failed)->and($run->error)->toBe('SourceException: Weather alerts (NWS): HTTP 503');
});

it('skips a source that is already running', function (): void {
    Cache::lock('import:nws_alerts', 900)->get();
    expect(app(RunImportAction::class)->execute(ImportSource::NwsAlerts))->toBeNull()->and(ImportRun::count())->toBe(0);
});

it('pages an ArcGIS layer and refuses an error body', function (): void {
    Http::fake([
        'example.test/*' => Http::sequence()
            ->push(['features' => [['attributes' => ['A' => 1], 'geometry' => ['x' => -86.5, 'y' => 30.4]]], 'exceededTransferLimit' => true])
            ->push(['features' => [['attributes' => ['A' => 2]]]])
            ->push(['error' => ['code' => 400, 'message' => 'Invalid query']]),
    ]);
    $client = app(ArcGisClient::class);
    expect($client->query('https://example.test/FeatureServer/0', ['where' => '1=1']))->toHaveCount(2);
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'resultOffset=1'));
    $client->query('https://example.test/FeatureServer/0', ['where' => '1=1']);
})->throws(SourceException::class, 'ArcGIS error 400: Invalid query');

it('identifies itself to every source', function (): void { /* config lec.sources.contact 'hello@example.test' → User-Agent 'LiveEmeraldCoast/1.0 (+http://localhost; hello@example.test)'; empty contact → 'LiveEmeraldCoast/1.0 (+http://localhost)' */ });

it('schedules every source in coast time', function (): void {
    $events = collect(app(Schedule::class)->events())->keyBy('description');
    expect($events['import:nws_alerts']->expression)->toBe('*/10 * * * *')
        ->and($events['import:fdep_access']->timezone)->toBe('America/Chicago')
        ->and($events)->toHaveCount(count(ImportSource::cases()));
});

it('shows stale and failing feeds to the owner', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    ImportRun::factory()->succeeded()->create(['source' => ImportSource::NwsWeather, 'started_at' => now()->subHours(5)]);
    ImportRun::factory()->failed('SourceException: HTTP 503')->create(['source' => ImportSource::NwsWeather, 'started_at' => now()->subMinutes(5)]);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(DataFeeds::class)->assertSee('Weather (NWS)')->assertSee('SourceException: HTTP 503')->assertSee('Never ran successfully.');
});
```

`fakeImporter(ImportSource $source, ImportResult|Throwable $outcome): Importer` goes in `tests/Pest.php` (an anonymous `Importer` that returns or throws the outcome, bound as described above). Plus a command test: `lec:import nope` exits 1 with "Unknown source"; `lec:import fdep_access` prints the counts line.

- [ ] **Step 2: Run to verify they fail** — `docker compose exec app php artisan test --compact --filter='RunImportAction|ArcGisClient|SourceHttp|Schedule|DataFeeds|ImportCommand'`, FAIL.
- [ ] **Step 3: Implement** the migration, enums, model, factory (states `succeeded()`, `failed(string $error)`), repository, contract, DTOs, registry, HTTP helpers, action, job, command, schedule, health service and page.
- [ ] **Step 4: Run to verify they pass** — same filter, PASS.
- [ ] **Step 5: Commit** — `git add -A && git commit -m "feat(sources): import framework, source HTTP and Data feeds screen"`

---

### Task 2: Beaches and access points

**Files:**
- Create: migrations `create_beaches_table` (`slug` VARCHAR(140) unique, `name` VARCHAR(120), `town_id` FK towns, `county` VARCHAR(32), `latitude`/`longitude`, `is_visible` bool default true, `merged_into_id` FK beaches nullable `nullOnDelete`, `assign_radius_miles` DECIMAL(4,2) default 1.00, `assign_keywords` JSON nullable, `nws_office` VARCHAR(3) nullable, `nws_grid_x`/`nws_grid_y` SMALLINT UNSIGNED nullable, `nws_zone` VARCHAR(8) nullable, `nws_station` VARCHAR(8) nullable, `nws_linked_at` nullable, `tide_station` VARCHAR(16) nullable, `water_temp_station` VARCHAR(16) nullable, `uv_zip` CHAR(5) nullable, timestamps) and `create_beach_access_points_table` (`source` VARCHAR(32), `external_id` VARCHAR(64) nullable, unique `(source, external_id)`, `beach_id` FK beaches nullable, `name` VARCHAR(160), `area_name` VARCHAR(160) nullable, `access_number` VARCHAR(16) nullable, `is_regional` bool nullable, `address` VARCHAR(255) nullable, `county` VARCHAR(32), `latitude`/`longitude`, nullable bools `has_parking`, `parking_fee`, `has_restrooms`, `has_showers`, `has_walkover`, `is_ada`, `has_lifeguard`, `allows_dogs`, `parking_spaces` SMALLINT UNSIGNED nullable, `is_visible` bool default true, `missing_since` nullable, `duplicate_of_id` FK beach_access_points nullable `nullOnDelete`, `locked_fields` JSON nullable, timestamps)
- Create: `app/Enums/AccessPointSource.php` (`Fdep = 'fdep'`, `Walton = 'walton'`, `Owner = 'owner'`), `app/Models/{Beach,BeachAccessPoint}.php`, factories, `app/Repositories/{BeachRepository,BeachAccessPointRepository}.php`
- Create: `config/lec/beaches.php`, `config/lec/stations.php`, `database/seeders/BeachSeeder.php` (called from `DatabaseSeeder` after `AreaSeeder`)
- Create: `app/Actions/Beach/{SaveBeachAction,MergeBeachesAction,LinkBeachStationsAction,AssignAccessPointsAction}.php`, `app/Actions/BeachAccessPoint/{SaveAccessPointAction,UnlockAccessPointAction}.php`, `app/Services/Beaches/BeachAssigner.php`
- Create: `app/Filament/Admin/Resources/Beaches/BeachResource.php` (+ `Pages/{ListBeaches,CreateBeach,EditBeach}.php`, `RelationManagers/AccessPointsRelationManager.php`), `app/Filament/Admin/Resources/BeachAccessPoints/BeachAccessPointResource.php` (+ pages)
- Modify: `app/Providers/AppServiceProvider.php` (morph map `'beach' => Beach::class`)
- Test: `tests/Feature/Beaches/BeachSeederTest.php`, `tests/Feature/Beaches/BeachAssignerTest.php`, `tests/Feature/Beaches/SaveAccessPointActionTest.php`, `tests/Feature/Beaches/MergeBeachesActionTest.php`, `tests/Feature/Admin/BeachResourcesTest.php`

**Interfaces:**
- Produces: `Beach` (`town()`, `accessPoints()` — visible, not missing and not a duplicate, by `access_number` then `name`; `mergedInto()`; casts `county` → `County`, `assign_keywords` → array), `BeachAccessPoint` (`beach()`; casts `source` → `AccessPointSource`, `locked_fields` → array, bools nullable), factories with states `BeachFactory::hidden()`, `BeachAccessPointFactory::{fdep(string $externalId), walton(string $externalId), owner(), missing(), locked(list<string> $fields)}`.
- Produces: `BeachRepository::findVisibleBySlug(string $slug): ?Beach`, `visible(): Collection<int, Beach>` (with `town.areas`, by name), `nearestVisible(float $lat, float $lng, int $limit = 1, ?Beach $except = null, ?float $withinMiles = null): Collection<int, Beach>` (`ST_Distance_Sphere`), `assignable(): Collection` (visible, not merged); `BeachAccessPointRepository::bySourceAndExternalId(AccessPointSource $source, string $id): ?BeachAccessPoint`, `activeOfSource(AccessPointSource $source): Collection`, `unlockedForAssignment(): Collection` (`beach_id` not in `locked_fields`).
- Produces: `BeachAssigner::beachFor(BeachAccessPoint $point, Collection $beaches): ?Beach` — among beaches whose `assign_radius_miles` contains the point (`Distance::miles`) and whose `assign_keywords` are empty or one of them appears (case-insensitive) in `name.' '.area_name`, the nearest; null when none.
- Produces: `AssignAccessPointsAction::execute(): int` (reassigns every point whose `beach_id` is not locked; returns how many changed). `LinkBeachStationsAction::execute(Beach $beach): Beach` — fills `tide_station`, `water_temp_station` and `uv_zip` when null with the nearest entry of `config('lec.stations.tide')`, `…water_temp`, `…uv_zips`.
- Produces: `SaveBeachAction::execute(?Beach $beach, array $data): Beach` — validates `name` (required, 120), `slug` (`/^[a-z0-9]+(?:-[a-z0-9]+)*$/`, unique), `town_id` (exists), `county` (enum), lat/lng (numeric, lat 29–31.5, lng -88 to -84.5), `assign_radius_miles` (0.1–10), `assign_keywords` (list of strings ≤ 60 chars), optional station fields (must be keys of the config lists or empty); then `LinkBeachStationsAction`, `AssignAccessPointsAction`, `SiteContentChanged::dispatch()`.
- Produces: `MergeBeachesAction::execute(Beach $from, Beach $into): Beach` — refuses the same beach ("A beach can't be merged into itself.") and a hidden target ("Merge into a beach that is shown on the site."); moves `from`'s access points to `into`, hides `from`, sets `merged_into_id`, creates a 301 redirect `/beaches/{from}` → `/beaches/{into}` through `SaveRedirectAction`, dispatches `SiteContentChanged`; returns `into`.
- Produces: `SaveAccessPointAction::execute(?BeachAccessPoint $point, array $data): BeachAccessPoint` — editable fields `name`, `beach_id`, `address`, `access_number`, the amenity fields, `parking_spaces`, `is_visible`; on an existing point only the keys given change; a new point gets source `owner` (and needs `name`, `county`, lat/lng); on an imported point every editable field whose value changes is added to `locked_fields`. `is_visible` belongs to the owner: imports set it only when they create a point. `UnlockAccessPointAction::execute(BeachAccessPoint $point): BeachAccessPoint` clears `locked_fields`.
- Produces: `config/lec/stations.php` (the station picks are judgment over the live data; coordinates for nearest-station math):
  - `tide`: `8728958` St. Joseph Point 29.8733, -85.3900; `8729210` Panama City Beach 30.2138, -85.8786; `8729547` Okaloosa Island 30.3914, -86.5932; `8729678` Navarre Beach 30.3767, -86.8650; `8729807` Pensacola Beach Pier 30.3275, -87.1419; `8730667` Alabama Point 30.2786, -87.5550 (approximate).
  - `water_temp` (only three stations on this coast report it; Panama City 8729108 is bay water and is left out): `8729210` "Panama City Beach pier" 30.2138, -85.8786; `8729840` "Pensacola Bay" 30.4044, -87.2112.
  - `uv_zips`: 32456 Mexico Beach 29.9480, -85.4199; 32413 Panama City Beach 30.1766, -85.8055; 32461 Rosemary Beach 30.2794, -86.0155; 32459 Santa Rosa Beach 30.3960, -86.2288; 32550 Miramar Beach 30.3744, -86.3586; 32541 Destin 30.3935, -86.4958; 32548 Fort Walton Beach 30.4058, -86.6188; 32566 Navarre 30.4016, -86.8636; 32561 Gulf Breeze 30.3335, -87.1428; 32507 Perdido Key 30.2930, -87.4705.
- Seed contract (`BeachSeeder`, as `AreaSeeder`): creates missing beaches by slug and never changes an existing one; then `LinkBeachStationsAction` on each. Keywords are matched against the access point's name and area name.

**Seed data** (`config/lec/beaches.php`; centers verified against the DEP and Walton layers unless marked *; radius in miles):

| Slug | Name | County | Town | Lat, Lng | Radius | Keywords |
|---|---|---|---|---|---|---|
| mexico-beach | Mexico Beach | Bay | mexico-beach | 29.94198, -85.41175 | 2.0 | |
| st-andrews-state-park | St. Andrews State Park | Bay | panama-city-beach | 30.12869, -85.73799 | 1.0 | St. Andrews, St Andrews |
| shell-island | Shell Island | Bay | panama-city-beach | 30.08336, -85.66178 | 4.0 | Shell Island |
| thomas-drive-beach | Thomas Drive Beaches | Bay | panama-city-beach | 30.15176, -85.76875 | 2.2 | |
| mb-miller-county-pier | M.B. Miller County Pier | Bay | panama-city-beach | 30.19040, -85.83101 | 2.3 | |
| pier-park | Pier Park Beach | Bay | panama-city-beach | 30.21575, -85.87710 | 2.7 | |
| laguna-beach | Laguna Beach | Bay | laguna-beach | 30.25291, -85.95513 | 2.7 | |
| camp-helen-state-park | Camp Helen State Park | Bay | inlet-beach | 30.27528, -85.99049 | 1.0 | Camp Helen |
| inlet-beach | Inlet Beach | Walton | inlet-beach | 30.27402, -86.00393 | 0.8 | |
| rosemary-beach | Rosemary Beach | Walton | rosemary-beach | 30.2803, -86.0156 * | 0.5 | |
| alys-beach | Alys Beach | Walton | alys-beach | 30.2841, -86.0300 * | 0.6 | |
| seacrest-beach | Seacrest Beach | Walton | alys-beach | 30.28928, -86.04676 | 1.0 | |
| deer-lake-state-park | Deer Lake State Park | Walton | seagrove-beach | 30.30573, -86.07477 | 1.0 | Deer Lake |
| seagrove-beach | Seagrove Beach | Walton | seagrove-beach | 30.31456, -86.12080 | 2.2 | |
| seaside | Seaside | Walton | seaside | 30.31769, -86.13156 | 0.5 | |
| watercolor | WaterColor | Walton | watercolor | 30.32149, -86.14232 | 0.5 | |
| grayton-beach-state-park | Grayton Beach State Park | Walton | grayton-beach | 30.32431, -86.15449 | 1.8 | State Park, Grayton Beach Park |
| grayton-beach | Grayton Beach | Walton | grayton-beach | 30.32915, -86.16609 | 1.0 | |
| blue-mountain-beach | Blue Mountain Beach | Walton | blue-mountain-beach | 30.33802, -86.20090 | 1.0 | |
| ed-walline-beach | Santa Rosa Beach (Ed Walline Park) | Walton | santa-rosa-beach | 30.34667, -86.22993 | 0.8 | |
| dune-allen-beach | Dune Allen Beach | Walton | dune-allen-beach | 30.35335, -86.25501 | 0.8 | |
| topsail-hill-preserve-state-park | Topsail Hill Preserve State Park | Walton | santa-rosa-beach | 30.36103, -86.27884 | 2.0 | Topsail |
| miramar-beach | Miramar Beach | Walton | miramar-beach | 30.37810, -86.38747 | 2.5 | |
| james-lee-park | James Lee Park | Okaloosa | destin | 30.38056, -86.40890 | 0.6 | |
| crystal-beach | Crystal Beach | Okaloosa | destin | 30.38246, -86.42339 | 0.6 | |
| henderson-beach-state-park | Henderson Beach State Park | Okaloosa | destin | 30.38446, -86.44562 | 1.0 | |
| norriego-point | Norriego Point | Okaloosa | destin | 30.39035, -86.50838 | 2.0 | |
| john-beasley-park | John Beasley Park | Okaloosa | okaloosa-island | 30.39455, -86.58387 | 1.0 | |
| okaloosa-island-beach | Okaloosa Island Beach | Okaloosa | okaloosa-island | 30.39717, -86.61663 | 1.5 | |
| navarre-beach | Navarre Beach | Santa Rosa | navarre-beach | 30.37762, -86.88483 | 2.5 | |
| opal-beach | Opal Beach | Escambia | navarre-beach | 30.36462, -86.96692 | 3.0 | Seashore |
| pensacola-beach-park-east | Pensacola Beach Park East | Escambia | pensacola-beach | 30.34644, -87.06155 | 2.5 | |
| casino-beach | Pensacola Beach (Casino Beach) | Escambia | pensacola-beach | 30.33183, -87.14071 | 2.5 | |
| fort-pickens | Fort Pickens | Escambia | pensacola-beach | 30.31741, -87.26164 | 5.0 | Pickens, West Santa Rosa Island |
| johnson-beach | Johnson Beach | Escambia | perdido-key | 30.30338, -87.39762 | 2.5 | Johnson, Seashore |
| perdido-key-beach | Perdido Key Beach | Escambia | perdido-key | 30.29303, -87.45434 | 2.7 | |
| perdido-key-state-park | Perdido Key State Park | Escambia | perdido-key | 30.29053, -87.47162 | 1.0 | Perdido Key State Park, Perido Key State Park |

("Perido" is how the DEP data spells one of the park's access points. Rosemary and Alys Beach have no public access in either dataset; they are listed because visitors look them up.)

**Admin:** navigation group "Beaches" with "Beaches" (sort 40) and "Beach accesses" (sort 41).
- Beach form sections: **Beach** (name, slug prefixed `/beaches/`, town, county, latitude, longitude, shown on the site), **Access points** (assign radius; keywords as tags, helper "Only access points whose name contains one of these words join this beach. Leave empty to take every access point in range."), **Conditions sources** (tide station, water temperature station and UV ZIP as selects from `config/lec/stations.php`, helper "Empty: the nearest one"; NWS zone, grid and station shown read-only, "Linked automatically").
- Beach table: name, town, county, visible access points count, shown; filters county and shown. Row action "Merge into…" (modal with a select of the other shown beaches, explains the redirect) → `MergeBeachesAction`. Header action "Reassign access points" → `AssignAccessPointsAction`, notification "{n} access points moved." The relation manager lists the beach's access points with a link to edit each.
- Access point table: name (with `#number`), beach (or "Not assigned" badge), county, source, parking/restrooms icons, shown, "Missing from source" and "Duplicate of {name}" badges (the column exists from Task 3); filters beach, not assigned, source, county, shown, missing. Form: name, beach, number, address, amenities as Yes/No/Unknown selects, parking spaces, shown; a read-only line "Imported from {source} ({external_id}). Your changes to {locked fields} are kept." with action "Let the import update this again" → `UnlockAccessPointAction`. Create makes an owner point.

- [ ] **Step 1: Write the failing tests**

```php
it('seeds 37 beaches once and keeps owner edits', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    Beach::where('slug', 'casino-beach')->update(['name' => 'Casino Beach']);
    $this->seed(BeachSeeder::class);
    expect(Beach::count())->toBe(37)->and(Beach::where('slug', 'casino-beach')->value('name'))->toBe('Casino Beach')
        ->and(Beach::where('slug', 'mexico-beach')->first())->tide_station->toBe('8728958')->water_temp_station->toBe('8729210')->uv_zip->toBe('32456');
});

it('keeps street ends next to a state park out of the park', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    $beaches = app(BeachRepository::class)->assignable();
    // 0.74 mi from St. Andrews State Park (radius 1.0, keywords) and 1.70 mi from Thomas Drive Beaches (radius 2.2, no keywords)
    $at = ['latitude' => 30.1350, 'longitude' => -85.7480];
    $assigner = app(BeachAssigner::class);
    expect($assigner->beachFor(BeachAccessPoint::factory()->make(['name' => 'Biltmore Beach street end'] + $at), $beaches)->slug)->toBe('thomas-drive-beach')
        ->and($assigner->beachFor(BeachAccessPoint::factory()->make(['name' => 'East Beach', 'area_name' => 'St. Andrews State Park'] + $at), $beaches)->slug)->toBe('st-andrews-state-park')
        ->and($assigner->beachFor(BeachAccessPoint::factory()->make(['name' => 'Offshore', 'latitude' => 29.5, 'longitude' => -86.0]), $beaches))->toBeNull();
});

it('locks the fields the owner changes on an imported point', function (): void {
    $point = BeachAccessPoint::factory()->fdep('34SR008000')->create(['name' => 'Michigan Street', 'has_restrooms' => null]);
    app(SaveAccessPointAction::class)->execute($point, ['name' => 'Michigan Street access', 'has_restrooms' => true] + $point->only(['beach_id', 'is_visible']));
    expect($point->fresh()->locked_fields)->toEqualCanonicalizing(['name', 'has_restrooms']);
});

it('merges a beach into another with a redirect', function (): void {
    [$from, $into] = Beach::factory()->count(2)->create();
    BeachAccessPoint::factory()->count(2)->for($from)->create();
    app(MergeBeachesAction::class)->execute($from, $into);
    expect($into->accessPoints()->count())->toBe(2)->and($from->fresh())->is_visible->toBeFalse()->merged_into_id->toBe($into->id)
        ->and(Redirect::where('from_path', '/beaches/'.$from->slug)->value('to_url'))->toBe('/beaches/'.$into->slug);   // Task 10 checks the HTTP redirect
});

it('refuses to merge a beach into itself or into a hidden one', function (): void { /* messages as in Interfaces */ });
```

Plus resource tests: the owner edits a beach's radius and its points are reassigned; "Merge into…" works from the table; the access point form shows the lock line and "Let the import update this again" clears it.

- [ ] **Step 2: Run to verify they fail** — `--filter='BeachSeeder|BeachAssigner|SaveAccessPointAction|MergeBeaches|BeachResources'`, FAIL.
- [ ] **Step 3: Implement** migrations, enum, models, factories, repositories, configs, seeder, assigner, actions and resources.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(beaches): named beaches, access points, assignment, merge and admin"`

---

### Task 3: Beach access import (Florida DEP and Walton County)

**Files:**
- Create: `app/Data/AccessPointData.php`, `app/Services/Beaches/AccessPointSync.php`, `app/Actions/BeachAccessPoint/MarkDuplicateAccessPointsAction.php`, `app/Services/Sources/Access/{FdepAccessImporter,WaltonAccessImporter}.php`
- Modify: `app/Providers/AppServiceProvider.php` (tag both importers), `tests/Pest.php` (helpers `fixtureBody(string $path): string`, `fixtureWithout(string $path, string $attribute, string $value): string` — the fixture minus the features whose attribute equals the value, `arcGisFixture(string $path): list<array>` — its features)
- Test: `tests/Feature/Sources/FdepAccessImporterTest.php`, `tests/Feature/Sources/WaltonAccessImporterTest.php`, `tests/Feature/Beaches/AccessPointSyncTest.php`

**Interfaces:**
- Consumes: `ArcGisClient`, `BeachAssigner`, `BeachAccessPointRepository`, `ImportResult`, `SourceException`.
- Produces: `AccessPointData(string $externalId, string $name, ?string $areaName, ?string $accessNumber, ?bool $isRegional, ?string $address, County $county, float $latitude, float $longitude, ?bool $hasParking, ?int $parkingSpaces, ?bool $parkingFee, ?bool $hasRestrooms, ?bool $hasShowers, ?bool $hasWalkover, ?bool $isAda, ?bool $hasLifeguard, ?bool $allowsDogs)`, `attributes(): array<string, mixed>` (column names, without `source`/`external_id`), `toModel(AccessPointSource $source): BeachAccessPoint` (unsaved).
- Produces: `MarkDuplicateAccessPointsAction::execute(): int` — the two sources overlap in Walton County. Every active DEP point in Walton County gets `duplicate_of_id` = the nearest active Walton point within **200 m** (0.125 mi), else null; returns how many are marked. In the live data, 56 of the 62 DEP Walton points sit within 176 m of a Walton point, with a different name for the same access. The other six are 594 m or more away and are distinct accesses: Grayton Beach State Park, Deer Lake State Park, both Topsail Hill accesses, Van Ness Butler Jr. (WaterColor) and Seascape. Duplicates are hidden from the site and shown with a "Duplicate of …" badge in the dashboard. Both access importers run it after their sync.
- Produces: `AccessPointSync::sync(AccessPointSource $source, list<AccessPointData> $incoming, list<string> $hiddenByDefault = []): ImportResult`:
  1. **Guard**: when the source has ≥ 10 active points on file and `count($incoming)` is less than half of them, throw `SourceException` "{label}: returned {n} access points, fewer than half of the {m} on file. Nothing was changed."
  2. Upsert by `(source, external_id)`: a new point is created (hidden when its id is in `$hiddenByDefault`) and assigned with `BeachAssigner`; an existing point gets every incoming field **not in its `locked_fields`**, its `missing_since` cleared, and is reassigned unless `beach_id` is locked. Counts: created, updated (any attribute changed), unchanged.
  3. Every active point of the source not in `$incoming` gets `missing_since = now()` (count: hidden). Points are never deleted.
  4. `SiteContentChanged::dispatch()` when anything changed.
- Produces: `FdepAccessImporter` — layer `https://ca.dep.state.fl.us/arcgis/rest/services/OpenData/AQUATIC_PRESERVES/MapServer/1`, `where` = `COUNTY IN ('Bay','Walton','Okaloosa','Santa Rosa','Escambia')`, `outFields=*`; also skips any record whose `COUNTY` is not one of those five (318 records on 2026-12-21). `public static function map(array $attributes, ?array $geometry): ?AccessPointData` (null without coordinates → a warning "Skipped {STATE_ID}: no coordinates"):
  - `externalId` = `STATE_ID`; when that id was already seen in this run (`35ES052000` is used twice), `STATE_ID.'-'.OBJECTID` (records processed in `OBJECTID` order).
  - `name` = trimmed `ACCESS_NAME`, else `BEACH_OR_CITY_NAME`; `areaName` = `BEACH_OR_CITY_NAME`; `address` = `LOCATION_ADDRESS`; coordinates from the geometry, else `Y_LATITUDE`/`X_LONGITUDE`.
  - Yes/No fields (trimmed, case-insensitive): "yes" → true, "no" → false, anything else (" ", null) → **null (unknown)**: `REGULAR_PARKING` → hasParking, `PARKING_FEE` → parkingFee, `RESTROOM`, `SHOWER`, `BOARDWALK_TRAIL` → hasWalkover, `ADA_ACCESSIBLE` → isAda, `LIFEGUARD`, `PETS_ALLOWED` → allowsDogs. `NUMBER_OF_SPACES` → int when > 0.
  - Hidden by default (bay or sound side, or closed to the public): `31BA046000` Crooked Island (Tyndall AFB), `35ES053000` Big Lagoon State Park, `35ES037000` Quietwater Beach, `33OK014000` Mattie M. Kelly Park, `33OK017000` Gulf Islands National Seashore Okaloosa area.
- Produces: `WaltonAccessImporter` — layer `https://services1.arcgis.com/TaXHPwWfIMuzJ7Ov/ArcGIS/rest/services/EnerGov_Additional/FeatureServer/26`, `where` = `AccessType='BEACH' AND TYPE<>'EVA'`, `outFields=*`; `map()`: `externalId` = `GlobalID`; `NAME` "Beach Access - 18: Santa Clara Street" → accessNumber "18", name "Santa Clara Street" (pattern `/^(?:Beach|Bay) Access\s*-\s*([0-9A-Z]*)\s*:\s*(.+)$/i`; no match → whole `NAME`, no number); `isRegional` = `TYPE === 'Regional'`; `address` = `LOCATION`; Y/N fields ("Y" true, "N" false, "NA"/null unknown): `ADA` → isAda, `Parking` → hasParking, `Bathrooms` → hasRestrooms, `Lifeguard` → hasLifeguard; county Walton; coordinates from the geometry (the `X_Coord`/`Y_Coord` strings are degrees-minutes-seconds; ignore them).

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('imports DEP accesses with unknown amenities left unknown', function (): void {
    Http::fake(['ca.dep.state.fl.us/*' => Http::response(fixtureBody('fdep/beach-access.json'))]);
    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    $michigan = BeachAccessPoint::where('external_id', '34SR008000')->first();
    expect($run->status)->toBe(ImportRunStatus::Succeeded)->and($run->created)->toBe(8)
        ->and($michigan)->has_parking->toBeTrue()->parking_spaces->toBe(36)->has_restrooms->toBeFalse()->has_showers->toBeNull()
        ->and($michigan->beach->slug)->toBe('navarre-beach')
        ->and(BeachAccessPoint::where('external_id', '35ES052000-1882')->value('name'))->toBe('Perdido Key Public Beach Access #4')
        ->and(BeachAccessPoint::where('external_id', '35ES037000')->value('is_visible'))->toBeFalse();   // Quietwater Beach, hidden by default
});

it('imports Walton accesses with their numbers', function (): void {
    Http::fake(['services1.arcgis.com/*' => Http::response(fixtureBody('walton/beach-access.json'))]);
    app(RunImportAction::class)->execute(ImportSource::WaltonAccess);
    expect(BeachAccessPoint::where('external_id', '0d9fbb98-0441-4d4e-8275-b0b596e1e898')->first())
        ->name->toBe('Santa Clara Street')->access_number->toBe('18')->is_regional->toBeTrue()->has_lifeguard->toBeTrue()
        ->beach->slug->toBe('seagrove-beach');
});

it('keeps owner edits and hides what the source stopped returning', function (): void {
    $without = fixtureWithout('fdep/beach-access.json', 'STATE_ID', '31BA066000');
    Http::fake(['ca.dep.state.fl.us/*' => Http::sequence()->push(fixtureBody('fdep/beach-access.json'))->push($without)->push($without)]);
    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    $point = BeachAccessPoint::where('external_id', '34SR008000')->first();
    app(SaveAccessPointAction::class)->execute($point, ['name' => 'Michigan Street (Navarre)', 'beach_id' => Beach::where('slug', 'opal-beach')->value('id'), 'is_visible' => false]);
    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    expect($point->fresh())->name->toBe('Michigan Street (Navarre)')->beach->slug->toBe('opal-beach')->is_visible->toBeFalse()
        ->and(BeachAccessPoint::where('external_id', '31BA066000')->value('missing_since'))->not->toBeNull()
        ->and($run->hidden)->toBe(1);
    app(UnlockAccessPointAction::class)->execute($point->fresh());
    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    expect($point->fresh())->name->toBe('Michigan Street')->beach->slug->toBe('navarre-beach')->is_visible->toBeFalse();
});

it('assigns every public Gulf access of the coast to a named beach and folds the Walton duplicates', function (): void {
    Http::fake([
        'ca.dep.state.fl.us/*' => Http::response(fixtureBody('fdep/beach-access-full.json')),
        'services1.arcgis.com/*' => Http::response(fixtureBody('walton/beach-access-full.json')),
    ]);
    app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    app(RunImportAction::class)->execute(ImportSource::WaltonAccess);
    $public = BeachAccessPoint::query()->where('is_visible', true)->whereNull('missing_since')->whereNull('duplicate_of_id');
    expect(BeachAccessPoint::whereNotNull('duplicate_of_id')->count())->toBe(56)
        ->and((clone $public)->count())->toBe(323)
        ->and((clone $public)->whereNull('beach_id')->pluck('name')->all())->toBe([])
        ->and(Beach::where('slug', 'deer-lake-state-park')->first()->accessPoints()->count())->toBe(1)
        ->and(Beach::where('slug', 'alys-beach')->first()->accessPoints()->count())->toBe(0);
});

it('refuses to hide most of a source when it answers with almost nothing', function (): void {
    BeachAccessPoint::factory()->count(12)->sequence(fn (Sequence $s): array => ['source' => AccessPointSource::Fdep, 'external_id' => 'X'.$s->index])->create();
    Http::fake(['ca.dep.state.fl.us/*' => Http::response(['features' => []])]);
    $run = app(RunImportAction::class)->execute(ImportSource::FdepAccess);
    expect($run->status)->toBe(ImportRunStatus::Failed)->and($run->error)->toContain('fewer than half of the 12 on file')
        ->and(BeachAccessPoint::whereNotNull('missing_since')->count())->toBe(0);
});
```

`fixtureBody(string $path): string` and `fixtureWithout(string $path, string $attribute, string $value): string` go in `tests/Pest.php`. Fake the second and third calls with `Http::sequence()` as shown.

- [ ] **Step 2: Run to verify they fail** — `--filter='FdepAccessImporter|WaltonAccessImporter|AccessPointSync'`, FAIL.
- [ ] **Step 3: Implement** the DTO, sync service and both importers; tag them.
- [ ] **Step 4: Run to verify they pass** — PASS. Then once against the live sources on the dev stack: `docker compose exec app php artisan db:seed --class=BeachSeeder && docker compose exec app php artisan lec:import fdep_access && docker compose exec app php artisan lec:import walton_access` — expect about 318 DEP accesses (56 of them marked as Walton duplicates, 5 hidden by default) and 66 Walton accesses, and the "Not assigned" filter empty. If the live data has moved on and a point stays unassigned, adjust that beach's radius or keywords in `config/lec/beaches.php` (data, not the test).
- [ ] **Step 5: Commit** — `git commit -m "feat(beaches): Florida DEP and Walton County beach access import"`

---

### Task 4: Conditions readings, NWS weather and alerts

**Files:**
- Create: migration `create_conditions_readings_table` (`kind` VARCHAR(32), `station` VARCHAR(32), `payload` JSON, `fetched_at`, timestamps; unique `(kind, station)`)
- Create: `app/Enums/ConditionsKind.php` (`Weather`, `Alerts`, `SurfZone`, `Tides`, `WaterTemp`, `Uv`), `app/Models/ConditionsReading.php`, factory, `app/Repositories/ConditionsReadingRepository.php`
- Create: `app/Data/Conditions/{WeatherReading,ForecastPeriod,WeatherAlert,WeatherAlerts}.php`, `app/Data/NwsPoint.php`, `app/Services/Sources/Nws/NwsClient.php`, `app/Services/Sources/Nws/{NwsWeatherImporter,NwsAlertsImporter}.php`, `app/Actions/Beach/LinkBeachToNwsAction.php`, `app/Support/Units.php`
- Test: `tests/Feature/Sources/NwsClientTest.php`, `tests/Feature/Sources/NwsWeatherImporterTest.php`, `tests/Feature/Sources/NwsAlertsImporterTest.php`, `tests/Unit/UnitsTest.php`

**Interfaces:**
- Produces: `ConditionsReadingRepository::put(ConditionsKind $kind, string $station, array $payload): void` (upsert, `fetched_at = now()`), `find(ConditionsKind $kind, string $station): ?ConditionsReading`. Every DTO in `app/Data/Conditions` has `toArray(): array` and `static fromArray(array $data): self` (dates as ISO-8601 UTC strings). A failed fetch never calls `put()`: the last good reading stays.
- Produces: `Units::fahrenheit(?float $celsius): ?int` (rounded), `Units::mph(?float $kmh): ?int` (× 0.621371, rounded), `Units::compass(?float $degrees): ?string` (16 points: 0 → "N", 90 → "E", 202.5 → "SSW").
- Produces: `NwsClient` (base `https://api.weather.gov`, coordinates rounded to 4 decimals): `point(float $lat, float $lng): NwsPoint` (`NwsPoint(string $office, int $gridX, int $gridY, string $zone, string $stationsUrl)`; `zone` = last segment of `properties.forecastZone`, e.g. `FLZ206`), `nearestStation(NwsPoint $point): ?string` (`features[0].properties.stationIdentifier` of `{stationsUrl}?limit=3`), `latestObservation(string $station): array`, `forecastPeriods(string $office, int $x, int $y): list<array>`, `activeAlerts(list<string> $zones): list<array>` (`/alerts/active?zone=FLZ108,FLZ206`). Non-2xx → `SourceException`.
- Produces: `LinkBeachToNwsAction::execute(Beach $beach): Beach` — sets `nws_office`, `nws_grid_x`, `nws_grid_y`, `nws_zone`, `nws_station`, `nws_linked_at` (NWS asks clients to re-check grid assignments now and then).
- Produces: `WeatherReading(?int $temperatureF, ?string $description, ?int $windMph, ?string $windDirection, ?CarbonImmutable $observedAt, ?ForecastPeriod $today, string $station)` stored with kind `Weather` under station key `{office}/{x},{y}` (e.g. `MOB/111,57`); `ForecastPeriod(string $name, int $temperatureF, string $shortForecast, bool $isDaytime, CarbonImmutable $startsAt, CarbonImmutable $endsAt)` = the first period of `/forecast` whose end is after now. Observation: `properties.temperature.value` (°C), `windSpeed.value` (km/h), `windDirection.value` (degrees), `textDescription`, `timestamp`; any value may be null.
- Produces: `NwsWeatherImporter` (source `NwsWeather`): links every visible beach with no `nws_linked_at` or one older than 30 days (`LinkBeachToNwsAction`; a failure → warning "Could not link {beach}: …"); then one observation + forecast per distinct gridpoint of visible beaches, written as one reading each; a gridpoint failure → warning, the others go on; all gridpoints failing → `SourceException`. `updated` = readings written.
- Produces: `WeatherAlert(string $id, string $event, string $headline, string $severity, ?CarbonImmutable $onset, ?CarbonImmutable $endsAt)` with `endsAt` = `ends ?? expires` (the live sample has `expires` before `onset`: `expires` is the message's own expiry, not the hazard's), `isCurrent(CarbonImmutable $now): bool` (`endsAt` null or after now), `startsLater(CarbonImmutable $now): bool`. `WeatherAlerts(list<WeatherAlert> $alerts)` stored with kind `Alerts` under the zone (`FLZ206`); **every zone of a visible beach is written each run, an empty list included**, so "no alerts" is a fresh fact.
- Produces: `NwsAlertsImporter` (source `NwsAlerts`): one `activeAlerts()` call for the distinct `nws_zone`s of visible beaches; an alert belongs to every zone in its `properties.geocode.UGC`.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 16:00', 'UTC'));
    $this->beach = Beach::factory()->create(['slug' => 'destin-test', 'latitude' => 30.3935, 'longitude' => -86.4958]);
    Http::fake([
        'api.weather.gov/points/30.3935,-86.4958' => Http::response(fixtureBody('nws/points-destin.json')),
        'api.weather.gov/gridpoints/MOB/111,57/stations*' => Http::response(fixtureBody('nws/stations-destin.json')),
        'api.weather.gov/stations/KDTS/observations/latest' => Http::response(fixtureBody('nws/observation-latest-KDTS.json')),
        'api.weather.gov/gridpoints/MOB/111,57/forecast' => Http::response(fixtureBody('nws/forecast-destin.json')),
        'api.weather.gov/alerts/active*' => Http::response(fixtureBody('nws/alerts-point-destin.json')),
    ]);
});

it('links a beach to its NWS grid, zone and station', function (): void {
    app(RunImportAction::class)->execute(ImportSource::NwsWeather);
    expect($this->beach->fresh())->nws_office->toBe('MOB')->nws_grid_x->toBe(111)->nws_grid_y->toBe(57)->nws_zone->toBe('FLZ206')->nws_station->toBe('KDTS');
});

it('stores the weather in °F and mph with today\'s forecast', function (): void {
    app(RunImportAction::class)->execute(ImportSource::NwsWeather);
    $weather = WeatherReading::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Weather, 'MOB/111,57')->payload);
    expect($weather)->temperatureF->toBe(54)->description->toBe('Clear')->windMph->toBe(6)->windDirection->toBe('E')
        ->and($weather->today)->name->toBe('Today')->temperatureF->toBe(63)->shortForecast->toBe('Partly Sunny');
});

it('stores the zone\'s alerts with their real end', function (): void {
    $this->beach->update(['nws_zone' => 'FLZ206']);
    app(RunImportAction::class)->execute(ImportSource::NwsAlerts);
    $alert = WeatherAlerts::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Alerts, 'FLZ206')->payload)->alerts[0];
    expect($alert->event)->toBe('Rip Current Statement')->and($alert->endsAt->toIso8601String())->toBe('2026-12-25T00:00:00+00:00')
        ->and($alert->isCurrent(now()->toImmutable()))->toBeTrue()->and($alert->startsLater(now()->toImmutable()))->toBeTrue();
});

it('keeps the last reading when NWS fails', function (): void {
    ConditionsReading::factory()->weather('MOB/111,57', temperatureF: 70)->create();
    $this->beach->update(['nws_office' => 'MOB', 'nws_grid_x' => 111, 'nws_grid_y' => 57, 'nws_station' => 'KDTS', 'nws_linked_at' => now()]);
    Http::fake(['api.weather.gov/*' => Http::response('Service Unavailable', 503)]);
    $run = app(RunImportAction::class)->execute(ImportSource::NwsWeather);
    expect($run->status)->toBe(ImportRunStatus::Failed)
        ->and(WeatherReading::fromArray(ConditionsReading::first()->payload)->temperatureF)->toBe(70);
});
```

Plus `UnitsTest` (12 °C → 54, 9.252 km/h → 6, 90° → "E", nulls stay null) and a test that an alerts run writes an empty list for a zone with no alerts.

Test data helpers added here and reused by Tasks 5–8: `ConditionsReadingFactory` states `weather(string $station, ?int $temperatureF = 68, ?CarbonInterface $observedAt = null)` and `alerts(string $zone, list<WeatherAlert> $alerts)`; `alertSample(string $event, CarbonInterface $onset, CarbonInterface $ends): WeatherAlert` in `tests/Pest.php`. Task 5 adds `surfZone(string $zone, string $issuedOn, list<RipCurrentRisk> $days)` and `daySample(string $period, RipCurrentRisk $rip): SurfZoneDay`; Task 6 adds `tides(string $station, list<TideEvent> $events)`, `waterTemp(string $station, float $fahrenheit, ?CarbonInterface $observedAt = null)` and `uv(string $zip, int $index, string $date)`. Every state builds its payload with the DTO's `toArray()`.

- [ ] **Step 2: Run to verify they fail** — `--filter='NwsClient|NwsWeatherImporter|NwsAlertsImporter|Units'`, FAIL.
- [ ] **Step 3: Implement** the readings storage, DTOs, client, action and both importers; tag the importers.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(conditions): readings storage, NWS weather and alerts"`

---

### Task 5: Surf zone forecast (rip current risk, surf, water and UV outlook)

**Files:**
- Create: `app/Enums/RipCurrentRisk.php`, `app/Data/Conditions/{SurfZoneDay,SurfZoneForecast}.php`, `app/Services/Sources/Nws/{BeachForecastClient,SurfZoneImporter}.php`
- Test: `tests/Feature/Sources/SurfZoneImporterTest.php`, `tests/Unit/SurfZoneForecastTest.php`

**Interfaces:**
- Consumes: `ArcGisClient`, `ConditionsReadingRepository`.
- Produces: `RipCurrentRisk` (`Low = 'low'`, `Moderate = 'moderate'`, `High = 'high'`; `fromNws(?string $text): ?self` case-insensitive; `label()` "Low"/"Moderate"/"High"; `tone()` good/caution/danger).
- Produces: `BeachForecastClient::day(int $layer): list<array<string, mixed>>` — `https://mapservices.weather.noaa.gov/vector/rest/services/outlooks/marine_beachforecast_summary/FeatureServer/{layer}` (0 = day 1, 1 = day 2) with `where=siteid IN ('mob','tae')`, `outFields=*`, `returnGeometry=false`; returns the attributes.
- Produces: `SurfZoneDay(string $period, ?RipCurrentRisk $rip, ?string $surf, ?string $uv, ?string $waterTemperature)` — texts as NWS writes them ("Around 1 foot.", "Moderate", "in the upper 50s"); `"N/A"` and null become null. `SurfZoneForecast(string $zone, CarbonImmutable $issuedOn, list<SurfZoneDay> $days)` — `issuedOn` = `productdat` ("12/21/2026", a Chicago date); `forDate(CarbonImmutable $date): ?SurfZoneDay` returns `days[$date − issuedOn in days]` when that index exists, else null (so a forecast issued yesterday answers today with its second day, and nothing for the day after).
- Produces: `SurfZoneImporter` (source `NwsSurfZone`): reads layers 0 and 1; keeps rows whose `id` matches `/^flz\d{3}$/` (drops the `FL_NOSRF` filler and the split FLZ114 rows, which no beach uses); writes one `SurfZone` reading per zone (key upper-cased, `FLZ206`); a zone missing from day 2 keeps a one-day forecast. Zero matching rows → `SourceException` "no surf zone rows". Not built here: parsing the SRF text product as a fallback (NWS calls this map service experimental; if the Data feeds screen shows it failing often, a later plan adds the SRF parser — sample texts are in the research notes).

- [ ] **Step 1: Write the failing tests**

```php
it('stores today and tomorrow per surf zone', function (): void {
    Http::fake([
        'mapservices.weather.noaa.gov/*/FeatureServer/0/query*' => Http::response(fixtureBody('nws/beachforecast-day1.json')),
        'mapservices.weather.noaa.gov/*/FeatureServer/1/query*' => Http::response(fixtureBody('nws/beachforecast-day2.json')),
    ]);
    app(RunImportAction::class)->execute(ImportSource::NwsSurfZone);
    $forecast = SurfZoneForecast::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::SurfZone, 'FLZ206')->payload);
    expect($forecast->days[0])->rip->toBe(RipCurrentRisk::Low)->surf->toBe('Around 1 foot.')->uv->toBe('Moderate')->waterTemperature->toBe('in the upper 50s')
        ->and($forecast->days[1])->period->toBe('Tuesday')->rip->toBe(RipCurrentRisk::High)->surf->toBe('3 to 5 feet.')->uv->toBeNull()
        ->and(app(ConditionsReadingRepository::class)->find(ConditionsKind::SurfZone, 'FL_NOSRF'))->toBeNull();
});

it('answers a date from the issue date, never a stale today', function (): void {
    $forecast = new SurfZoneForecast('FLZ108', CarbonImmutable::parse('2026-12-21'), [daySample('Today', RipCurrentRisk::Moderate), daySample('Tuesday', RipCurrentRisk::High)]);
    expect($forecast->forDate(CarbonImmutable::parse('2026-12-21'))->rip)->toBe(RipCurrentRisk::Moderate)
        ->and($forecast->forDate(CarbonImmutable::parse('2026-12-22'))->rip)->toBe(RipCurrentRisk::High)
        ->and($forecast->forDate(CarbonImmutable::parse('2026-12-23')))->toBeNull();
});
```

- [ ] **Step 2: Run to verify they fail** — `--filter='SurfZone'`, FAIL.
- [ ] **Step 3: Implement** the enum, DTOs, client and importer; tag it.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(conditions): NWS surf zone forecast with rip current risk"`

---

### Task 6: Tides, water temperature (NOAA) and UV index (EPA)

**Files:**
- Create: `app/Data/Conditions/{TideEvent,TidePredictions,WaterTemperature,UvForecast}.php`, `app/Enums/UvLevel.php`, `app/Services/Sources/Noaa/{CoopsClient,TidesImporter,WaterTemperatureImporter}.php`, `app/Services/Sources/Epa/{EpaUvClient,UvImporter}.php`
- Test: `tests/Feature/Sources/TidesImporterTest.php`, `tests/Feature/Sources/WaterTemperatureImporterTest.php`, `tests/Feature/Sources/UvImporterTest.php`

**Interfaces:**
- Produces: `CoopsClient` (`https://api.tidesandcurrents.noaa.gov/api/prod/datagetter`, always `time_zone=gmt`, `units=english`, `format=json`, `application=LiveEmeraldCoast`): `hiLoPredictions(string $station, CarbonImmutable $from): list<array{t: string, v: string, type: string}>` (`product=predictions`, `interval=hilo`, `datum=MLLW`, `begin_date={Ymd of $from in UTC}`, `range=72`); `latestWaterTemperature(string $station): array{t: string, v: string}` (`product=water_temperature`, `date=latest`). CO-OPS answers errors with HTTP 200 and an `error.message` key → `SourceException` with that message.
- Produces: `TideEvent(CarbonImmutable $at, float $heightFt, bool $isHigh)` (`t` parsed as UTC); `TidePredictions(string $station, string $stationName, list<TideEvent> $events)`, `upcoming(CarbonImmutable $now, int $limit = 4): list<TideEvent>`. Stored with kind `Tides` under the station id; the name comes from `config('lec.stations.tide')`.
- Produces: `WaterTemperature(string $station, string $stationName, float $fahrenheit, CarbonImmutable $observedAt)` stored with kind `WaterTemp` under the station id.
- Produces: `TidesImporter` (`NoaaTides`) and `WaterTemperatureImporter` (`NoaaWaterTemp`) over the distinct `tide_station` / `water_temp_station` values of visible beaches; a station error → warning ("No water temperature from 8729547: No data was found…"), the previous reading stays; every station failing → `SourceException`.
- Produces: `EpaUvClient::daily(string $zip): array{UV_INDEX: string, DATE: string}` — `https://data.epa.gov/dmapservice/getEnvirofactsUVDAILY/ZIP/{zip}/JSON`; a 404 or an `error` body → `SourceException`. `UvForecast(string $zip, int $index, CarbonImmutable $date)` (`DATE` "Dec/21/2026" is a Chicago date; `UV_INDEX` is a string), stored with kind `Uv` under the ZIP. `UvImporter` (`EpaUv`) over the distinct `uv_zip` of visible beaches, warnings as above.
- Produces: `UvLevel::fromIndex(int $index): self` — EPA scale: 0–2 `Low` (good), 3–5 `Moderate` (neutral), 6–7 `High` (caution), 8–10 `VeryHigh` "Very high" (danger), 11+ `Extreme` (danger); `label()`, `tone()`.

- [ ] **Step 1: Write the failing tests**

```php
it('stores high and low tides in UTC and lists the next ones', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Beach::factory()->create(['tide_station' => '8729210']);
    Http::fake(['api.tidesandcurrents.noaa.gov/*' => Http::response(fixtureBody('noaa/predictions-hilo-8729210.json'))]);
    app(RunImportAction::class)->execute(ImportSource::NoaaTides);
    Http::assertSent(fn (Request $r): bool => $r['time_zone'] === 'gmt' && $r['interval'] === 'hilo' && $r['begin_date'] === '20261221');
    $next = TidePredictions::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Tides, '8729210')->payload)->upcoming(now()->toImmutable());
    expect($next[0])->isHigh->toBeTrue()->heightFt->toBe(1.692)
        ->and($next[0]->at->setTimezone('America/Chicago')->format('D g:i A'))->toBe('Mon 11:14 AM')
        ->and(count($next))->toBe(4);
});

it('stores the latest water temperature and keeps it when a station has none', function (): void {
    Beach::factory()->create(['water_temp_station' => '8729210']);
    Beach::factory()->create(['water_temp_station' => '8729840']);
    Http::fake([
        'api.tidesandcurrents.noaa.gov/*station=8729210*' => Http::response(fixtureBody('noaa/water-temperature-latest-8729210.json')),
        'api.tidesandcurrents.noaa.gov/*station=8729840*' => Http::response(fixtureBody('noaa/water-temperature-no-data.json')),
    ]);
    $run = app(RunImportAction::class)->execute(ImportSource::NoaaWaterTemp);
    expect($run->status)->toBe(ImportRunStatus::Succeeded)->and($run->warnings[0])->toContain('No data was found')
        ->and(WaterTemperature::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::WaterTemp, '8729210')->payload)->fahrenheit)->toBe(59.9);
});

it('stores the UV index for the coast\'s date', function (): void {
    Beach::factory()->create(['uv_zip' => '32541']);
    Http::fake(['data.epa.gov/*/ZIP/32541/JSON' => Http::response(fixtureBody('epa/uv-daily-32541.json'))]);
    app(RunImportAction::class)->execute(ImportSource::EpaUv);
    $uv = UvForecast::fromArray(app(ConditionsReadingRepository::class)->find(ConditionsKind::Uv, '32541')->payload);
    expect($uv->index)->toBe(3)->and($uv->date->toDateString())->toBe('2026-12-21')->and(UvLevel::fromIndex(3))->toBe(UvLevel::Moderate);
});

it('fails the UV run when the only ZIP is unknown', function (): void { /* 404 with epa/uv-unknown-zip.json → Failed, error contains 'could not be located' */ });
```

- [ ] **Step 2: Run to verify they fail** — `--filter='TidesImporter|WaterTemperatureImporter|UvImporter'`, FAIL.
- [ ] **Step 3: Implement** the DTOs, enum, clients and importers; tag the importers.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(conditions): NOAA tides and water temperature, EPA UV index"`

---

### Task 7: Red tide (FWC) and water-quality sites (Florida Department of Health)

**Files:**
- Create: migrations `create_red_tide_samples_table` (`hab_id` VARCHAR(24) unique, `sampled_on` DATE, `location` VARCHAR(160), `county` VARCHAR(32) (FWC's text, Gulf County included), `latitude`/`longitude`, `level` VARCHAR(32), timestamps), `create_water_quality_sites_table` (`station_id` VARCHAR(32) unique, `name` VARCHAR(120), `county` VARCHAR(32), `latitude`/`longitude`, `is_active` bool, `results_url` VARCHAR(500), `missing_since` nullable, timestamps), `add_water_quality_site_to_beaches_table` (`water_quality_site_id` FK nullable `nullOnDelete`)
- Create: `app/Enums/RedTideLevel.php`, `app/Models/{RedTideSample,WaterQualitySite}.php`, factories, `app/Repositories/{RedTideSampleRepository,WaterQualitySiteRepository}.php`, `app/Services/Sources/Fwc/RedTideImporter.php`, `app/Services/Sources/Fdoh/WaterQualitySiteImporter.php`, `app/Actions/Beach/LinkBeachWaterQualitySiteAction.php`
- Modify: `app/Models/Beach.php` (`waterQualitySite()`), `BeachResource` (water-quality site select in "Conditions sources")
- Test: `tests/Feature/Sources/RedTideImporterTest.php`, `tests/Feature/Sources/WaterQualitySiteImporterTest.php`

**Interfaces:**
- Produces: `RedTideLevel` — `NotPresent = 'not_present'`, `VeryLow = 'very_low'`, `Low = 'low'`, `Medium = 'medium'`, `High = 'high'`; `fromAbundance(string $text): ?self` by prefix of FWC's exact strings ("not present/background (0-1,000)", "very low (>1,000-10,000)", "low (>10,000-100,000)", "medium (>100,000-1,000,000)", "high (>1,000,000)"); `label()` ("Not present", "Very low", …); `tone()` (NotPresent good, VeryLow/Low caution, Medium/High danger); `rank(): int`.
- Produces: `RedTideImporter` (source `FwcRedTide`): `ArcGisClient` on `https://services2.arcgis.com/z6TmTIyYXEYhuNM0/arcgis/rest/services/HAB_Current_Web_Layer/FeatureServer/0` with `where=SAMPLE_DATE >= CURRENT_TIMESTAMP - 8`, the envelope `geometry=-87.6,29.8,-85.3,30.7`, `geometryType=esriGeometryEnvelope`, `inSR=4326`, `spatialRel=esriSpatialRelIntersects` (the envelope also takes in St. Joseph Bay near Mexico Beach), `outFields=HAB_ID,SAMPLE_DATE,LOCATION,LATITUDE,LONGITUDE,Abundance,County`. `SAMPLE_DATE` is epoch milliseconds at midnight Eastern: store the Eastern date. Upsert by `HAB_ID`; delete samples whose `sampled_on` is older than 30 days (raw samples, not items with pages). An unknown `Abundance` text → warning, row skipped.
- Produces: `RedTideSampleRepository::worstNear(float $lat, float $lng, float $miles, CarbonImmutable $since): ?RedTideSample` — highest `level` rank within the distance and on or after the date; ties → the latest sample.
- Produces: `WaterQualitySiteImporter` (source `FdohSites`): `https://services1.arcgis.com/CY1LXxl9zlJeBuRZ/arcgis/rest/services/FloridaBeachSamplingPoints/FeatureServer/0` with `where=County IN ('Bay','Walton','Okaloosa','Santa Rosa','Escambia')`, `outFields=*`. Key `STORET_Sta`; `name` = `ucwords(mb_strtolower(SPLocation))` ("8TH STREET" → "8th Street"); `is_active` = `Active === 'Yes'`; `results_url` = `Link`; **coordinates from the `SPLat`/`SPLong` parameters inside `Link` when both parse as numbers, else the `SPLat`/`SPLong` attributes** (the attributes have known errors, e.g. Casino Beach's longitude). Upsert, `missing_since` for sites no longer returned (same half-guard as Task 3), then `LinkBeachWaterQualitySiteAction` for every visible beach.
- Produces: `LinkBeachWaterQualitySiteAction::execute(Beach $beach): Beach` — when the beach has no site or its site is inactive or missing: the nearest active, present site within 2 miles, else null.
- The test **results** are not fetched: FDOH publishes them only on Caspio pages whose robots.txt says `Disallow: /`. The beach page links to `results_url` instead (Task 8).

- [ ] **Step 1: Write the failing tests**

```php
it('stores red tide samples with their level and Eastern date', function (): void {
    Http::fake(['services2.arcgis.com/*' => Http::response(fixtureBody('fwc/hab-current.json'))]);
    app(RunImportAction::class)->execute(ImportSource::FwcRedTide);
    expect(RedTideSample::where('hab_id', 'HABW261218-017')->first())
        ->sampled_on->toDateString()->toBe('2026-12-17')->level->toBe(RedTideLevel::NotPresent)->location->toBe('Sand Island; NE of (Pensacola Bay)');
});

it('finds the worst recent sample near a beach', function (): void {
    RedTideSample::factory()->create(['level' => RedTideLevel::Low, 'sampled_on' => '2026-12-15', 'latitude' => 30.33, 'longitude' => -87.14]);
    RedTideSample::factory()->create(['level' => RedTideLevel::High, 'sampled_on' => '2026-12-01', 'latitude' => 30.33, 'longitude' => -87.14]);  // too old
    RedTideSample::factory()->create(['level' => RedTideLevel::Medium, 'sampled_on' => '2026-12-16', 'latitude' => 30.39, 'longitude' => -86.50]);  // too far
    expect(app(RedTideSampleRepository::class)->worstNear(30.3318, -87.1407, 10, CarbonImmutable::parse('2026-12-13'))->level)->toBe(RedTideLevel::Low);
});

it('stores sampling sites with the coordinates from their link and links beaches', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    Http::fake(['services1.arcgis.com/*' => Http::response(fixtureBody('fdoh/sampling-points.json'))]);
    app(RunImportAction::class)->execute(ImportSource::FdohSites);
    $site = WaterQualitySite::where('station_id', 'Bay12')->first();
    expect($site)->name->toBe('8th Street')->latitude->toEqual('29.9368917')
        ->and(Beach::where('slug', 'mexico-beach')->first()->water_quality_site_id)->toBe($site->id);
});
```

- [ ] **Step 2: Run to verify they fail** — `--filter='RedTideImporter|WaterQualitySiteImporter'`, FAIL.
- [ ] **Step 3: Implement** migrations, enum, models, factories, repositories, importers and the link action; tag the importers.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(conditions): FWC red tide samples and Florida Health sampling sites"`

---

### Task 8: Beach conditions, the conditions strip and the `beach_conditions` section

**Files:**
- Create: `app/Data/Conditions/{BeachConditions,RedTideSummary,FlagInfo}.php`, `app/Services/Conditions/{BeachConditionsService,BeachConditionsProvider}.php`, `config/lec/flags.php`, `app/Services/Content/LiveSections/BeachConditionsSection.php`, `resources/views/site/sections/beach_conditions/{panel,compact}.blade.php`, `resources/views/site/partials/conditions-credits.blade.php`
- Modify: `app/Contracts/ConditionsProvider.php` (add `forBeach`), `app/Data/ConditionsSnapshot.php` (`townName` → `placeName`), `app/Services/Conditions/NullConditionsProvider.php`, `resources/views/components/site/conditions-strip.blade.php` (takes `:snapshot`, label "Conditions at {placeName}"), `resources/views/site/layouts/app.blade.php` (prop `conditions`: a snapshot from the page, else the provider's `forTown(CurrentTown)`), `resources/views/site/towns/show.blade.php` and `TownPageController` (pass `forTown($town)`), `app/Data/PageContext.php` (add `?Beach $beach = null` as the last constructor parameter; `forRequest(Beach)` → that beach, its town, the town's first area; `sponsoredBy()` keeps the beach), `app/Providers/AppServiceProvider.php` (bind `BeachConditionsProvider`, register the section, `appendForTown('beach_conditions', 'compact', [], 20)`)
- Test: `tests/Feature/Conditions/BeachConditionsServiceTest.php`, `tests/Feature/Conditions/ConditionsStripTest.php`, `tests/Feature/Content/BeachConditionsSectionTest.php`, update `tests/Feature/Site/LayoutTest.php`

**Interfaces:**
- Produces: `BeachConditions(Beach $beach, ?WeatherReading $weather, list<WeatherAlert> $alerts, ?SurfZoneDay $today, ?SurfZoneDay $tomorrow, ?TidePredictions $tides, list<TideEvent> $nextTides, ?WaterTemperature $water, ?UvForecast $uv, ?RedTideSummary $redTide, ?WaterQualitySite $waterQualitySite, FlagInfo $flags, ?CarbonImmutable $updatedAt)`, `isEmpty(): bool` (nothing but the flag info). `RedTideSummary(RedTideLevel $level, CarbonImmutable $sampledOn, string $location)`. `FlagInfo(string $agency, ?string $url, ?string $textAlert)`.
- Produces: `BeachConditionsService::forBeach(Beach $beach): BeachConditions` — "now" and "today" in `America/Chicago`. **Freshness** (anything older is left out):
  - weather observation: `observedAt` within 3 hours (the forecast period still shows when the observation is old, while its `endsAt` is in the future);
  - alerts: reading fetched within 2 hours; alerts that are current, or start within 48 hours;
  - surf zone: `forDate(today)` and `forDate(tomorrow)` (Task 5);
  - tides: the next 4 events after now;
  - water temperature: `observedAt` within 6 hours;
  - UV: `date` equals today;
  - red tide: `worstNear(beach, 10 miles, since today − 8 days)`;
  - `updatedAt`: the latest `fetched_at` of the readings used.
- Produces: `config/lec/flags.php` by county value — `bay`: "Panama City Beach Fire Rescue", `https://pcbfl.gov/departments/fire-department/beach-safety/flag-warning`, "Text PCBFLAGS to 888777"; `walton`: "South Walton Fire District", `https://www.swfd.org/beach-safety/surf-conditions`, null; `okaloosa`: "Okaloosa County Beach Safety", `https://myokaloosa.gov/node/214`, "Text BEACH to 44144"; `santa_rosa`: "Santa Rosa County", `https://www.santarosa.fl.gov/318/Navarre-Beach-Pavilions`, null; `escambia`: "Escambia County", null, "Text PBFLAGS to 888777". (Pages are linked, never fetched.)
- Produces: `ConditionsProvider::forBeach(Beach $beach): ?ConditionsSnapshot`; `BeachConditionsProvider::forTown(Town $town)` uses the nearest visible beach within 25 miles of the town center (none → null). Snapshot items, in this order, at most 6, omitted when unknown:
  1. the first current alert: label "Alert", value its `event`, tone danger (an alert that starts later: value "{event} from {Tue 12 PM}", tone caution);
  2. "Rip current" → "Rip current: {Low|Moderate|High}", tone from the risk;
  3. "Water" → "Water {60}°";
  4. "Air" → "{54}° {Clear}" (observation; else the forecast period "{63}° {Partly Sunny}");
  5. "UV" → "UV {3} {Moderate}", tone from `UvLevel`;
  6. "Red tide" → "Red tide: {Low}" only when the level is not `NotPresent`, tone from the level.
- Produces: live section `beach_conditions` (label "Beach conditions", variants `panel`, `compact`; field `beach_id` (Select of visible beaches, placeholder "The page's beach, else the nearest beach")) — beach = chosen → context beach → nearest visible beach to the context town. **panel**: heading "Conditions at {beach}" and "Updated {g:i A}"; alerts (event, headline, until); "Today" and "Tomorrow" rows with rip current risk (colored chip) and surf; "Water {°} at {station name}" plus the forecast text; air temperature, sky, wind "{6} mph {E}"; the next tides "High 1.7 ft · 11:14 AM"; UV; red tide line "Red tide: {level} (FWC sample {Dec 17}, {location})"; the water-quality line "Water quality is sampled at {site} by the Florida Department of Health: [see the latest results]" (`results_url`, `rel="noopener"`, new tab); **always** the flag notice "Check the posted flag at the beach." with "Flag updates: [{agency}]" and the text alert when known; nothing known → "Conditions are not available right now." above the flag notice; then `conditions-credits` (only the sources whose data is shown). **compact**: one row of the strip's items under "Conditions at {beach}", linking to the beach page once `beaches.show` exists (`Route::has`).

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 18:00', 'UTC'));   // noon in Chicago
    $this->beach = Beach::factory()->linked(zone: 'FLZ206', grid: 'MOB/111,57', tide: '8729547', water: '8729210', uv: '32541')->create(['county' => 'okaloosa']);
});

it('assembles fresh conditions and leaves stale ones out', function (): void {
    ConditionsReading::factory()->weather('MOB/111,57', temperatureF: 54, observedAt: now()->subHours(4))->create();   // too old
    ConditionsReading::factory()->surfZone('FLZ206', issuedOn: '2026-12-20', days: [RipCurrentRisk::Low, RipCurrentRisk::High])->create();
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now()->subHour())->create();
    ConditionsReading::factory()->uv('32541', index: 3, date: '2026-12-20')->create();   // yesterday's
    $conditions = app(BeachConditionsService::class)->forBeach($this->beach);
    expect($conditions->weather?->temperatureF)->toBeNull()
        ->and($conditions->today->rip)->toBe(RipCurrentRisk::High)->and($conditions->tomorrow)->toBeNull()
        ->and($conditions->water->fahrenheit)->toBe(59.9)->and($conditions->uv)->toBeNull()
        ->and($conditions->flags->agency)->toBe('Okaloosa County Beach Safety');
});

it('uses the coast\'s date late in the evening', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 05:30', 'UTC'));   // 11:30 PM Dec 21 in Chicago
    ConditionsReading::factory()->surfZone('FLZ206', issuedOn: '2026-12-21', days: [RipCurrentRisk::Low, RipCurrentRisk::High])->create();
    ConditionsReading::factory()->uv('32541', index: 3, date: '2026-12-21')->create();
    $conditions = app(BeachConditionsService::class)->forBeach($this->beach);
    expect($conditions->today->rip)->toBe(RipCurrentRisk::Low)->and($conditions->uv->index)->toBe(3);
});

it('fills the strip in order with tones', function (): void {
    ConditionsReading::factory()->alerts('FLZ206', [alertSample('Rip Current Statement', onset: now()->subHour(), ends: now()->addDay())])->create();
    ConditionsReading::factory()->surfZone('FLZ206', issuedOn: '2026-12-21', days: [RipCurrentRisk::High])->create();
    ConditionsReading::factory()->waterTemp('8729210', 59.9, observedAt: now())->create();
    $snapshot = app(ConditionsProvider::class)->forBeach($this->beach);
    expect(collect($snapshot->items)->map(fn (ConditionsItem $i): string => "{$i->value}|{$i->tone}")->all())
        ->toBe(['Rip Current Statement|danger', 'Rip current: High|danger', 'Water 60°|neutral']);
});

it('always tells visitors to check the posted flag', function (): void {
    $html = renderLiveSection('beach_conditions', 'panel', ['beach_id' => $this->beach->id]);
    expect($html)->toContain('Conditions are not available right now.')->toContain('Check the posted flag at the beach.')
        ->toContain('Text BEACH to 44144')->toContain('href="https://myokaloosa.gov/node/214"');
});

it('shows the town page strip for the town\'s nearest beach', function (): void { /* seeded areas + beach near Destin with a surf reading → GET /towns/destin contains 'data-conditions-strip' and 'Conditions at {beach name}' */ });
```

`renderLiveSection(string $type, string $variant, array $data, ?PageContext $context = null): string` goes in `tests/Pest.php`. `BeachFactory::linked(...)` and the `ConditionsReadingFactory` states (`weather`, `alerts`, `surfZone`, `waterTemp`, `uv`, `tides`) build payloads through the DTOs' `toArray()`. Update `LayoutTest` for the renamed snapshot field.

- [ ] **Step 2: Run to verify they fail** — `--filter='BeachConditions|ConditionsStrip|Layout'`, FAIL.
- [ ] **Step 3: Implement** the DTOs, service, provider, flags config, section and views; the layout, strip, town page and `PageContext` changes; registrations.
- [ ] **Step 4: Run to verify they pass** — PASS, and the whole suite still passes (`docker compose exec app php artisan test --compact`), since `PageContext` and the strip changed.
- [ ] **Step 5: Commit** — `git commit -m "feat(conditions): beach conditions, live strip and beach_conditions section"`

---

### Task 9: Maps and the `beach_access_map` section

**Files:**
- Create: `config/lec/maps.php`, `resources/js/map.js`, `resources/views/components/site/map.blade.php`, `app/Services/Content/LiveSections/BeachAccessMapSection.php`, `resources/views/site/sections/beach_access_map/map.blade.php`, `resources/views/site/partials/access-point-card.blade.php`
- Modify: `package.json` (`leaflet` `^1.9.4`), `resources/js/site.js` (load `map.js` with a dynamic `import()` only when `[data-map]` exists), `resources/css/site.css` (Leaflet popup and attribution colors from the palette), `.env.example` (`LEC_MAP_TILE_URL=`), `AppServiceProvider` (register the section)
- Test: `tests/Feature/Content/BeachAccessMapSectionTest.php`, `tests/Feature/Site/MapComponentTest.php`

**Interfaces:**
- Produces: `config/lec/maps.php` — `tile_url` (env `LEC_MAP_TILE_URL`, default `https://tiles.stadiamaps.com/tiles/alidade_smooth/{z}/{x}/{y}{r}.png`; empty → the map draws its markers on a plain background with no tile layer), `attribution` = `&copy; <a href="https://stadiamaps.com/" target="_blank" rel="noopener">Stadia Maps</a>, &copy; <a href="https://openmaptiles.org/" target="_blank" rel="noopener">OpenMapTiles</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>`, `max_zoom` 20. Stadia authenticates by the site's domain (no key in the page; `localhost` works without an account); the nginx `Referrer-Policy: strict-origin-when-cross-origin` already sends the origin it checks.
- Produces: `<x-site.map :label="…" :lat="…" :lng="…" :zoom="15" :list="'beach-access-12'" />` → `<div data-map data-lat data-lng data-zoom data-list data-tile-url data-attribution data-max-zoom role="region" aria-label="{label}" class="h-72 md:h-96 …">`. `map.js` (Leaflet, its CSS imported there): one marker per `#{list} [data-marker][data-lat][data-lng]`, whose popup is a clone of that item's `[data-popup]` content (server-rendered and escaped by Blade; the script never builds HTML from strings); with two or more markers `fitBounds` with padding, else the given center and zoom; the attribution control shows `data-attribution`.
- Produces: live section `beach_access_map` (label "Beach access map", variant `map`; field `beach_id`, as `beach_conditions`) — heading "Beach access at {beach}"; the map; under it the accessible list `<ul id="beach-access-{beach id}">` of the beach's visible, present access points, each an `access-point-card`: name with "#18" when numbered, address, chips only for known **yes** values ("Parking", "{36} spaces", "Paid parking", "Restrooms", "Showers", "Walkover", "Wheelchair access", "Lifeguard", "Dogs allowed"), and "Directions" (`https://www.google.com/maps/dir/?api=1&destination={lat},{lng}`, new tab, `rel="noopener"`, `aria-label="Directions to {name}"`); each card is also the marker's popup. No access points → one marker at the beach center and "No public access points are listed for this beach." Credit line "Access data: {credits of the sources present}".

- [ ] **Step 1: Write the failing tests**

```php
it('lists the beach\'s access points as map markers with directions', function (): void {
    $beach = Beach::factory()->create(['name' => 'Navarre Beach']);
    BeachAccessPoint::factory()->fdep('34SR008000')->for($beach)->create(['name' => 'Michigan Street', 'has_parking' => true, 'parking_spaces' => 36, 'has_restrooms' => false, 'latitude' => 30.3749096, 'longitude' => -86.8995738]);
    BeachAccessPoint::factory()->fdep('X1')->for($beach)->missing()->create(['name' => 'Gone']);
    $html = renderLiveSection('beach_access_map', 'map', ['beach_id' => $beach->id]);
    expect($html)->toContain('Beach access at Navarre Beach')->toContain('data-map')->toContain('data-marker')
        ->toContain('36 spaces')->not->toContain('Restrooms')->not->toContain('Gone')
        ->toContain('https://www.google.com/maps/dir/?api=1&amp;destination=30.3749096,-86.8995738')
        ->toContain('Access data: Florida DEP');
});

it('centers on the beach when it has no public access points', function (): void { /* Alys Beach factory, no points → one data-marker, 'No public access points are listed for this beach.' */ });

it('writes the tile settings and the attribution on the map element', function (): void {
    config()->set('lec.maps.tile_url', '');
    $html = Blade::render('<x-site.map label="Test" :lat="30.4" :lng="-86.5" list="x" />');
    expect($html)->toContain('data-tile-url=""')->toContain('aria-label="Test"')->toContain('Stadia Maps');
});
```

- [ ] **Step 2: Run to verify they fail** — `--filter='BeachAccessMapSection|MapComponent'`, FAIL.
- [ ] **Step 3: Implement** the config, component, script, section, card and styles; `docker compose --profile e2e run --rm playwright npm install && docker compose --profile e2e run --rm playwright npm run build`, and `docker compose build app` to confirm the Vite stage builds with Leaflet.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(maps): Leaflet maps on Stadia tiles and the beach access map section"`

---

### Task 10: Beach pages, the beaches list and `beaches_nearby`

**Files:**
- Create: `app/Http/Controllers/Site/{BeachPageController,BeachIndexController}.php`, `resources/views/site/beaches/{index,show}.blade.php`, `app/Services/Content/LiveSections/BeachesNearbySection.php`, `resources/views/site/sections/beaches_nearby/{cards,list}.blade.php`, `app/Services/Seo/Sitemap/BeachSitemapSource.php`, `app/Filament/Admin/Resources/Beaches/Pages/EditBeach.php` (header action "Edit page content")
- Modify: `routes/site.php`, `app/Services/Content/AutomaticSections.php` (`appendForBeach`, `forBeach`), `app/Actions/Page/OpenIntroPageAction.php` (accepts `Beach`), `app/Filament/Forms/SharePreviewSeo.php` and `app/Http/Controllers/Site/PageController.php` (beach intro previews), `app/Services/Seo/{SeoMetaBuilder,JsonLdBuilder}.php` (`forBeach`, `forBeaches`, `beach()`), `app/Contracts/SitemapSource.php` docblock (no access points), `app/Providers/AppServiceProvider.php` (tag the sitemap source; register the section; automatic sections below), `database/seeders/HomePageSeeder.php` (a new home page also gets `beaches_nearby`)
- Test: `tests/Feature/Site/BeachPageTest.php`, `tests/Feature/Site/BeachIndexTest.php`, `tests/Feature/Content/BeachesNearbySectionTest.php`, extend `tests/Feature/Seo/SitemapTest.php` and `tests/Feature/Admin/IntroPageTest.php`

**Interfaces:**
- Produces: routes `GET /beaches` → `beaches.index`, `GET /beaches/{slug}` → `beaches.show` (`[a-z0-9-]+`); a hidden or unknown beach → 404 (so a merged beach's redirect from Task 2 answers). "Beaches" appears in the main menu and the mobile tabs by itself (`SiteNavigation` shows items whose route exists).
- Produces: `AutomaticSections::appendForBeach(string $type, string $variant, array $data = [], int $position = 100): void`, `forBeach(Beach $beach): list<…>`; defaults registered in `AppServiceProvider`: beach → `beach_conditions` panel (10), `beach_access_map` map (20), `beaches_nearby` cards (40), `towns_in_area` chips (50); town → `beaches_nearby` cards (30); area → `beaches_nearby` list (30).
- Beach page composition (as the town page): automatic hero ("{beach}", "In [{town}](/towns/…)", full bleed) unless the published intro page starts with a `hero`; the intro page's other sections; the automatic sections; the strip under the hero is `forBeach($beach)`; `PageContext::forRequest($beach)`.
- Produces: live section `beaches_nearby` (label "Beaches nearby", variants `cards`, `list`; field `limit` 3–12, default 6) — origin = context beach (excluded from the list) → context town; with only an area in context: that area's beaches by name. Each beach: name linking to `beaches.show`, town, distance "{12} mi" from the origin, and today's rip current chip when known (`BeachConditionsService`).
- `/beaches`: heading "Beaches", each area group a `<section data-area="{area slug}">`, intro line "Rip current risk, water temperature and every public access, from Panama City to Pensacola.", a map of every visible beach (markers link to the beach pages, via `<x-site.map>`), then the beaches grouped by area in area order (a beach whose town is in two areas appears in both), each with town, distance from the current town and today's rip current chip.
- SEO: `SeoMetaBuilder::forBeach(Beach $beach, ?Page $intro): SeoMeta` — fallback title "{Beach} beach conditions and access", fallback text "Rip current risk, water temperature, tides and every public beach access with parking and restrooms at {Beach} in {Town}, Florida."; JSON-LD `JsonLdBuilder::beach(Beach $beach, string $url): array` = `{"@context":"https://schema.org","@type":"Beach","name","url","geo":{"@type":"GeoCoordinates","latitude","longitude"},"address":{"@type":"PostalAddress","addressLocality":"{town}","addressRegion":"FL","addressCountry":"US"}}` plus breadcrumbs Home › Beaches › {Beach}. `forBeaches()`: title "Emerald Coast beaches", breadcrumbs Home › Beaches.
- Produces: `BeachSitemapSource` — `/beaches` and every visible beach, unless its intro page hides it (`SitemapRules::isListed`), `lastModified` = latest of the beach's `updated_at` and its published intro page's.
- Admin: "Edit page content" on the beach edit screen → `OpenIntroPageAction` then the intro page editor (as towns and areas).

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(fn () => $this->seed([AreaSeeder::class, BeachSeeder::class]));

it('shows a beach page with its conditions, map and nearby beaches', function (): void {
    $this->get('/beaches/casino-beach')->assertOk()
        ->assertSee('Pensacola Beach (Casino Beach)')->assertSeeText('In Pensacola Beach')
        ->assertSee('Check the posted flag at the beach.')->assertSee('Beach access at Pensacola Beach (Casino Beach)')
        ->assertSee('Beaches nearby')->assertSee('Fort Pickens');
});

it('renders a beach with nothing linked', function (): void {
    $alys = Beach::where('slug', 'alys-beach')->first();
    $alys->update(['tide_station' => null, 'water_temp_station' => null, 'uv_zip' => null, 'nws_zone' => null]);
    $this->get('/beaches/alys-beach')->assertOk()
        ->assertSee('No public access points are listed for this beach.')->assertSee('Conditions are not available right now.');
});

it('hides hidden beaches and redirects merged ones', function (): void { /* hidden → 404; MergeBeachesAction(seaside → watercolor) → GET /beaches/seaside 301 to /beaches/watercolor */ });

it('lets a published intro page lead the beach page', function (): void { /* OpenIntroPageAction(beach) + hero 'Navarre Beach, the quiet one' + publish → hero replaced, intro rich text above 'Conditions at' */ });

it('writes Beach JSON-LD and lists beaches in the sitemap', function (): void {
    $html = $this->get('/beaches/navarre-beach')->getContent();
    expect($html)->toContain('"@type":"Beach"')->and(app(JsonLdValidator::class)->validateHtml($html))->toBe([]);
    $this->get('/sitemap.xml')->assertSee(config('app.url').'/beaches/navarre-beach')->assertSee(config('app.url').'/beaches<', false);
});

it('lists beaches by area with the main menu item', function (): void {
    $this->get('/beaches')->assertOk()->assertSeeInOrder(['data-area="panama-city"', 'Mexico Beach', 'data-area="navarre"', 'Opal Beach', 'data-area="pensacola"', 'Fort Pickens'], false);
    expect(collect(app(SiteNavigation::class)->main())->pluck('label'))->toContain('Beaches');
});

it('orders nearby beaches by distance from the page\'s town', function (): void { /* context town destin (30.3935, -86.4958), limit 3 → Norriego Point (0.8 mi), Henderson Beach State Park (3.1 mi), Crystal Beach (4.3 mi); with Norriego Point as the context beach the origin is that beach and it is left out → Henderson Beach State Park (3.8 mi), John Beasley Park (4.5 mi), Crystal Beach (5.1 mi) */ });
```

- [ ] **Step 2: Run to verify they fail** — `--filter='BeachPage|BeachIndex|BeachesNearby|Sitemap|IntroPage'`, FAIL.
- [ ] **Step 3: Implement** routes, controllers, views, section, automatic sections, intro-page support, SEO, JSON-LD, sitemap source and the admin action.
- [ ] **Step 4: Run to verify they pass** — PASS, and the whole suite passes.
- [ ] **Step 5: Commit** — `git commit -m "feat(beaches): beach pages, beaches list, nearby beaches and SEO"`

---

### Task 11: Browser suite and phase gate

**Files:**
- Modify: `app/Console/Commands/BrowserSeedCommand.php` — also seeds the beaches, six access points for Navarre Beach (one numbered, one with parking), a published intro page for Navarre Beach, readings for Navarre Beach (surf zone today High, a Rip Current Statement alert, water 60°, UV 3, weather 68° Partly Sunny; all fresh at seed time) and the home page's `beaches_nearby`; and (deferred minor 11) **refuses unless the environment is `local` or `testing`**.
- Create: `tests/Browser/beaches.spec.ts`, `tests/Browser/support/blank-tile.png` (256×256 transparent PNG)
- Modify: `tests/Browser/support/test.ts` (every test routes `https://tiles.stadiamaps.com/**` to `blank-tile.png`, so the suite stays offline), `tests/Browser/admin.spec.ts`, `tests/Feature/Console/BrowserSeedCommandTest.php`
- Create: `docs/manual-testing/2026-12-phase1b.md`

**Interfaces:**
- Consumes: everything above.

- [ ] **Step 1: Write the seed command test** (idempotent; refuses in `production` and `staging`; seeds 37 beaches and Navarre Beach's access points and readings), run it to fail, implement, run it to pass.
- [ ] **Step 2: Write the Playwright specs** (both projects; `getByRole`/`getByLabel`; axe on every page, no serious or critical violations):
  - `beaches.spec.ts`: `/beaches` lists "Navarre Beach" and shows the map region; `/beaches/navarre-beach` shows the strip with "Rip current: High", the panel's "Check the posted flag at the beach.", the map with six markers (`.leaflet-marker-icon`), and clicking a marker opens a popup with a "Directions to …" link; the intro hero text shows; "Beaches" is in the menu (desktop) and the tabs (mobile).
  - `admin.spec.ts` (extend): the owner opens Data feeds and sees "Beach accesses (Florida DEP)"; opens Beaches, edits Navarre Beach's radius, saves, and the access list still shows its points.
- [ ] **Step 3: Run the browser suite**

Run: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test`
Expected: all specs pass in both projects.

- [ ] **Step 4: Run the full gate**

Run: `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95 && docker compose exec app vendor/bin/phpstan analyse && docker compose exec app vendor/bin/pint --test`
Expected: all green, coverage ≥ 95 %. Close gaps with tests, never exclusions.

- [ ] **Step 5: Manual check, written down**

Create `docs/manual-testing/2026-12-phase1b.md`, each step ending with its expected result marked ✅: run every import once against the live sources (`lec:import --all`) and open Data feeds (all green); open `/beaches/henderson-beach-state-park` at 390 px in a real browser (strip, panel, tiles from Stadia on localhost, markers and directions); hide an access point in the dashboard, run `lec:import fdep_access` again, and see it stay hidden; add a "Beach conditions" and a "Beach access map" section to a custom page and publish it.

- [ ] **Step 6: Commit**

```bash
git add -A && git commit -m "test: beach browser suite, seed data and Phase 1B gate"
```

---

## Before launch (owner, not code)

- **Map tiles:** create a Stadia Maps account, take the Starter plan ($20 a month, 1,000,000 tiles), and add the production domain (and any staging domain) under the property's authentication. Development on `localhost` needs no account.
- **Beach flags:** no county publishes a flag feed. The site shows the rip current risk and "Check the posted flag at the beach" with each agency's page and text alerts. South Walton Fire District shows its flag in its page's HTML, but its terms forbid commercial use without written permission; if the owner obtains it, a later plan can read that one flag.
- **Water quality:** Florida Health publishes the test results only on pages that forbid automated access. The beach pages link to the official results. If FDOH offers a feed or written permission, a later plan can show the numbers.
