# LiveEmeraldCoast (Laravel 13 + Filament 5 + Docker)

## Goal

LiveEmeraldCoast.com is a guide to Florida's Emerald Coast, Panama City to Pensacola: beaches and conditions, events, places to eat and stay, and things to do, in one place on the web and in a phone app. It is a business of its own, paid for by advertising, affiliate commissions and featured listings, and later a real estate section brings traffic to the owner's agency without the site being a real estate site.

The design is `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md`; plans live in `docs/superpowers/plans/`.

## Global constraints

- Stack: PHP 8.4, Laravel 13, Filament 5, Blade + Tailwind CSS 4 (Vite) + Alpine, Livewire where interactive, MySQL 8.4, `database` queue/cache/sessions, Docker Compose (custom, not Sail), Caddy for TLS. The host has no PHP: every PHP command runs in the container (`docker compose exec app …`).
- External calls go through `Illuminate\Http\Client`, no vendor SDKs. The test suite never touches the network (`Http::preventStrayRequests()` in `Tests\TestCase`).
- Images: GD (`WebpImageConverter`), not `intervention/image`. HTML: `mews/purifier`.
- One site, no multi-tenancy: there is no brand/tenant model.
- PHP: `declare(strict_types=1)`, typed everything, constructor promotion, braces always, PHPDoc over inline comments, `final` classes.
- Data: `id` BIGINT auto-increment; UTC storage; display timezone `America/Chicago`; enum columns `VARCHAR(32)` cast to backed enums; lat/lng `DECIMAL(10,7)`; foreign keys `RESTRICT` unless stated.
- Language: everything in the product is US English. Docs and plans in English.
- Naming: config `config/lec.php` and `config/lec/*.php`; commands `lec:*`; env prefix `LEC_`; containers `lec_*`; databases `liveemeraldcoast` and `liveemeraldcoast_test`.
- Look: palette `navy #0c2d3a`, `teal #13a89e`, `seafoam #3cc3b5`, `foam #a8ece3`, `deep #0a6f73`, `deeper #0c4f5c`, `band #eef7f6`, `muted #6b8790`, `line #e6efef`, `muted-text #557079`. Text passes WCAG AA: body-size teal text uses `deep`, muted text uses `muted-text`. System font stack, no external fonts.
- Every page has SEO fields (title, description, canonical, hide from search, share image, Open Graph and X card title/description) with generated defaults.
- Sponsored content is always labeled; affiliate and sponsored links carry `rel="nofollow sponsored"`.

## Docker environment

| Service | Role | Host port |
|---|---|---|
| `app` | PHP-FPM | — |
| `webserver` | nginx → `app:9000` | `127.0.0.1:8110` (`APP_PORT`) |
| `mysql` | MySQL 8.4 (`liveemeraldcoast`; `liveemeraldcoast_test` with its own user, no access to the dev database) | `127.0.0.1:3320` (`FORWARD_DB_PORT`) |
| `scheduler` | `php artisan schedule:work` | — |
| `worker` | `queue:work database --queue=default` | — |
| `playwright` (profile `e2e`, dev only) | `npx playwright test` against `webserver` | — |

- Ports are published on `127.0.0.1` only. PrettyLeads uses 8101, 8102 and 3317.
- A second checkout (a git worktree, for a plan run in parallel) runs its own stack. Its `.env` sets `LEC_STACK` (container prefix, e.g. `lec1e`), `APP_PORT` and `FORWARD_DB_PORT` (e.g. 8111 and 3321), and `APP_URL` to match. Its database lives in its own `docker/mysql/dbdata`.
- Workers and the scheduler load code once: after changing PHP code a job or command runs, `docker compose restart worker scheduler` (run `php artisan migrate` first).
- MySQL data lives in `docker/mysql/dbdata` (git-ignored); `docker/mysql/init/` runs only on an empty data dir and grants the test user the per-process databases of `--parallel` (`liveemeraldcoast_test_test_<n>`).
- The app image has no Node: the Vite build runs in the image's first stage (`docker compose build app`). The dev site reads `public/build` from the checkout: after a CSS/JS change run `docker compose --profile e2e run --rm playwright npm run build`. Pest renders pages without Vite (`withoutVite()` in `Tests\TestCase`).

## Test suite (mandatory)

1. **Pest** — `tests/Unit` for isolated rules, `tests/Feature` for everything that touches the framework (Actions, commands, public HTTP, Filament/Livewire screens).
2. **Playwright** — `tests/Browser/*.spec.ts`: every public page and flow in Chromium at 390 and 1366 px, seeded by `lec:browser:seed`, with `@axe-core/playwright` (no serious/critical violations).
3. **Coverage** — `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95` must pass when a plan closes. Gaps are closed with tests, never with exclusions.
4. **Larastan** — `docker compose exec app vendor/bin/phpstan analyse` (level 6) must pass.
5. **Pint** — `docker compose exec app vendor/bin/pint --dirty` after any PHP change; `vendor/bin/pint --test` must pass.
6. **Lighthouse** — `docker compose --profile e2e run --rm playwright npm run lighthouse` after `lec:browser:seed`: every audited page scores at least 90 for performance and 100 for accessibility, best practices and SEO, as a phone. Run at plan close.

- Tests run against `liveemeraldcoast_test`, never the dev database; `Tests\TestCase` refuses a cached config or any other database.
- Time is controlled with `travelTo`; imports and commands are idempotent (running twice yields the same state).

**Never weaken a test to make it pass.** A failing test means the code is wrong until proven otherwise. Changing an assertion, expected value, fixture or locator; adding `skip`/`todo`; excluding files from coverage; or lowering the coverage floor or the Larastan level requires stating why the test itself was wrong and getting the owner's approval first. Every bug fix starts with a test that reproduces it.

## Architectural flow (non-negotiable)

`Filament Resource/Page | Livewire component | Console Command | Job | Controller → [ Action | Service | Orchestrator ] → Repository → Model`

- **Entry points** (Filament, Livewire, commands, jobs, controllers) are thin: validate, delegate, render. Writes go through an Action, never straight through Eloquent.
- **Action:** single-task classes in subfolders named after their model, exposing only `execute()` (e.g. `app/Actions/Page/SavePageAction.php`).
- **Service:** external clients (one per integration) and cross-cutting services (`Settings`, `SectionRegistry`, `SeoMetaBuilder`, …).
- **Orchestrator:** coordinates several Actions across models in one transaction.
- **Repository:** every database read/write. Models hold schema, casts and relations only.
- Every Model ships with a Factory and, when it has reference data, a Seeder.

## Folder structure

```text
app/
├── Actions/          # Business logic, grouped per Model
├── Console/Commands/ # lec:* commands
├── Contracts/        # Interfaces (ConditionsProvider, LiveSection, SitemapSource, HasSeoFields, …)
├── Data/             # readonly DTOs
├── Enums/            # Backed enums for every VARCHAR status/kind column
├── Events/ Listeners/
├── Filament/         # Admin/ (owner dashboard), Forms/ (MediaPicker, SeoFieldset)
├── Http/             # Middleware, site controllers
├── Jobs/
├── Models/
├── Orchestrators/
├── Repositories/
├── Services/         # Settings, Media, Content, Seo, Location, Navigation, Conditions, external clients
├── Support/          # helpers (Distance, SeoColumns)
└── Providers/
config/lec.php, config/lec/*.php
resources/views/site/ # layouts, partials, sections/<type>/<variant>, pages, towns, areas, blog
routes/site.php       # the public site (catch-all page route registered last)
tests/Feature Unit Browser Fixtures
```

## Commands

- One test: `docker compose exec app php artisan test --compact --filter=…`
- Format: `docker compose exec app vendor/bin/pint --dirty`
- Static analysis: `docker compose exec app vendor/bin/phpstan analyse`
- Browser: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test <spec>`

## Git and deploys

- Never commit secrets (`.env`). Never push, merge or open a pull request unless the owner asks. Deploys are run by the owner only.
- Commit messages end with the `Co-Authored-By` line the session names.
