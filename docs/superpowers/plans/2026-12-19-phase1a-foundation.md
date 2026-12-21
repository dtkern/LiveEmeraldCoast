# Phase 1A — Foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A running LiveEmeraldCoast site with the owner dashboard, areas and towns, the coastal layout, the page builder with live sections, town and area pages, a blog and full SEO: everything later Phase 1 plans plug data into.

**Architecture:** A new Laravel 13 + Filament 5 app built the way PrettyLeads is built (thin entry points → Actions/Services → Repositories → Models), but single-site: no brands, no tenancy. The public site is server-rendered Blade + Tailwind 4 + Alpine. Extension points that later plans fill are interfaces bound in the container: `ConditionsProvider` (conditions strip), `LiveSection` (page-builder sections fed by data), `AutomaticSections` (town/area page content), `SitemapSource` (sitemap entries), and route-driven navigation.

**Tech Stack:** PHP 8.4, Laravel 13, Filament 5, MySQL 8.4, Blade, Tailwind CSS 4 (Vite), Alpine, `mews/purifier`, GD, Pest 4 (+ pcov), Playwright + `@axe-core/playwright`, Pint, Larastan level 6, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md` (sections 3, 4, 5, 6.1, 6.3, 6.4, 6.9). Mockups: `docs/superpowers/specs/mockups/visual-style-v2.html`.

**Reference project (read-only):** `/Users/dankern/Projects/PrettyLeads/tatanka-properties` ("PrettyLeads"). Tasks say "port X" where its code is copied and adapted: remove every `brand_id`, `Brand`, `CurrentBrand`, `BelongsToBrand`, translation (`*_translations`, `Translatable`, locales) and `offerforge` reference.

### Phase 1 plans

Phase 1 of the spec ("The guide") is split into five plans, each leaving working, tested software. This is the first; each later one is written when the one before it is done.

| Plan | Delivers |
|---|---|
| **1A Foundation (this plan)** | Setup, owner dashboard, settings, media, areas and towns, layout and look, page builder, town and area pages, blog, SEO, sitemap, redirects. |
| 1B Beaches and conditions | Import framework and source-health screen; NWS, NOAA, EPA, FWC and FL DOH conditions; FDEP and Walton beach access import; Beach records; beach pages with a reusable access-point map centered on the beach; the conditions strip and live sections; Leaflet maps on a paid tile service. |
| 1C Events and members | Ticketmaster and calendar-feed imports, duplicate matching; event pages; "This weekend in [town]"; member accounts; event submission, approval queue and trusted members; member photo submissions to town and beach pages (same queue). |
| 1D Places, stays and things to do | OpenStreetMap import; Viator, GetYourGuide, Expedia and Booking.com adapters on placeholder keys with per-program switches; picture sources; claimed listings; "Report a problem"; Google Places switch (off). |
| 1E Ads, signup and launch | Owner's own sponsored cards in every ad slot; newsletter signup with email confirmation; affiliate disclosure, privacy and terms pages; production Docker/Caddy and the manual deploy workflow; Lighthouse. |

## Global Constraints

- Stack: "PHP 8.4, Laravel 13, Filament 5, Blade + Tailwind CSS 4 (Vite) + Alpine, Livewire where interactive, MySQL 8.4, `database` queue/cache/sessions, Docker Compose (custom, not Sail), Caddy for TLS". The host has no PHP: every PHP command runs in the container (`docker compose exec app …`).
- "External calls through `Illuminate\Http\Client`, no vendor SDKs." This plan makes none; the test suite never touches the network (`Http::preventStrayRequests()` in `Tests\TestCase`).
- Images: PrettyLeads does not use `intervention/image` (the spec's stack line is inaccurate); port its GD-based `WebpImageConverter`. HTML: `mews/purifier`.
- "One site, no multi-tenancy … Do not carry the brand/tenant model over."
- Layering as PrettyLeads `AGENTS.md` "Architectural Flow": Filament pages, controllers, commands and jobs are thin; writes go through an Action (`execute()`); every database read/write goes through a Repository; Models hold schema, casts and relations only; every Model has a Factory.
- PHP: `declare(strict_types=1)`, typed everything, constructor promotion, braces always, PHPDoc over inline comments, `final` classes.
- Data: `id` BIGINT auto-increment; UTC storage; display timezone `America/Chicago` (all five counties are Central); enum columns `VARCHAR(32)` cast to backed enums; lat/lng `DECIMAL(10,7)`; FKs `RESTRICT` unless stated.
- Language: everything in the product is US English. Docs and plans in English.
- Naming: config `config/lec.php` and `config/lec/*.php`; commands `lec:*`; env prefix `LEC_`; containers `lec_*`; databases `liveemeraldcoast` and `liveemeraldcoast_test`.
- Local ports: web `127.0.0.1:8110`, MySQL `127.0.0.1:3320` (8101, 8102 and 3317 are taken by other projects).
- Look: palette `navy #0c2d3a`, `teal #13a89e`, `seafoam #3cc3b5`, `foam #a8ece3`, `deep #0a6f73`, `deeper #0c4f5c`, `band #eef7f6`, `muted #6b8790`, `line #e6efef`. Text must pass WCAG AA: teal and muted fail on white at body size, so body-size teal text uses `deep`, and muted text uses `muted-text #557079` (my adjustment; the mockup's `#6b8790` stays for non-text decoration). Font: system sans-serif stack, no external fonts.
- Every page has SEO fields: "title, description, canonical address, hide-from-search toggle, social share image, title and description (Open Graph …, plus X/Twitter card tags), and a preview of the share card in the editor. Sensible defaults are generated so the owner only overrides what they want."
- Quality gate (as PrettyLeads): Pest `--parallel --coverage --min=95`, Larastan level 6 on `app/`, Pint (`laravel` preset), Playwright at 390 and 1366 px with no serious/critical axe violations. Never weaken a test to make it pass.
- Commit after every task, on `main` of the new repository (no remote yet). Commit messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. A custom page slug that collides with a fixed path (`blog`, `towns`, `areas`, `admin`, `sitemap.xml`, or a path later plans reserve such as `beaches`) must be refused on save with a clear message, not silently shadowed. Test in Task 7.
2. A `lec_town` cookie naming a deleted, hidden or made-up town must fall back to the default town with no error. Test in Task 6.
3. Rich text pasted from Word or another site (`<script>`, `onerror=`, `<iframe>`, `style=`) must be stripped; links to other sites get `rel="noopener"`. Test in Task 7.
4. Phone photos: HEIC refused with "The image must be a JPG, PNG or WebP file."; a rotated JPEG stored upright; over 12 MB refused. Test in Task 4.
5. A draft page, or a post published with a future date, reached by URL, blog list or sitemap must be invisible (404, not listed). Tests in Tasks 7, 11 and 12.

---

### Task 1: Project skeleton, Docker and tooling

**Files:**
- Create: the Laravel 13 skeleton in `/Users/dankern/Projects/LiveEmeraldCoast` (keep the existing `docs/`)
- Create: `compose.yml`, `docker/php/Dockerfile`, `docker/php/php.ini`, `docker/nginx/default.conf`, `docker/mysql/init/init.sql`, `docker/playwright/entrypoint.sh`, `playwright.config.ts`
- Create: `.env.example`, `.env.testing`, `phpunit.xml`, `phpstan.neon`, `pint.json`, `.gitignore`, `.dockerignore`, `.editorconfig`
- Create: `tests/TestCase.php`, `tests/Pest.php`, `tests/Feature/HealthTest.php`
- Create: `AGENTS.md`, `CLAUDE.md`
- Create: `config/lec.php`

**Interfaces:**
- Produces: running stack (`app`, `webserver`, `mysql`, `scheduler`, `worker`, `playwright` profile `e2e`); `Tests\TestCase` (RefreshDatabase, refuses a cached config or any database other than `liveemeraldcoast_test`/`liveemeraldcoast_test_test_<n>`, `Http::preventStrayRequests()`); `config('lec.*')` file.

- [ ] **Step 1: Create the skeleton and the repository**

```bash
cd /Users/dankern/Projects/LiveEmeraldCoast
git init -b main
docker run --rm -v "$PWD":/app -w /app composer:2.10.3 create-project laravel/laravel:^13 _skeleton --no-interaction
rsync -a _skeleton/ ./ && rm -rf _skeleton
```

- [ ] **Step 2: Port the Docker setup from PrettyLeads**

Copy `compose.yml`, `docker/php/*`, `docker/nginx/default.conf`, `docker/mysql/init/init.sql`, `docker/playwright/entrypoint.sh` and `playwright.config.ts`, then rename: image `lec-app`, containers `lec_app|lec_webserver|lec_mysql|lec_scheduler|lec_worker|lec_playwright`, network `lec_network`, defaults `APP_PORT=8110`, `FORWARD_DB_PORT=3320`, databases/users `liveemeraldcoast` and `liveemeraldcoast_test`. Worker command: `queue:work database --queue=default --sleep=3 --tries=1 --timeout=120 --max-time=3600`. `client_max_body_size 16m` in nginx. Playwright `baseURL: 'http://webserver'`, projects `mobile` (390×844) and `desktop` (1366×900).

- [ ] **Step 3: Install packages**

Composer require: `laravel/framework:^13.17`, `filament/filament:^5.0`, `mews/purifier:^3.4`. Dev: `pestphp/pest:^4.7`, `pestphp/pest-plugin-laravel:^4.1`, `larastan/larastan:^3.15`, `laravel/pint:^1.27`. npm dev: `tailwindcss@^4`, `@tailwindcss/vite@^4`, `vite@^8`, `laravel-vite-plugin@^3.1`, `@playwright/test@1.65.1`, `@axe-core/playwright@4.14.0`; npm: `alpinejs@^3`. Run composer through the container (`docker compose run --rm app composer …`).

- [ ] **Step 4: Write `Tests\TestCase` and the health test**

Port PrettyLeads `tests/TestCase.php` with the database names above and without the DNS resolver. `tests/Feature/HealthTest.php`:

```php
it('answers the health check', function (): void {
    $this->get('/up')->assertOk();
});
```

- [ ] **Step 5: Boot and run**

Run: `docker compose up -d --build && docker compose exec app php artisan key:generate && docker compose exec app php artisan migrate && docker compose exec app php artisan test --compact`
Expected: 1 passed. `curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8110/up` prints `200`.

- [ ] **Step 6: Write `AGENTS.md` and `CLAUDE.md`**

`AGENTS.md`: the project goal (spec section 1, two sentences), the Global Constraints above, the Docker table, the test rules (PrettyLeads `AGENTS.md` "Test Suite" items 1–4 and "Never weaken a test"), the layering rules and folder structure (PrettyLeads list without `Tenancy/`), and the commands (`docker compose exec app php artisan test --compact --filter=…`, `vendor/bin/pint --dirty`, `vendor/bin/phpstan analyse`, `docker compose --profile e2e run --rm playwright npx playwright test <spec>`). Specs and plans live in `docs/superpowers/`. `CLAUDE.md` is `@AGENTS.md`.

- [ ] **Step 7: Verify tooling and commit**

Run: `docker compose exec app vendor/bin/pint --test && docker compose exec app vendor/bin/phpstan analyse`
Expected: both pass.

```bash
git add -A && git commit -m "chore: Laravel 13 skeleton, Docker stack and tooling"
```

---

### Task 2: Owner access and the admin panel

**Files:**
- Create: `app/Providers/Filament/AdminPanelProvider.php`, `app/Console/Commands/CreateOwnerCommand.php`, `app/Actions/User/CreateOwnerAction.php`, `app/Repositories/UserRepository.php`
- Modify: `app/Models/User.php`, `database/migrations/0001_01_01_000000_create_users_table.php` (add `is_owner`), `database/factories/UserFactory.php` (state `owner()`)
- Test: `tests/Feature/Admin/AdminAccessTest.php`, `tests/Feature/Console/CreateOwnerCommandTest.php`

**Interfaces:**
- Produces: panel id `admin` at path `/admin`, brand name "LiveEmeraldCoast", primary color `#13a89e`; `User::canAccessPanel()` true only when `is_owner`; `UserFactory::owner()`; command `lec:owner {email} {--name=}` (asks for the password, hidden, min 12 chars).

- [ ] **Step 1: Write the failing tests**

```php
it('lets the owner into the dashboard', function (): void {
    $this->actingAs(User::factory()->owner()->create())->get('/admin')->assertOk();
});

it('keeps everyone else out', function (): void {
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    auth()->logout();
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('creates the owner from the command', function (): void {
    $this->artisan('lec:owner', ['email' => 'owner@example.com', '--name' => 'Owner'])
        ->expectsQuestion('Password', 'a-long-password-1')
        ->assertSuccessful();
    expect(User::where('email', 'owner@example.com')->first()->is_owner)->toBeTrue();
});

it('promotes an existing user instead of duplicating', function (): void { /* run twice → one row, is_owner true */ });
```

- [ ] **Step 2: Run them to verify they fail**

Run: `docker compose exec app php artisan test --compact --filter='AdminAccess|CreateOwner'`
Expected: FAIL (no panel, no command).

- [ ] **Step 3: Implement the panel, `User::canAccessPanel(Panel $panel): bool`, `CreateOwnerAction::execute(string $email, string $name, string $password): User` (upsert by email, sets `is_owner`) and the command**

- [ ] **Step 4: Run the tests to verify they pass**

Run: same filter. Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat(admin): owner-only dashboard and lec:owner command"
```

---

### Task 3: Site settings

**Files:**
- Create: migration `create_settings_table` (`key` VARCHAR(100) unique, `value` JSON, timestamps), `app/Models/Setting.php`, `database/factories/SettingFactory.php`, `app/Repositories/SettingRepository.php`, `app/Services/Settings/Settings.php`, `app/Actions/Setting/SaveSettingsAction.php`, `app/Filament/Admin/Pages/SiteSettings.php`
- Modify: `config/lec.php` (key `settings` with defaults)
- Test: `tests/Feature/Settings/SettingsTest.php`, `tests/Feature/Admin/SiteSettingsPageTest.php`

**Interfaces:**
- Produces: `Settings::get(string $key): mixed` (stored value, else `config("lec.settings.$key")`), `Settings::all(): array<string, mixed>`; `SaveSettingsAction::execute(array<string, mixed> $values): void` (only known keys; unknown keys throw `InvalidArgumentException`). Values cached per request.
- Keys and defaults: `site.name` "LiveEmeraldCoast", `seo.title_suffix` " | LiveEmeraldCoast", `seo.default_og_media_id` null, `seo.noindex_all` false, `site.default_town_slug` "destin", `site.contact_email` null, `social.facebook|instagram|x|tiktok|youtube|pinterest|linkedin` null (full URLs).

- [ ] **Step 1: Write the failing tests**: a missing key returns the config default; a saved value wins; an unknown key throws; the Settings page saves the social URLs (Livewire `fillForm`/`call('save')`) and rejects `social.instagram = 'not a url'`.
- [ ] **Step 2: Run to verify they fail** — `--filter=Settings`, FAIL.
- [ ] **Step 3: Implement** the model, repository, service, action and Filament page (sections: Site, SEO defaults with a `MediaPicker` for the default share image once Task 4 exists — for now a nullable numeric field, replaced in Task 4, Social profiles).
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(settings): site settings with config defaults"`

---

### Task 4: Media library

**Files:**
- Create: migration `create_media_table`: `uuid`, `path` (original WebP), `variants` JSON (`{width: path}`), `width`, `height`, `alt` VARCHAR(200) nullable, `source` VARCHAR(32), `license` VARCHAR(100) nullable, `credit` VARCHAR(200) nullable, `credit_url` VARCHAR(255) nullable, timestamps
- Create: `app/Enums/MediaSource.php` (`OwnerUpload`, `Provider`, `Wikimedia`, `Stock`, `Member`), `app/Models/Media.php`, `database/factories/MediaFactory.php`, `app/Repositories/MediaRepository.php`
- Port: `app/Services/Media/WebpImageConverter.php`, `JpegOrientation.php`, `ImageVariants.php`, `MediaUploader.php` from PrettyLeads (no brand directory, no SVG, no job: variants are written synchronously)
- Create: `app/Filament/Forms/MediaPicker.php`, `app/Filament/Admin/Resources/Media/MediaResource.php` (list with thumbnail, edit alt/credit/license/credit URL, upload)
- Create: `resources/views/components/site/picture.blade.php`
- Modify: `app/Filament/Admin/Pages/SiteSettings.php` (default share image uses `MediaPicker`)
- Test: `tests/Feature/Media/MediaUploaderTest.php`, `tests/Feature/Media/PictureComponentTest.php`, `tests/Feature/Admin/MediaResourceTest.php`; fixtures `tests/Fixtures/images/{landscape.jpg, rotated-exif-6.jpg, photo.heic, transparent.png}`

**Interfaces:**
- Produces: `MediaUploader::store(string $content, MediaSource $source, ?string $alt = null, ?string $credit = null, ?string $license = null, ?string $creditUrl = null, string $field = 'image'): Media` — max 12 MB, JPEG/PNG/WebP by content, EXIF stripped, upright, longest side 2400, stored on the `public` disk at `media/{Y}/{m}/{uuid}.webp`, variants at widths `[480, 960, 1600]` (only widths smaller than the original). Throws `ValidationException` under `$field` with `MediaUploader::TYPE_MESSAGE` = "The image must be a JPG, PNG or WebP file." or "The image may not be larger than 12 MB.".
- Produces: `Media::url(?int $width = null): string`, `Media::srcset(): string`, `Media::requiresCredit(): bool` (true when `credit` is set and `source` ≠ `OwnerUpload`).
- Produces: `<x-site.picture :media="$media" sizes="100vw" :eager="false" class="…" />` → `<img>` with `src`, `srcset`, `sizes`, `width`, `height`, `alt`, `loading="lazy"` (or `eager` + `fetchpriority="high"`), followed by a `<small>` credit line (linked when `credit_url`) when `requiresCredit()`.
- Produces: `MediaPicker::make(string $name)` Filament field: uploads through `MediaUploader` (source `OwnerUpload`) and stores the `media.id`; shows the current image.

- [ ] **Step 1: Write the failing tests**

```php
it('stores a JPEG as upright WebP with variants', function (): void {
    Storage::fake('public');
    $media = app(MediaUploader::class)->store(file_get_contents(fixture('images/rotated-exif-6.jpg')), MediaSource::OwnerUpload);
    expect($media->width)->toBeLessThan($media->height)            // the fixture is landscape pixels rotated by EXIF 6
        ->and(Storage::disk('public')->exists($media->path))->toBeTrue()
        ->and(array_keys($media->variants))->each->toBeIn([480, 960, 1600]);
});

it('refuses HEIC with the type message', function (): void {
    app(MediaUploader::class)->store(file_get_contents(fixture('images/photo.heic')), MediaSource::OwnerUpload);
})->throws(ValidationException::class, 'The image must be a JPG, PNG or WebP file.');

it('refuses files over 12 MB', function (): void { /* str_repeat('a', 12 * 1024 * 1024 + 1) → 'The image may not be larger than 12 MB.' */ });

it('renders srcset and the credit line for credited non-owner media', function (): void {
    $media = Media::factory()->create(['source' => MediaSource::Wikimedia, 'credit' => 'Jane Doe', 'license' => 'CC BY-SA 4.0', 'credit_url' => 'https://commons.wikimedia.org/x']);
    $html = Blade::render('<x-site.picture :media="$m" sizes="100vw" />', ['m' => $media]);
    expect($html)->toContain('srcset=')->toContain('Jane Doe')->toContain('CC BY-SA 4.0');
});
```

Add a `fixture(string $path): string` helper in `tests/Pest.php`.

- [ ] **Step 2: Run to verify they fail** — `--filter='MediaUploader|PictureComponent|MediaResource'`, FAIL.
- [ ] **Step 3: Implement** the port, model, repository, component, picker and resource.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(media): WebP media library with credits and picture component"`

---

### Task 5: Areas and towns

**Files:**
- Create: migrations `create_areas_table` (`slug` unique, `name`, `description` TEXT nullable, `position` SMALLINT), `create_towns_table` (`slug` unique, `name`, `county` VARCHAR(32), `latitude`/`longitude` DECIMAL(10,7), `is_visible` bool default true), `create_area_town_table` (`area_id`, `town_id`, both `cascadeOnDelete`, unique pair)
- Create: `app/Enums/County.php` (`Bay`, `Walton`, `Okaloosa`, `SantaRosa`, `Escambia`; `label()` → "Santa Rosa County" etc.), `app/Models/{Area,Town}.php`, factories, `app/Repositories/{AreaRepository,TownRepository}.php`, `app/Support/Distance.php`, `config/lec/areas.php`, `database/seeders/AreaSeeder.php` (called from `DatabaseSeeder`)
- Create: `app/Filament/Admin/Resources/Areas/AreaResource.php` (name, slug, description, position, towns multi-select), `app/Filament/Admin/Resources/Towns/TownResource.php` (name, slug, county, lat/lng, visible, areas multi-select)
- Create: `app/Actions/Area/SaveAreaAction.php`, `app/Actions/Town/SaveTownAction.php`
- Test: `tests/Feature/Areas/AreaSeederTest.php`, `tests/Feature/Areas/TownRepositoryTest.php`, `tests/Unit/DistanceTest.php`, `tests/Feature/Admin/AreaAndTownResourcesTest.php`

**Interfaces:**
- Produces: `AreaRepository::ordered(): Collection<int, Area>` (by `position`, towns eager-loaded, visible only); `AreaRepository::findBySlug(string $slug): ?Area`; `TownRepository::findVisibleBySlug(string $slug): ?Town`; `TownRepository::nearest(float $latitude, float $longitude): ?Town` (visible only, `ST_Distance_Sphere`); `Town::areas()`, `Area::towns()` (`belongsToMany`); `Distance::miles(float $lat1, float $lng1, float $lat2, float $lng2): float` (haversine, Earth radius 3958.8 mi).
- Seeder contract: creates missing areas, towns and memberships by slug; never changes a name, coordinate, visibility or membership that already exists (owner edits win).

**Seed data** (`config/lec/areas.php`; coordinates are approximate town centers, editable in the dashboard). Areas in order:

| Area slug | Name | Towns (slugs) |
|---|---|---|
| `panama-city` | Panama City | panama-city, panama-city-beach, lynn-haven, callaway, laguna-beach, mexico-beach, inlet-beach, rosemary-beach |
| `santa-rosa-beach` | Santa Rosa Beach | santa-rosa-beach, dune-allen-beach, blue-mountain-beach, grayton-beach, watercolor, seaside, seagrove-beach, alys-beach, rosemary-beach, inlet-beach, freeport, miramar-beach |
| `destin` | Miramar Beach / Destin | destin, miramar-beach, sandestin, niceville, okaloosa-island |
| `fort-walton-beach` | Fort Walton Beach | fort-walton-beach, okaloosa-island, mary-esther, shalimar, niceville, valparaiso |
| `navarre` | Navarre | navarre, navarre-beach, holley, gulf-breeze |
| `pensacola` | Pensacola | pensacola, pensacola-beach, gulf-breeze, perdido-key, milton, pace |

| Town | County | Lat, Lng | Town | County | Lat, Lng |
|---|---|---|---|---|---|
| Panama City | Bay | 30.1588, -85.6602 | Sandestin | Walton | 30.3880, -86.3330 |
| Panama City Beach | Bay | 30.1766, -85.8055 | Destin | Okaloosa | 30.3935, -86.4958 |
| Lynn Haven | Bay | 30.2455, -85.6483 | Okaloosa Island | Okaloosa | 30.3960, -86.6000 |
| Callaway | Bay | 30.1527, -85.5699 | Fort Walton Beach | Okaloosa | 30.4058, -86.6188 |
| Laguna Beach | Bay | 30.2394, -85.9241 | Mary Esther | Okaloosa | 30.4099, -86.6652 |
| Mexico Beach | Bay | 29.9480, -85.4199 | Shalimar | Okaloosa | 30.4452, -86.5785 |
| Inlet Beach | Walton | 30.2766, -86.0006 | Niceville | Okaloosa | 30.5169, -86.4822 |
| Rosemary Beach | Walton | 30.2794, -86.0155 | Valparaiso | Okaloosa | 30.5085, -86.5027 |
| Alys Beach | Walton | 30.2847, -86.0386 | Navarre | Santa Rosa | 30.4016, -86.8636 |
| Seagrove Beach | Walton | 30.3171, -86.1213 | Navarre Beach | Santa Rosa | 30.3790, -86.8820 |
| Seaside | Walton | 30.3210, -86.1406 | Holley | Santa Rosa | 30.4460, -86.9070 |
| WaterColor | Walton | 30.3249, -86.1530 | Gulf Breeze | Santa Rosa | 30.3571, -87.1639 |
| Grayton Beach | Walton | 30.3302, -86.1636 | Milton | Santa Rosa | 30.6324, -87.0397 |
| Blue Mountain Beach | Walton | 30.3466, -86.2010 | Pace | Santa Rosa | 30.5994, -87.1611 |
| Dune Allen Beach | Walton | 30.3686, -86.2595 | Pensacola | Escambia | 30.4213, -87.2169 |
| Santa Rosa Beach | Walton | 30.3960, -86.2288 | Pensacola Beach | Escambia | 30.3335, -87.1428 |
| Freeport | Walton | 30.4983, -86.1360 | Perdido Key | Escambia | 30.2930, -87.4705 |
| Miramar Beach | Walton | 30.3744, -86.3586 | | | |

- [ ] **Step 1: Write the failing tests**

```php
it('seeds six areas and 35 towns with overlaps', function (): void {
    $this->seed(AreaSeeder::class);
    expect(Area::count())->toBe(6)->and(Town::count())->toBe(35)
        ->and(Town::where('slug', 'gulf-breeze')->first()->areas->pluck('slug')->sort()->values()->all())->toBe(['navarre', 'pensacola']);
});

it('is idempotent and keeps owner edits', function (): void {
    $this->seed(AreaSeeder::class);
    Town::where('slug', 'destin')->update(['name' => 'Destin Harbor']);
    $this->seed(AreaSeeder::class);
    expect(Town::count())->toBe(35)->and(Town::where('slug', 'destin')->value('name'))->toBe('Destin Harbor');
});

it('finds the nearest visible town', function (): void {
    $this->seed(AreaSeeder::class);
    expect(app(TownRepository::class)->nearest(30.3940, -86.4950)->slug)->toBe('destin');
});

it('measures miles', function (): void {
    expect(round(Distance::miles(30.3935, -86.4958, 30.4213, -87.2169)))->toBe(43.0);  // Destin → Pensacola
});
```

Plus a resource test: the owner renames a town and changes its areas through `SaveTownAction`; a hidden town is absent from `AreaRepository::ordered()`.

- [ ] **Step 2: Run to verify they fail** — `--filter='AreaSeeder|TownRepository|Distance|AreaAndTown'`, FAIL.
- [ ] **Step 3: Implement** migrations, models, repositories, seeder, actions, resources and `Distance`.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(areas): six areas and 35 towns with overlaps"`

---

### Task 6: Site layout, look, navigation and town picker

**Files:**
- Create: `resources/css/site.css` (Tailwind 4 `@theme` with the palette and `--font-sans` system stack), `resources/js/site.js` (Alpine), `vite.config.js` (inputs `resources/css/site.css`, `resources/js/site.js`)
- Create: `resources/views/site/layouts/app.blade.php` (slots: `head`, `hero`, default; renders `x-site.head` from Task 8 once it exists — for now `<title>{{ $title }}</title>`), `resources/views/site/partials/header.blade.php` (variant `over-hero`: transparent over the hero, white text; variant `solid`: white bar, navy text), `resources/views/site/partials/footer.blade.php` (areas with their towns as links, social links from settings, "© {year} LiveEmeraldCoast"), `resources/views/site/partials/bottom-tabs.blade.php` (mobile only, `md:hidden`), `resources/views/components/site/town-picker.blade.php`, `resources/views/components/site/conditions-strip.blade.php`
- Create: `app/Contracts/ConditionsProvider.php`, `app/Data/ConditionsSnapshot.php`, `app/Data/ConditionsItem.php`, `app/Services/Conditions/NullConditionsProvider.php`
- Create: `app/Services/Location/CurrentTown.php`, `app/Http/Controllers/Site/ChooseTownController.php`, `app/Services/Navigation/SiteNavigation.php`, `app/Data/NavItem.php`, `config/lec/navigation.php`, `routes/site.php` (loaded from `bootstrap/app.php` with the `web` middleware)
- Test: `tests/Feature/Site/LayoutTest.php`, `tests/Feature/Site/CurrentTownTest.php`, `tests/Feature/Site/SiteNavigationTest.php`

**Interfaces:**
- Produces: `ConditionsProvider::forTown(Town $town): ?ConditionsSnapshot`; `ConditionsSnapshot(string $townName, list<ConditionsItem> $items, CarbonImmutable $updatedAt)`; `ConditionsItem(string $label, string $value, string $tone = 'neutral')` (tone `neutral|good|caution|danger`). Bound to `NullConditionsProvider` (returns null; the strip renders nothing). Plan 1B binds the real provider.
- Produces: `CurrentTown::town(): Town` — cookie `lec_town` (slug) → visible town, else `Settings::get('site.default_town_slug')`, else the first visible town. Request-scoped singleton.
- Produces: route `POST /town` named `town.choose` (field `town`, a slug): unknown or hidden slug → 422-free redirect back without setting the cookie; valid → cookie `lec_town` for 365 days, redirect to the `Referer` when it is on the same host, else `/`.
- Produces: `SiteNavigation::main(): list<NavItem>` and `SiteNavigation::tabs(): list<NavItem>`; `NavItem(string $label, string $url, bool $isCurrent)`. Items come from `config/lec/navigation.php` and are dropped when `! Route::has($item['route'])`; owner pages with `show_in_nav` are appended in Task 9. Config:
  - main: Beaches → `beaches.index`, Events → `events.index`, Eat → `places.eat`, Stay → `places.stay`, Things to do → `activities.index`, Blog → `blog.index`
  - tabs: Today → `home`, Beaches → `beaches.index`, Events → `events.index`, Do → `activities.index`, Saved → `saved.index`
- Look (spec 6.3, mockup v2): hero full width with the header over it; the conditions strip is one row across the bottom of the hero on `bg-navy/55`; sections are edge to edge, separated by spacing and `border-line` rules, no bordered cards; sponsored bands use `bg-band`.

- [ ] **Step 1: Write the failing tests**

```php
it('falls back to the default town for an unknown, hidden or missing cookie', function (string|null $cookie): void {
    $this->seed(AreaSeeder::class);
    Town::where('slug', 'navarre')->update(['is_visible' => false]);
    $request = Request::create('/', cookies: $cookie === null ? [] : ['lec_town' => $cookie]);
    app()->instance('request', $request);
    expect(app(CurrentTown::class)->town()->slug)->toBe('destin');
})->with(['made-up', 'navarre', null]);

it('remembers a chosen town and returns to the same-host page', function (): void {
    $this->seed(AreaSeeder::class);
    $this->from('http://localhost/blog')->post('/town', ['town' => 'pensacola'])
        ->assertRedirect('http://localhost/blog')->assertCookie('lec_town', 'pensacola');
});

it('ignores an off-site referer', function (): void { /* from('https://evil.example/') → redirect '/' */ });

it('shows only navigation items whose route exists', function (): void {
    Route::get('/fake-beaches', fn () => 'x')->name('fake.beaches');
    config()->set('lec.navigation.main', [['label' => 'Beaches', 'route' => 'fake.beaches'], ['label' => 'Events', 'route' => 'missing.route']]);
    expect(collect(app(SiteNavigation::class)->main())->pluck('label')->all())->toBe(['Beaches']);
});

it('renders the layout with header, town picker, footer areas and no conditions strip', function (): void {
    $this->seed(AreaSeeder::class);
    $this->get('/up-layout')  // a test-only route registered in the test with Route::view
        ->assertSee('LiveEmeraldCoast')->assertSee('Destin')->assertSee('Gulf Breeze')->assertDontSee('data-conditions-strip', false);
});
```

- [ ] **Step 2: Run to verify they fail** — `--filter='Layout|CurrentTown|SiteNavigation'`, FAIL.
- [ ] **Step 3: Implement** the contracts, services, controller, views, CSS and JS. The town picker is an Alpine dropdown listing towns grouped by area, posting to `town.choose` (works without JS as a `<select>` + submit button).
- [ ] **Step 4: Run to verify they pass** — PASS. Also `docker compose exec app npm run build` is not available (no Node in the app image): run `docker compose build app` and confirm the Vite build stage succeeds.
- [ ] **Step 5: Commit** — `git commit -m "feat(site): coastal layout, navigation and town picker"`

---

### Task 7: Pages, sections and public rendering

**Files:**
- Create: `app/Support/SeoColumns.php` (`SeoColumns::add(Blueprint $table): void` adds `seo_title` VARCHAR(70), `seo_description` VARCHAR(170), `canonical_url` VARCHAR(255), `og_title` VARCHAR(95), `og_description` VARCHAR(200), all nullable; `noindex` bool default false; `og_image_media_id` FK `media` nullable `nullOnDelete`)
- Create: migration `create_pages_table`: `kind` VARCHAR(32) (`home|custom|intro`), `slug` VARCHAR(140) nullable unique (home = `''`, intro = null), `title` VARCHAR(160), `sections` JSON, `status` VARCHAR(32) default `draft`, `subject_type`/`subject_id` nullable (unique pair), `show_in_nav` bool, `nav_label` VARCHAR(40) nullable, `nav_position` SMALLINT default 0, `sponsored_by` VARCHAR(120) nullable, `published_at` nullable, SEO columns, timestamps
- Create: `app/Enums/{PageKind,PublishStatus}.php`, `app/Models/Page.php`, `database/factories/PageFactory.php`, `app/Repositories/PageRepository.php`
- Port and adapt: `app/Data/SectionDefinition.php`, `app/Services/Content/{SectionRegistry,SectionRenderer,PageSanitizer,HtmlSanitizer,ExternalLinkRel,PagePreviewUrl,SlugGenerator}.php`, `config/purifier.php` (PrettyLeads allow-list)
- Create: `app/Contracts/LiveSection.php`, `app/Services/Content/LiveSectionRegistry.php`, `app/Data/PageContext.php`, `app/Services/Content/LiveSections/TownsInAreaSection.php`
- Create: section views `resources/views/site/sections/{hero,rich_text,image_gallery,faq,cta_band,link_cards,towns_in_area}/{variant}.blade.php`, `resources/views/site/page.blade.php`
- Create: `app/Actions/Page/{SavePageAction,PublishPageAction,UnpublishPageAction,DeletePageAction}.php`, `app/Http/Controllers/Site/PageController.php`, `config/lec.php` key `reserved_slugs`, `database/seeders/HomePageSeeder.php`
- Test: `tests/Feature/Content/SectionRegistryTest.php`, `tests/Feature/Content/PageSanitizerTest.php`, `tests/Feature/Content/SavePageActionTest.php`, `tests/Feature/Site/PageRenderingTest.php`

**Interfaces:**
- Produces: `SectionDefinition(string $type, string $label, list<string> $variants, list<string> $fields, array $sampleData, bool $isLive = false)`; `SectionRegistry::all(): array<string, SectionDefinition>` (static types first, then live ones from `LiveSectionRegistry`), `get(string $type): SectionDefinition`, `has(string $type): bool`, `resolveVariant(string $type, ?string $variant): string` (unknown → first).
- Static section types (type: variants — fields):
  - `hero`: `full_bleed`, `split` — `headline`, `subheadline`, `image_media_id`, `cta_label`, `cta_url`
  - `rich_text`: `default`, `narrow` — `html`, `anchor`
  - `image_gallery`: `grid`, `strip` — `media_ids`, `caption`
  - `faq`: `accordion` — `heading`, `items` (`question`, `answer_html`)
  - `cta_band`: `light`, `dark` — `headline`, `text`, `cta_label`, `cta_url`
  - `link_cards`: `row`, `grid` — `heading`, `items` (`title`, `text`, `url`, `image_media_id`)
- Produces: `LiveSection` contract — `type(): string`, `label(): string`, `variants(): list<string>`, `fields(): list<string>`, `formSchema(): array` (Filament components for its settings), `render(array $data, string $variant, PageContext $context): \Illuminate\Contracts\View\View`. `LiveSectionRegistry::register(LiveSection $section): void`, `all(): array<string, LiveSection>`; registered in `AppServiceProvider::boot()`. Later plans register `beach_conditions`, `events_in_area`, `things_to_do_nearby`, `beach_access_map`, `places_to_eat_nearby`.
- Produces: `PageContext(?Town $town, ?Area $area, bool $isPreview = false)`; `PageContext::forRequest(?Model $subject = null): self` — a `Town` subject → that town and its first area; an `Area` subject → that area; none → `CurrentTown` and its first area.
- First live section `towns_in_area` (variants `list`, `chips`; field `area_id` nullable → the context's area): the area's visible towns, each linking to `towns.show` (Task 10; until then plain text — render links only when `Route::has('towns.show')`), with distance in miles from the context town.
- Produces: `SectionRenderer::render(array $sections, PageContext $context): HtmlString` — skips unknown types (logs a warning), resolves variants, passes `$data`.
- Produces: `PageSanitizer::sanitize(array $sections): array` — keeps only known types and their fields; `html` and `answer_html` through the purifier; `rel="noopener"` (plus `nofollow sponsored` when the page has `sponsored_by`) on links to other hosts; `anchor` must match `/^[a-z][a-z0-9-]{0,39}$/` or is dropped.
- Produces: `SavePageAction::execute(?Page $page, array $data): Page` — validates `slug` (`/^[a-z0-9]+(?:-[a-z0-9]+)*$/`, unique, not in `config('lec.reserved_slugs')`), forces `''` for `home` and `null` for `intro`, sanitizes sections; throws `ValidationException` under `slug` with "This address is used by the site. Choose another." for a reserved slug. `PublishPageAction::execute(Page $page): Page` (status `published`, `published_at` = now if null); `UnpublishPageAction`; `DeletePageAction` refuses `home`.
- `lec.reserved_slugs`: `admin, api, areas, account, advertise, beaches, blog, eat, events, livewire, login, members, newsletter, preview, register, robots.txt, saved, sitemap.xml, stay, storage, things-to-do, town, towns, up`.
- Produces: `PageFactory` states `home()`, `custom(string $slug)`, `intro(Model $subject)`, `draft()`, `published()`, `withRichText(string $html)`.
- Produces: `PageRepository::findPublishedBySlug(string $slug): ?Page`, `home(): ?Page`, `findIntroFor(Model $subject): ?Page`, `navigationPages(): Collection` (published, `show_in_nav`, by `nav_position`).
- Produces: routes `GET /` → `home`; `GET /preview/pages/{page}` → `pages.preview` (signed, `PagePreviewUrl::for(Page $page): string`, 15 minutes, header `X-Robots-Tag: noindex`); `GET /{slug}` → `pages.show`, constrained `[a-z0-9-]+`, registered last in `routes/site.php`.
- `HomePageSeeder`: a published home page titled "Home" with sections `hero` (headline "What's on near you this weekend", subheadline "Panama City → Pensacola · updated every hour") and `towns_in_area`.

- [ ] **Step 1: Write the failing tests**

```php
it('renders every variant of every section type with sample data', function (): void {
    $registry = app(SectionRegistry::class);
    foreach ($registry->all() as $definition) {
        foreach ($definition->variants as $variant) {
            $html = app(SectionRenderer::class)->render([['type' => $definition->type, 'variant' => $variant, 'data' => $definition->sampleData]], new PageContext(null, null));
            expect((string) $html)->not->toBeEmpty();
        }
    }
});

it('falls back to the first variant and skips unknown types', function (): void { /* variant 'nope' renders like 'full_bleed'; type 'nope' renders '' */ });

it('strips scripts, handlers, iframes and styles from rich text', function (): void {
    $clean = app(PageSanitizer::class)->sanitize([['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' =>
        '<p style="color:red" onclick="x()">Hi<script>alert(1)</script><iframe src="https://x.test"></iframe> <a href="https://other.example">x</a></p>']]]);
    expect($clean[0]['data']['html'])->not->toContain('<script')->not->toContain('onclick')->not->toContain('<iframe')
        ->not->toContain('style=')->toContain('rel="noopener"');
});

it('refuses a reserved slug', function (string $slug): void {
    app(SavePageAction::class)->execute(null, ['kind' => 'custom', 'title' => 'X', 'slug' => $slug, 'sections' => []]);
})->with(['blog', 'towns', 'admin', 'sitemap.xml', 'beaches'])->throws(ValidationException::class, 'This address is used by the site. Choose another.');

it('serves published pages and hides drafts unless previewed', function (): void {
    $draft = Page::factory()->custom('our-beaches')->draft()->create();
    $this->get('/our-beaches')->assertNotFound();
    $this->get(PagePreviewUrl::for($draft))->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/preview/pages/'.$draft->id)->assertForbidden();   // unsigned
    app(PublishPageAction::class)->execute($draft);
    $this->get('/our-beaches')->assertOk();
});

it('renders the seeded home page with the towns of the current area', function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    $this->get('/')->assertOk()->assertSee("What's on near you this weekend")->assertSee('Sandestin');
});

it('refuses to delete the home page', function (): void { /* DeletePageAction on home → ValidationException */ });
```

- [ ] **Step 2: Run to verify they fail** — `--filter='SectionRegistry|PageSanitizer|SavePageAction|PageRendering'`, FAIL.
- [ ] **Step 3: Implement** the migration helper, migration, models, registry, renderer, sanitizer, live-section contract and first live section, actions, controller, routes, views and seeder.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(content): page builder sections, live sections and public pages"`

---

### Task 8: SEO head and share previews

**Files:**
- Port and adapt: `app/Data/SeoMeta.php`, `app/Services/Seo/{SeoMetaBuilder,JsonLdBuilder,JsonLdValidator}.php`, `resources/views/components/site/head.blade.php`
- Create: `app/Data/SeoImage.php`, `app/Contracts/HasSeoFields.php` (implemented by `Page`; later `Post`, `PostCategory`), `app/Filament/Forms/SeoFieldset.php`, `resources/views/filament/forms/share-preview.blade.php`
- Modify: `resources/views/site/layouts/app.blade.php` (render `<x-site.head :seo="$seo" />`), `app/Http/Controllers/Site/PageController.php` (pass `$seo`)
- Test: `tests/Feature/Seo/SeoMetaBuilderTest.php`, `tests/Feature/Seo/HeadComponentTest.php`

**Interfaces:**
- Produces: `SeoMeta(string $title, string $description, string $canonical, ?string $robots, string $siteName, string $ogTitle, string $ogDescription, ?SeoImage $ogImage, string $ogType = 'website', ?string $twitterSite = null, list<array<string, mixed>> $jsonLd = [])`, `twitterCard(): string` (`summary_large_image` with an image, else `summary`), `withJsonLd(array $jsonLd): self`. `SeoImage(string $url, int $width, int $height, ?string $alt)`.
- Produces: `SeoMetaBuilder::forPage(Page $page, PageContext $context): SeoMeta` and the shared `SeoMetaBuilder::build(HasSeoFields $subject, string $fallbackTitle, string $fallbackText, ?Media $fallbackImage, string $path, string $ogType = 'website'): SeoMeta`. Defaults (spec 6.4 "sensible defaults"):
  - title = `seo_title` ?: fallback title; `seo.title_suffix` appended unless the title already contains `site.name`; the home page title is `site.name` + " · Beaches, events and things to do from Panama City to Pensacola" when `seo_title` is empty.
  - description = `seo_description` ?: the first 160 characters of the plain text of the page (word boundary, `…`).
  - canonical = `canonical_url` ?: `config('app.url')` + path, no query string, no trailing slash except `/`.
  - robots = `noindex` or `seo.noindex_all` → `"noindex, nofollow"`, else null.
  - ogTitle = `og_title` ?: title without the suffix; ogDescription = `og_description` ?: description.
  - ogImage = `og_image_media_id` ?: the first `hero` section image ?: `seo.default_og_media_id` ?: null; uses the 1600 variant when present.
  - twitterSite = `@handle` derived from the `social.x` URL (`https://x.com/LiveEmeraldCoast` → `@LiveEmeraldCoast`), else null.
- Produces: `JsonLdBuilder::website(): array` (`WebSite` + `publisher` `Organization` with `name`, `url`, `sameAs` = the social URLs set), `breadcrumbs(list<array{name: string, url: string}> $items): array` (`BreadcrumbList`), `blogPosting(Post $post): array` (Task 11). `JsonLdValidator::validateHtml(string $html): list<string>` returns the problems found in every `application/ld+json` block (unparsable JSON, missing `@context`/`@type`, a `BreadcrumbList` item without `position`/`name`/`item`); empty means valid. Home → `website()`; every other page → `breadcrumbs()` (Home › Page).
- Produces: `<x-site.head :seo="$seo" />` writing `<title>`, `meta description`, `link canonical`, `meta robots` (when set), `og:title|description|url|type|site_name|locale=en_US`, `og:image` + `:width` + `:height` + `:alt` (when set), `twitter:card|title|description|image` and `twitter:site` (when set), and one `<script type="application/ld+json">` per JSON-LD block (`JSON_UNESCAPED_SLASHES | JSON_HEX_TAG`).
- Produces: `SeoFieldset::make(): \Filament\Schemas\Components\Section` — fields with live character counters (title 70, description 170, OG title 95, OG description 200), hint texts showing the default used when empty, the share image `MediaPicker`, the hide-from-search toggle, the canonical URL field (url rule), and the share preview view rendering a Facebook-style and an X-style card from the current form state with defaults applied.

- [ ] **Step 1: Write the failing tests**

```php
it('builds defaults from the page when SEO fields are empty', function (): void {
    $page = Page::factory()->custom('navarre-guide')->published()->withRichText('<p>'.str_repeat('Sand and sun. ', 30).'</p>')->create(['title' => 'Navarre guide']);
    $seo = app(SeoMetaBuilder::class)->forPage($page, new PageContext(null, null));
    expect($seo->title)->toBe('Navarre guide | LiveEmeraldCoast')
        ->and(mb_strlen($seo->description))->toBeLessThanOrEqual(161)->and($seo->description)->toEndWith('…')
        ->and($seo->canonical)->toBe(config('app.url').'/navarre-guide')
        ->and($seo->robots)->toBeNull()->and($seo->ogTitle)->toBe('Navarre guide');
});

it('lets owner fields win and honors noindex and noindex_all', function (): void { /* seo_title, og_* set → used; noindex → 'noindex, nofollow'; Settings seo.noindex_all → same on any page */ });

it('writes Open Graph, X card and valid JSON-LD in the head', function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    app(SaveSettingsAction::class)->execute(['social.x' => 'https://x.com/LiveEmeraldCoast']);
    $html = $this->get('/')->getContent();
    expect($html)->toContain('<meta property="og:title"')->toContain('<meta name="twitter:site" content="@LiveEmeraldCoast"')
        ->toContain('"@type":"WebSite"');
    expect(app(JsonLdValidator::class)->validateHtml($html))->toBe([]);
});
```

Plus a Livewire test that the share preview shows the page title when `og_title` is empty.

- [ ] **Step 2: Run to verify they fail** — `--filter='SeoMetaBuilder|HeadComponent'`, FAIL.
- [ ] **Step 3: Implement** the DTOs, builder, JSON-LD builder and validator, head component, fieldset and preview.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(seo): page head, Open Graph, X cards, JSON-LD and share preview"`

---

### Task 9: Page editor in the dashboard

**Files:**
- Port and adapt: `app/Filament/Admin/Resources/Pages/PageResource.php` and `Schemas/{PageForm,SectionBlocks}.php` from PrettyLeads `app/Filament/App/Resources/Pages/…`
- Create: `app/Filament/Admin/Resources/Pages/Pages/{ListPages,CreatePage,EditPage}.php`
- Modify: `app/Services/Navigation/SiteNavigation.php` (append `PageRepository::navigationPages()` after the config items, label `nav_label` ?: `title`)
- Test: `tests/Feature/Admin/PageResourceTest.php`, extend `tests/Feature/Site/SiteNavigationTest.php`

**Interfaces:**
- Consumes: `SectionRegistry`, `LiveSection::formSchema()`, `MediaPicker`, `SeoFieldset`, `SavePageAction`, `PublishPageAction`, `UnpublishPageAction`, `DeletePageAction`, `PagePreviewUrl`.
- Produces: tabs **Content** (title, slug with "Generate from title", sponsored by), **Sections** (Filament `Builder` with one block per `SectionRegistry` type, each with a variant select and its fields; live blocks use their `formSchema()`; blocks collapsible, reorderable, with the variant name in the block label), **SEO** (`SeoFieldset`), **Menu** (show in menu, menu label, position). Header actions: Preview (opens `PagePreviewUrl` in a new tab), Publish / Unpublish, Delete (hidden on home). The list shows title, address, status, last updated, and filters by status. Intro pages are not listed here (they are edited from their town or area, Task 10). All writes go through the Actions.

- [ ] **Step 1: Write the failing tests**: the owner creates a custom page with a `hero` and a `towns_in_area` block and it is stored sanitized; a reserved slug shows the validation message on `data.slug`; Publish makes it reachable at its address; the home page has no Delete action; an intro page does not appear in the list; a published page with `show_in_nav` appears in `SiteNavigation::main()` after the config items.
- [ ] **Step 2: Run to verify they fail** — `--filter='PageResource|SiteNavigation'`, FAIL.
- [ ] **Step 3: Implement** the resource, form, blocks, actions and navigation change.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(admin): page editor with sections, SEO, preview and publish"`

---

### Task 10: Town and area pages

**Files:**
- Create: `app/Services/Content/AutomaticSections.php`, `app/Http/Controllers/Site/{TownPageController,AreaPageController}.php`, `resources/views/site/towns/show.blade.php`, `resources/views/site/areas/{index,show}.blade.php`
- Create: `app/Actions/Page/OpenIntroPageAction.php`
- Modify: `app/Filament/Admin/Resources/Towns/TownResource.php` and `Areas/AreaResource.php` (header action "Edit page content" → `OpenIntroPageAction` then the intro page's edit screen, which hides the slug and menu fields), `app/Services/Seo/SeoMetaBuilder.php` (`forTown`, `forArea`), `routes/site.php`
- Test: `tests/Feature/Site/TownPageTest.php`, `tests/Feature/Site/AreaPageTest.php`, `tests/Feature/Admin/IntroPageTest.php`

**Interfaces:**
- Produces: `AutomaticSections::forTown(Town $town): list<array{type: string, variant: string, data: array}>` and `forArea(Area $area): list<…>`; `AutomaticSections::appendForTown(string $type, string $variant, array $data = [], int $position = 100): void` (and `appendForArea`) so later plans add conditions, events, beaches and places. Defaults now: town → `towns_in_area` (`chips`); area → `towns_in_area` (`list`).
- Produces: routes `GET /towns/{slug}` → `towns.show`, `GET /areas` → `areas.index`, `GET /areas/{slug}` → `areas.show`; hidden or unknown → 404.
- Page composition: automatic hero (town name; "Part of: Navarre · Pensacola" linking to the areas; `full_bleed`) — replaced by the intro page's first section when that section is a `hero`; then the intro page's other sections when the intro page is **published**; then the automatic sections. `PageContext` = the town (or area).
- Produces: `OpenIntroPageAction::execute(Model $subject): Page` — finds or creates a draft intro page for the town or area (`kind` `intro`, title = subject name, empty sections).
- SEO: `SeoMetaBuilder::forTown(Town $town, ?Page $intro): SeoMeta` uses the intro page's SEO fields when it exists (published or not), fallback title "Things to do in {Town}, Florida", fallback text "Beaches, events, places to eat and things to do in {Town}, on Florida's Emerald Coast."; breadcrumbs Home › {first area} › {Town}. `forArea` likewise with "{Area} area guide".

- [ ] **Step 1: Write the failing tests**: `/towns/gulf-breeze` shows "Part of: Navarre · Pensacola" and the towns of its first area; a hidden town is 404; a published intro page's hero replaces the automatic hero and its rich text appears above the automatic sections; a draft intro page changes nothing publicly but its SEO title is used; `appendForTown('rich_text', 'default', ['html' => '<p>Later plan</p>'])` makes that text appear; `/areas` lists six areas in order.
- [ ] **Step 2: Run to verify they fail** — `--filter='TownPage|AreaPage|IntroPage'`, FAIL.
- [ ] **Step 3: Implement** the service, controllers, views, action, admin actions and SEO methods. In `towns_in_area`, links now resolve (`towns.show` exists).
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(site): town and area pages with owner intro content"`

---

### Task 11: Blog

**Files:**
- Create: migrations `create_post_categories_table` (`slug` unique, `name`, `description` nullable, SEO columns), `create_posts_table` (`slug` unique, `title` VARCHAR(160), `excerpt` VARCHAR(300) nullable, `cover_media_id` FK media nullable `nullOnDelete`, `body_html` LONGTEXT, `post_category_id` FK nullable `nullOnDelete`, `status`, `published_at` nullable, `sponsored_by` nullable, SEO columns, timestamps)
- Create: `app/Models/{Post,PostCategory}.php`, factories, `app/Repositories/{PostRepository,PostCategoryRepository}.php`, `app/Actions/Post/{SavePostAction,PublishPostAction,UnpublishPostAction}.php`, `app/Actions/PostCategory/SavePostCategoryAction.php`
- Create: `app/Filament/Admin/Resources/Posts/PostResource.php`, `app/Filament/Admin/Resources/PostCategories/PostCategoryResource.php`
- Create: `app/Http/Controllers/Site/BlogController.php`, `resources/views/site/blog/{index,category,show}.blade.php`
- Modify: `app/Services/Seo/{SeoMetaBuilder,JsonLdBuilder}.php` (`forPost`, `forCategory`, `forBlogIndex`, `blogPosting`), `routes/site.php`
- Test: `tests/Feature/Blog/BlogPagesTest.php`, `tests/Feature/Blog/SavePostActionTest.php`, `tests/Feature/Admin/PostResourceTest.php`

**Interfaces:**
- Produces: `PostFactory` states `draft()`, `published()` (`published_at` = now − 1 hour), `inCategory(PostCategory $category)`, `sponsored(string $name)`.
- Produces: `PostRepository::publishedPaginated(?PostCategory $category, int $perPage = 12): LengthAwarePaginator` and `findPublishedBySlug(string $slug): ?Post` — "published" means `status = published` **and** `published_at <= now()`; `PostRepository::latestPublished(int $limit): Collection`.
- Produces: routes `GET /blog` → `blog.index`, `GET /blog/category/{slug}` → `blog.category`, `GET /blog/{slug}` → `blog.show`. The post page shows a "Sponsored by {name}" label when `sponsored_by` is set, and its outbound links get `rel="noopener nofollow sponsored"` (through `PageSanitizer`'s link rule, reused by `SavePostAction` for `body_html`).
- SEO: post → `ogType` `article`, JSON-LD `BlogPosting` (`headline`, `datePublished`, `dateModified`, `image`, `author`/`publisher` = Organization `site.name`) + breadcrumbs Home › Blog › Category › Post.
- Editor: title, slug, category, cover (`MediaPicker`), excerpt, body (Filament `RichEditor`, sanitized on save), sponsored by, publish date (future = scheduled), `SeoFieldset`; actions Preview (signed, as pages), Publish/Unpublish.

- [ ] **Step 1: Write the failing tests**

```php
it('hides drafts and future-dated posts everywhere', function (): void {
    $future = Post::factory()->published()->create(['slug' => 'soon', 'published_at' => now()->addDay()]);
    $draft = Post::factory()->draft()->create(['slug' => 'draft-post']);
    $this->get('/blog/soon')->assertNotFound();
    $this->get('/blog/draft-post')->assertNotFound();
    $this->get('/blog')->assertDontSee($future->title)->assertDontSee($draft->title);
    $this->travelTo(now()->addDays(2));
    $this->get('/blog/soon')->assertOk();
});

it('labels sponsored posts and marks their links', function (): void { /* sponsored_by 'Destin Charters' → 'Sponsored by Destin Charters', link rel contains 'sponsored' */ });

it('writes BlogPosting JSON-LD and og:type article', function (): void { /* validator returns [] */ });
```

Plus resource tests (create, schedule, category filter) and the navigation check: `Blog` now appears in `SiteNavigation::main()`.

- [ ] **Step 2: Run to verify they fail** — `--filter='BlogPages|SavePostAction|PostResource'`, FAIL.
- [ ] **Step 3: Implement** migrations, models, repositories, actions, resources, controller, views and SEO additions.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(blog): posts, categories, scheduling and sponsored labels"`

---

### Task 12: Sitemap, robots, redirects and canonical host

**Files:**
- Create: `app/Contracts/SitemapSource.php`, `app/Data/SitemapEntry.php`, `app/Services/Seo/Sitemap/{PageSitemapSource,PostSitemapSource,CategorySitemapSource,TownSitemapSource,AreaSitemapSource}.php`
- Port and adapt: `app/Services/Seo/{SitemapBuilder,RobotsBuilder,RedirectResolver}.php`, `resources/views/site/seo/sitemap.blade.php`, migration `create_redirects_table` (`from_path` VARCHAR(255) unique, `to_url` VARCHAR(500), `status_code` SMALLINT 301|302, `hits` INT default 0, `last_hit_at` nullable, timestamps), `app/Models/Redirect.php`, factory, `app/Repositories/RedirectRepository.php`, `app/Actions/Redirect/SaveRedirectAction.php`, `app/Filament/Admin/Resources/Redirects/RedirectResource.php`
- Create: `app/Http/Middleware/CanonicalHost.php`, `app/Http/Controllers/Site/SeoFilesController.php`, `app/Listeners/FlushSitemapCache.php`, `app/Events/SiteContentChanged.php`
- Modify: `bootstrap/app.php` (404 rendering consults `RedirectResolver` for GET requests; `CanonicalHost` on site routes), every Publish/Unpublish/Save/Delete Action of pages, posts, categories, towns and areas (dispatch `SiteContentChanged`)
- Test: `tests/Feature/Seo/SitemapTest.php`, `tests/Feature/Seo/RobotsTest.php`, `tests/Feature/Seo/RedirectTest.php`, `tests/Feature/Seo/CanonicalHostTest.php`

**Interfaces:**
- Produces: `SitemapSource::entries(): iterable<SitemapEntry>`; `SitemapEntry(string $url, ?CarbonInterface $lastModified)`; sources are tagged `lec.sitemap_sources` in `AppServiceProvider` (later plans tag beaches, events, places, activities). `/sitemap.xml` cached 60 minutes, flushed on `SiteContentChanged`.
- Sitemap rules: the home page, published indexable custom pages, published posts with `published_at <= now()`, categories with at least one such post, visible towns and areas (unless their intro page has `noindex`). Nothing when `seo.noindex_all`.
- Produces: `/robots.txt`: `User-agent: *`, `Disallow: /admin`, `Disallow: /preview`, `Sitemap: {APP_URL}/sitemap.xml`; with `seo.noindex_all` → `Disallow: /` only.
- Produces: `RedirectResolver::resolve(string $path): ?Redirect` — exact match on the lowercased path without trailing slash; increments `hits` and sets `last_hit_at`. Applied only when the request would 404 (live pages always win; my call). `SaveRedirectAction::execute(?Redirect $redirect, array $data): Redirect` refuses: `from_path` not starting with `/`; `from_path` equal to the target path; a target that is itself another redirect's `from_path` (chain) or whose redirect points back (loop) — messages "A redirect can't point to itself.", "That address already redirects somewhere else. Point to the final address instead.".
- Produces: `CanonicalHost` — a request to `www.` + the host of `APP_URL` gets a 301 to the same path on the `APP_URL` host; a path with a trailing slash (other than `/`) gets a 301 without it. Other hosts pass untouched (local and Playwright).

- [ ] **Step 1: Write the failing tests**: the sitemap lists home, a published page, a visible town and a published post, and omits a draft page, a future post, a hidden town and a `noindex` page; publishing a page flushes the cached sitemap; `noindex_all` empties it and switches robots to `Disallow: /`; `/old-page` → 301 to `/new-page` and `hits` = 1; a redirect whose `from_path` is a live page's address does not fire; self-redirect and chain are refused with their messages; `http://www.liveemeraldcoast.test/blog/` (with `APP_URL=http://liveemeraldcoast.test`) → 301 `http://liveemeraldcoast.test/blog`.
- [ ] **Step 2: Run to verify they fail** — `--filter='Sitemap|Robots|Redirect|CanonicalHost'`, FAIL.
- [ ] **Step 3: Implement** the contract, sources, builders, resolver, middleware, controller, event, listener, resource and the Action changes.
- [ ] **Step 4: Run to verify they pass** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(seo): sitemap, robots, redirects and canonical host"`

---

### Task 13: Browser suite and phase gate

**Files:**
- Create: `app/Console/Commands/BrowserSeedCommand.php` (`lec:browser:seed`: areas, owner `owner@e2e.test` / `e2e-password-123`, home page with one block of every section type and variant, a published custom page `/e2e-page`, a published post, a published intro page for Destin; local media from `tests/Fixtures/images`; refuses to run when `app()->isProduction()`)
- Create: `tests/Browser/{layout,pages,seo,blog,admin}.spec.ts`, `tests/Browser/support/axe.ts`
- Test: `tests/Feature/Console/BrowserSeedCommandTest.php`

**Interfaces:**
- Consumes: everything above.

- [ ] **Step 1: Write the seed command test** (idempotent; refuses in production) and run it to fail, then implement the command and run it to pass.
- [ ] **Step 2: Write the Playwright specs** (both projects, 390 and 1366 px; `getByRole`/`getByLabel` locators; every spec runs axe and expects no `serious` or `critical` violations):
  - `layout`: header over the hero, footer lists the six areas, the town picker switches to Pensacola and the choice survives a reload; at 390 px the bottom tabs are visible and the main menu collapses; at 1366 px the tabs are hidden.
  - `pages`: the home page shows every section type with no console errors; `/e2e-page` renders; `/does-not-exist` shows the 404 page.
  - `seo`: the home page's HTML has title, description, canonical, `og:*`, `twitter:card` and JSON-LD that parses; `/sitemap.xml` and `/robots.txt` answer.
  - `blog`: the list shows the seeded post and its page renders with its cover image.
  - `admin`: the owner logs in, edits the custom page's title, publishes, and sees the new title on the site.
- [ ] **Step 3: Run the browser suite**

Run: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test`
Expected: all specs pass in both projects.

- [ ] **Step 4: Run the full gate**

Run: `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95 && docker compose exec app vendor/bin/phpstan analyse && docker compose exec app vendor/bin/pint --test`
Expected: all green, coverage ≥ 95%. Close gaps with tests, never exclusions.

- [ ] **Step 5: Manual check, written down**

Create `docs/manual-testing/2026-12-phase1a.md` with: log into `/admin` as the owner, build a "Navarre Beach" page with a hero, rich text and `towns_in_area`, check the share preview, publish, open it at 390 px in a real browser. Each step ends with the expected result marked ✅.

- [ ] **Step 6: Commit**

```bash
git add -A && git commit -m "test: browser suite, seed command and Phase 1A gate"
```
