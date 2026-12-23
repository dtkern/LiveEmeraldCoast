# Phase 1E-a — Own Ads, Newsletter Signup, Legal Pages and Production Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The site earns from day one and can go live:

- **Own ads:** every ad slot shows the owner's own "sponsored cards", rotating daily.
- **Newsletter signup:** visitors sign up for the newsletter with an email confirmation, so subscribers collect before the first issue (Phase 2).
- **Legal pages:** the privacy policy, terms and affiliate disclosure exist as editable pages and are linked from every page.
- **Production:** the production stack (Caddy for TLS, a manual deploy workflow, backups) is ready for the owner to deploy.

**Architecture:**
- **Own ads:**
  - `HouseAd` rows hold the advertiser-style card: photo, headline, a line of text, button label and link. Each also has its slots, its areas and its dates.
  - `HouseAdRepository::pick()` chooses one ad per slot per day.
  - One partial renders the card in every slot. The slots are:
    - a page-builder live section (the home feature);
    - an automatic area section (area sponsor);
    - a line inside the beach conditions section (conditions sponsor).
- **Newsletter:**
  - `Subscriber` rows go through Actions; the confirm and unsubscribe links are signed routes.
  - A signup form sits in a band above the footer on every page, with a full form at `/newsletter`.
- **Legal pages:** ordinary page-builder pages, installed once by an idempotent Action. The footer links them.
- **Production:** ported from PrettyLeads' setup, stripped of its brand model:
  - `compose.prod.yml`;
  - `docker/caddy/Caddyfile`;
  - `docker/deploy/*`;
  - `.github/workflows/deploy.yml` (manual only);
  - `docs/runbook.md`.

**Tech Stack:** PHP 8.4, Laravel 13, Filament 5, MySQL 8.4, Blade, Tailwind CSS 4 (Vite), Alpine, Pest 4, Playwright + `@axe-core/playwright`, Pint, Larastan level 6, Docker Compose, Caddy 2.

**Spec:** `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md`. The sections this plan implements:
- 6.6 "Signup forms collect subscribers from Phase 1, before the first issue goes out." and "Signup needs a confirmation by email."
- 6.7:
  - the slot list: "home page feature, area page sponsor, category sponsor (for example "Fishing trips"), sponsored "Beach conditions" section";
  - the ad format: "sponsored cards … one photo, a headline, a line of text, a link and a button label … Every ad is labeled "Sponsored"";
  - "Unsold slots rotate the owner's own ads; the owner can create as many as they like at no cost."
- 3, the anti-goal "Ads that are not clearly labeled, or affiliate links without disclosure"
- 4, Legal: "FTC rules on labeling sponsored content and disclosing affiliate links"
- 7, Phase 1: "the owner's own ads shown in every ad slot; newsletter signup collecting subscribers"
- 8, "Hosting: its own Docker stack; same VPS or a new one."

Earlier plans, whose Interfaces blocks describe the code this plan extends:
- `docs/superpowers/plans/2026-12-19-phase1a-foundation.md`
- `docs/superpowers/plans/2026-12-21-phase1b-beaches-and-conditions.md`
- `docs/superpowers/plans/2026-12-21-phase1c-events-and-members.md`

**Phase 1E is split in two:**
- **1E-a** (this plan) runs at the same time as plan 1D (places, stays and things to do), on its own branch and its own Docker stack.
- **1E-b** runs after both have merged. It covers:
  - Lighthouse;
  - placing the category sponsor slot on 1D's category pages;
  - the launch checklist.

**Shared with plan 1D (contract):**
- **This plan creates `App\Enums\AdSlot`** with all four cases, including `CategorySponsor`. Only the other three are placed on pages here. 1D places no ad slot; 1E-b places `CategorySponsor`.
- **The legal pages' slugs** are `privacy`, `terms` and `affiliate-disclosure`, served by the existing `pages.show` route. 1D links its booking notes to `route('pages.show', 'affiliate-disclosure')`.
- **Where each plan edits:**
  - This plan owns the footer and the band above it.
  - 1D owns the header menu and the bottom tabs. This plan does not touch them.
- **Migrations:**
  - This plan's migrations are dated `2026_12_23_2xxxxx`, and 1D's `2026_12_23_1xxxxx`.
  - The two touch different tables.
- **Expected small merge conflicts**, resolved when the second plan merges:
  - `app/Providers/AppServiceProvider.php`;
  - `app/Console/Commands/BrowserSeedCommand.php`;
  - `tests/Feature/Content/SectionRegistryTest.php`, plus its registered-section lists;
  - `database/seeders/DatabaseSeeder.php`.

**Running this plan in a second checkout:**
- The work happens in a git worktree at `/Users/dankern/Projects/LiveEmeraldCoast-1e` on branch `phase-1e-a-ads-signup-legal-deploy`.
- Its `.env` sets `LEC_STACK=lec1e`, `APP_PORT=8111`, `FORWARD_DB_PORT=3321` and `APP_URL=http://localhost:8111`.
- Every command in this plan runs from that worktree, so `docker compose …` talks to the `lec1e_*` containers.
- The first time: `docker compose up -d --build`, `docker compose exec app composer install`, `docker compose exec app php artisan key:generate` if the key is empty, `docker compose exec app php artisan migrate --seed`, and `docker compose --profile e2e run --rm playwright npm run build` (the Playwright entrypoint installs the npm packages itself).
- Never touch `/Users/dankern/Projects/LiveEmeraldCoast` or the `lec_*` containers. They belong to plan 1D running at the same time.

## Global Constraints

- Everything in `AGENTS.md` applies:
  - Layering: thin entry points → Action/Service → Repository → Model.
  - Code: `declare(strict_types=1)`, `final` classes, typed everything, PHPDoc over inline comments.
  - Data: `id` BIGINT, UTC storage and `America/Chicago` display, enum columns `VARCHAR(32)` cast to backed enums, FKs `RESTRICT` unless stated.
  - US English, `lec:*` commands, `LEC_` env prefix.
  - The test suite never touches the network.
- "Sponsored content is always labeled; affiliate and sponsored links carry `rel="nofollow sponsored"`." (AGENTS.md)
  - Every card shows the visible word "Sponsored".
  - Its links carry `rel="nofollow sponsored noopener"`, using `SafeLink::rel($url, true)` plus `noopener`.
- Ad copy limits:
  - headline 60 characters;
  - text 140;
  - button label 24;
  - link: http(s) only, through `SafeLink::web`, at most 500 characters.
  - The photo is required and comes from the media library (`MediaPicker`).
- Email addresses are trimmed and lowercased before they are stored or compared. The signup answers the same way whether or not the address is already on file.
- Mail in development goes to the `log` mailer. No new mail package: production uses SMTP (`MAIL_MAILER=smtp`, for example Resend's SMTP host). `MAIL_*` lives only in the server's `.env`.
- Every public page has SEO fields with generated defaults (AGENTS.md). Confirmation and unsubscribe pages are `noindex`.
- Deploys are run by the owner only (AGENTS.md):
  - Never run the deploy workflow, `gh workflow run`, or `docker/deploy/deploy.sh` against a server.
  - Never handle deploy secrets.
  - The deploy scripts never print the `.env` or `docker compose config`.
- Look: the palette and AA rules from `AGENTS.md`.
  - The sponsored band uses `band #eef7f6` with `navy` text.
  - The "Sponsored" label is `muted-text #557079`, uppercase, small and bold.
- Quality gate when the plan closes:
  - `php -d memory_limit=3G artisan test --parallel --coverage --min=95`
  - `phpstan analyse` (level 6)
  - `pint --test`
  - Playwright at 390 and 1366 px with no serious or critical axe violations.
  - Never weaken a test to make it pass.
  - The owner has given standing approval to update tests that only list or count registered items (section lists, automatic-section counts) when a task adds an item on purpose. Every other change to an existing assertion needs the owner's approval.
- Manual checks: the executor does them in a browser against `http://localhost:8111` and records the results. The owner is not asked to do them.
- Commit after every task on the working branch. Messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. After changing PHP that a job runs: `docker compose restart worker scheduler`.

## Review Focus

1. **An ad that should not show stays hidden, and an empty slot leaves no trace.**
   - Expected hidden: an inactive ad, one whose `ends_on` was yesterday (in Chicago time), one that starts tomorrow, and one targeted at other areas.
   - A slot with no ad renders nothing: no "Sponsored" label, no empty band, no heading.
   - Tests in Tasks 1 and 2.
2. **Every card that shows is labeled and carries the sponsored rel.** This holds in all three slots, including the conditions line, with no way for the owner to turn the label off. Test in Task 2.
3. **The signup can't be used to probe or spam an address.**
   - The same thank-you answer comes for a new, pending, confirmed or unsubscribed address.
   - A pending address gets at most one confirmation mail per 10 minutes.
   - The form takes at most 5 posts a minute per IP.
   - A tampered or expired confirm link answers 403.
   - An unsubscribed address that signs up again must confirm again.
   - Tests in Task 3.
4. **Installing the legal pages never overwrites the owner's edits.**
   - A second run changes nothing.
   - A page the owner renamed, edited or unpublished stays as the owner left it.
   - The footer link disappears when its page is unpublished.
   - Tests in Task 4.
5. **The production stack is closed by default.**
   - Only Caddy publishes ports (80 and 443).
   - MySQL publishes none.
   - The production `.env` template has `APP_DEBUG=false` and `APP_ENV=production`.
   - The deploy workflow runs only on `workflow_dispatch` from `main`.
   - Checks in Task 5.

---

### Task 1: Own ads in the dashboard and the daily pick

**Files:**
- Create: migration `2026_12_23_200000_create_house_ads_table`.
- Create: `app/Enums/AdSlot.php`, `app/Models/HouseAd.php`, `database/factories/HouseAdFactory.php`, `app/Repositories/HouseAdRepository.php`.
- Create: `app/Actions/HouseAd/SaveHouseAdAction.php` and `DeleteHouseAdAction.php`.
- Create: `app/Filament/Admin/Resources/HouseAds/HouseAdResource.php` and its `Pages/{ListHouseAds,CreateHouseAd,EditHouseAd}.php`.
- Test: `tests/Feature/Ads/HouseAdPickTest.php`, `tests/Feature/Admin/HouseAdResourceTest.php`.

**Interfaces:**
- Produces: `AdSlot`, a string-backed enum:

  | Case | Value | `label()` |
  |---|---|---|
  | `HomeFeature` | `home_feature` | "Home page feature" |
  | `AreaSponsor` | `area_sponsor` | "Area page sponsor" |
  | `CategorySponsor` | `category_sponsor` | "Category sponsor" |
  | `ConditionsSponsor` | `conditions_sponsor` | "Beach conditions sponsor" |

- Produces: table `house_ads`:
  - `name` VARCHAR(120): the owner's own label, never shown.
  - `headline` VARCHAR(60), `body` VARCHAR(140), `button_label` VARCHAR(24), `url` VARCHAR(500).
  - `media_id` FK `media` RESTRICT.
  - `slots` JSON: a list of `AdSlot` values.
  - `area_ids` JSON, nullable: null or `[]` means every area.
  - `starts_on` DATE nullable, `ends_on` DATE nullable, both Chicago dates and inclusive.
  - `is_active` BOOLEAN default true.
  - Timestamps.
  - Model casts: `slots` → `AsEnumCollection::of(AdSlot::class)`, `area_ids` → `array`, the dates → `immutable_date`. Relation `media(): BelongsTo`.
- Produces: `HouseAdRepository::pick(AdSlot $slot, list<int> $areaIds, CarbonImmutable $day): ?HouseAd`.
  - It takes the ads that are running on `$day` (a Chicago date): `is_active`, `starts_on` null or ≤ day, `ends_on` null or ≥ day, `$slot` in `slots`, and `area_ids` empty or sharing an id with `$areaIds`. An empty `$areaIds` matches only ads for every area.
  - They are ordered by id, and it returns the one at `$day->dayOfYear % count`, with `media` eager-loaded.
  - Also on the repository: `query(): Builder<HouseAd>`, `create(array): HouseAd`, `update(HouseAd, array): HouseAd`, `delete(HouseAd): void`.
- Produces: `SaveHouseAdAction::execute(?HouseAd $ad, array $data): HouseAd` and `DeleteHouseAdAction::execute(HouseAd $ad): void`.
  - Save validates with the limits in Global Constraints: headline required, max 60; body required, max 140; button_label required, max 24; url required and `SafeLink::web`, with "The link must start with http:// or https://."; media_id required; slots required, at least one, each an `AdSlot`; `ends_on` after or equal to `starts_on`.
  - Both dispatch `SiteContentChanged`.
- Produces: the admin `HouseAdResource`:
  - Navigation: label "Own ads", group "Ads", icon `Heroicon::OutlinedMegaphone`.
  - Columns: photo thumbnail, Name, Headline, Slots (badges with labels), Areas ("All areas" when empty), Runs ("Always", "From Jan 5", "Until Feb 1", "Jan 5 – Feb 1"), Active (toggle through the Action).
  - The form is built from the fields above. The area options come from `AreaRepository::ordered()`, and the helper text under Areas reads "Leave empty to show it in every area.".
  - The form shows a live preview of the card. Task 2 renders it from the same partial; until then, a placeholder.

- [ ] **Step 1: Write the failing tests**

```php
it('picks one running ad per slot and rotates it daily', function (): void {
    $day = CarbonImmutable::parse('2027-03-10', 'America/Chicago');   // day of year 69
    [$a, $b] = HouseAd::factory()->count(2)->create(['slots' => [AdSlot::HomeFeature]]);
    HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'is_active' => false]);
    HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'ends_on' => '2027-03-09']);
    HouseAd::factory()->create(['slots' => [AdSlot::HomeFeature], 'starts_on' => '2027-03-11']);
    HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor]]);
    $repo = app(HouseAdRepository::class);

    expect($repo->pick(AdSlot::HomeFeature, [], $day)->id)->toBe($b->id)           // 69 % 2 = 1
        ->and($repo->pick(AdSlot::HomeFeature, [], $day->addDay())->id)->toBe($a->id)
        ->and($repo->pick(AdSlot::ConditionsSponsor, [], $day))->toBeNull();
});

it('shows an area-targeted ad only in its areas', function (): void {
    $this->seed(AreaSeeder::class);
    $destin = Area::where('slug', 'destin')->value('id');
    $navarre = Area::where('slug', 'navarre')->value('id');
    $ad = HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'area_ids' => [$destin]]);
    $day = CarbonImmutable::parse('2027-03-10', 'America/Chicago');

    expect(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [$destin], $day)?->id)->toBe($ad->id)
        ->and(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [$navarre], $day))->toBeNull()
        ->and(app(HouseAdRepository::class)->pick(AdSlot::AreaSponsor, [], $day))->toBeNull();
});

it('refuses a script link and copy over the limits', function (array $overrides, string $field): void {
    $data = ['name' => 'Spring', 'headline' => 'Find your beach home', 'body' => 'Local help from a coast native.',
        'button_label' => 'Learn more', 'url' => 'https://example.test', 'media_id' => Media::factory()->create()->id,
        'slots' => [AdSlot::HomeFeature->value], ...$overrides];
    expect(fn () => app(SaveHouseAdAction::class)->execute(null, $data))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveHouseAdAction::class)->execute(null, $data))->toThrowValidationErrorFor($field);   // add this expectation to tests/Pest.php
})->with([
    [['url' => 'javascript:alert(1)'], 'url'],
    [['headline' => str_repeat('a', 61)], 'headline'],
    [['body' => str_repeat('a', 141)], 'body'],
    [['button_label' => str_repeat('a', 25)], 'button_label'],
    [['slots' => []], 'slots'],
    [['starts_on' => '2027-03-10', 'ends_on' => '2027-03-09'], 'ends_on'],
]);
```

`HouseAdResourceTest`:
- The owner creates an ad through `CreateHouseAd` and sees it listed with "All areas" and "Always".
- The Active toggle turns it off through the Action, and `SiteContentChanged` is dispatched.
- A member gets 403 on `/admin/house-ads`.

Area slugs come from `config/lec/areas.php` (`destin`, `navarre`, `pensacola`, …).

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact --filter='HouseAd'`
Expected: FAIL (`AdSlot`, `HouseAd` not found).

- [ ] **Step 3: Implement** the migration, enum, model, factory, repository, Actions and resource from the Interfaces block. The factory makes a running ad for `HomeFeature` with a fresh `Media`.

- [ ] **Step 4: Run them to pass, then Pint and Larastan**

Run: `docker compose exec app php artisan test --compact --filter='HouseAd' && docker compose exec app vendor/bin/pint --dirty && docker compose exec app vendor/bin/phpstan analyse`
Expected: PASS, no Larastan errors.

- [ ] **Step 5: Commit** — `feat(ads): the owner's own ads and the daily pick per slot`

---

### Task 2: The sponsored card in every slot

**Files:**
- Create: `resources/views/site/partials/sponsored-card.blade.php`.
- Create: `app/Services/Content/LiveSections/SponsoredCardSection.php` and `resources/views/site/sections/sponsored_card/band.blade.php`.
- Modify:
  - the beach conditions section's views, to add the inline variant;
  - `app/Providers/AppServiceProvider.php`, to register the section and the area automatic section;
  - `database/seeders/HomePageSeeder.php`;
  - `app/Filament/Admin/Resources/HouseAds/HouseAdResource.php`, for the preview.
- Test: `tests/Feature/Ads/SponsoredCardTest.php`. Update the section-list and count tests under the standing approval.

**Interfaces:**
- Consumes: `HouseAdRepository::pick()`, `AdSlot` (Task 1), `PageContext`, `LiveSectionRegistry`, `AutomaticSections::appendForArea()`.
- Produces: the partial `site.partials.sponsored-card` with `['ad' => HouseAd, 'variant' => 'band'|'inline']`.
  - **`band`:** a full-width `bg-band` band:
    - the photo through `<x-site.picture>`, 16:9 on mobile and left of the text from `md`;
    - "Sponsored" (uppercase, `muted-text`);
    - the headline as an `h2`, then the body;
    - the button as a link styled as the site's primary button, with `button_label` as its text.
  - **`inline`:** one line: "Sponsored · {headline} — {button_label}". The headline and button are one link, and the photo is a 48 px thumbnail.
  - Every link: `href` is the ad's URL, `rel="nofollow sponsored noopener"`.
- Produces: the live section `sponsored_card`:
  - Label "Sponsored card", variant `band`.
  - Field `slot`: options `home_feature` and `area_sponsor`, default `home_feature`.
  - Render: pick for the slot with the context's area ids. On an area page that is the area; elsewhere, the areas of the context's town, or the visitor's town; with neither, `[]`. The day is today in Chicago.
  - It renders an empty view when nothing is picked.
- Produces:
  - `AutomaticSections::appendForArea('sponsored_card', 'band', ['slot' => 'area_sponsor'], 15)`, near the top of every area page.
  - `HomePageSeeder` adds `sponsored_card` (home feature) after the "This weekend" section on fresh installs. Existing home pages are an owner task, listed in the deferred file.
- Produces: the conditions sponsor. The beach conditions section (every variant) renders, under its heading, the inline card picked for `ConditionsSponsor` with the beach's town's areas. Nothing renders when no ad is picked.

- [ ] **Step 1: Write the failing tests**

```php
it('shows the home feature as a labeled band with a sponsored link', function (): void {
    $ad = HouseAd::factory()->create(['headline' => 'Find your beach home', 'url' => 'https://example.test/home', 'button_label' => 'Learn more']);
    $html = renderLiveSection('sponsored_card', 'band', ['slot' => 'home_feature']);   // tests/Pest.php helper
    expect($html)->toContain('Sponsored')->toContain('Find your beach home')
        ->toMatch('#<a[^>]+href="https://example.test/home"[^>]+rel="nofollow sponsored noopener"#');
});

it('renders nothing when no ad runs in the slot', function (): void {
    expect(trim(renderLiveSection('sponsored_card', 'band', ['slot' => 'home_feature'])))->toBe('');
});

it('puts the area sponsor near the top of the area page', function (): void {
    $this->seed(AreaSeeder::class);
    HouseAd::factory()->create(['slots' => [AdSlot::AreaSponsor], 'headline' => 'Destin area sponsor']);
    $this->get('/areas/destin')->assertOk()->assertSeeInOrder(['Sponsored', 'Destin area sponsor']);
});

it('shows the conditions sponsor inside the beach conditions section', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    HouseAd::factory()->create(['slots' => [AdSlot::ConditionsSponsor], 'headline' => 'Flags brought to you by Gulf Surf']);
    $this->get('/beaches/navarre-beach')->assertOk()
        ->assertSeeInOrder(['Conditions at Navarre Beach', 'Sponsored', 'Flags brought to you by Gulf Surf']);
});
```

Also a dataset over the three slots. In each, an inactive ad leaves the page without the word "Sponsored" in that slot's region. Assert on the slot's container, not the whole page.

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact --filter='SponsoredCard'`
Expected: FAIL (unknown section `sponsored_card`).

- [ ] **Step 3: Implement** the partial, the section, the area automatic section, the conditions line and the seeder from the Interfaces block. The admin preview renders the same partial (`band`) from the form's state.

- [ ] **Step 4: Run the whole suite**

Run: `docker compose exec app php artisan test --parallel --compact`
Expected: PASS. Only the section-list and count tests changed, under the standing approval, and the ledger says so.

- [ ] **Step 5: Commit** — `feat(ads): sponsored cards on the home page, area pages and beach conditions`

---

### Task 3: Newsletter signup with an email confirmation

**Files:**
- Create: migrations `2026_12_23_200100_create_subscribers_table` and `2026_12_23_200101_create_area_subscriber_table`.
- Create: `app/Enums/SubscriberStatus.php`, `app/Models/Subscriber.php`, `database/factories/SubscriberFactory.php`, `app/Repositories/SubscriberRepository.php`.
- Create: `app/Actions/Subscriber/{SubscribeAction,ConfirmSubscriptionAction,UnsubscribeAction}.php`.
- Create: `app/Notifications/ConfirmSubscription.php`.
- Create: `app/Http/Controllers/Site/NewsletterController.php`.
- Create: `resources/views/site/newsletter/{show,confirmed,unsubscribe,unsubscribed}.blade.php` and `resources/views/site/partials/newsletter-band.blade.php`.
- Create: `app/Filament/Admin/Resources/Subscribers/SubscriberResource.php` and `Pages/ListSubscribers.php`.
- Modify: `routes/site.php` (before the catch-all), `resources/views/site/layouts/app.blade.php` (the band above the footer), `app/Services/Seo/SeoMetaBuilder.php` (`forNewsletter()`).
- Test: `tests/Feature/Newsletter/SignupTest.php`, `tests/Feature/Admin/SubscriberResourceTest.php`.

**Interfaces:**
- Produces: `SubscriberStatus` (`pending`, `confirmed`, `unsubscribed`; labels "Waiting for confirmation", "Subscribed", "Unsubscribed").
- Produces: table `subscribers`:
  - `email` VARCHAR(254), unique;
  - `home_area_id` FK `areas` RESTRICT;
  - `status` VARCHAR(32);
  - `confirmed_at`, `unsubscribed_at`, `confirmation_sent_at`: TIMESTAMP nullable;
  - `source` VARCHAR(255) nullable: the path the form was on;
  - timestamps.
  - Pivot `area_subscriber` holds the extra areas: `subscriber_id` FK CASCADE, `area_id` FK RESTRICT, primary on both.
  - Relations: `homeArea()`, `extraAreas()`.
- Produces: `SubscribeAction::execute(string $email, int $homeAreaId, list<int> $extraAreaIds, ?string $source): Subscriber`.
  - It validates the email (`email:rfc`, max 254) and that `home_area_id` exists. The extra areas drop the home area and unknown ids.
  - A new address is created `pending` and sent `ConfirmSubscription`.
  - A `pending` address gets its areas updated, and a new mail only when `confirmation_sent_at` is older than 10 minutes.
  - A `confirmed` address is left unchanged, with no mail (area changes come in Phase 2).
  - An `unsubscribed` address goes back to `pending`, clears `unsubscribed_at` and is sent a confirmation.
- Produces:
  - `ConfirmSubscriptionAction::execute(Subscriber $s): Subscriber`: `confirmed`, `confirmed_at` = now. Running it twice changes nothing.
  - `UnsubscribeAction::execute(Subscriber $s): Subscriber`: `unsubscribed`, `unsubscribed_at` = now.
- Produces: `ConfirmSubscription`, a queued mail notification sent with `Notification::route('mail', $email)`.
  - Subject: "Confirm your LiveEmeraldCoast newsletter".
  - Lines: "Thanks for signing up for the weekly LiveEmeraldCoast newsletter: this weekend's events, beach conditions and new places, every Thursday." and "If you didn't sign up, ignore this email and you won't hear from us."
  - Button: "Yes, sign me up", linking to the signed `newsletter.confirm` URL, valid for 7 days.
- Produces: routes, registered before the catch-all:
  - `GET /newsletter` → `newsletter.show`.
  - `POST /newsletter` → `newsletter.store`, with `throttle:5,1`.
  - `GET /newsletter/confirm/{subscriber}` → `newsletter.confirm`, with the `signed` middleware.
  - `GET /newsletter/unsubscribe/{subscriber}` → `newsletter.unsubscribe`, signed, no expiry. It shows a page with a "Unsubscribe" button.
  - `POST /newsletter/unsubscribe/{subscriber}` → `newsletter.unsubscribe.store`, signed. This one-click POST form is the form Phase 2 links from every issue.
- Produces: the form fields:
  - `email`;
  - `home_area_id` (select, "Your area"; preselected from the visitor's town's first area when there is one);
  - `extra_area_ids[]` (checkboxes, "Also send me", only on `/newsletter`);
  - a honeypot `website` that is hidden from people and assistive tech. A filled honeypot is answered as a success with nothing stored.
- Produces: the answers:
  - Every accepted post redirects back with "Thanks! Check your inbox to confirm your subscription.".
  - The confirm page says "You're on the list." with a link home.
  - The unsubscribe page says "You're unsubscribed." with "Changed your mind? Sign up again." linking `/newsletter`.
  - Confirm and unsubscribe pages are `noindex`.
  - A bad or expired signature answers 403, Laravel's default.
- Produces: the band partial, rendered on every public page above the footer:
  - the heading "The weekend, in your inbox";
  - the line "Events, beach conditions and new places every Thursday.";
  - email, the area select and the button "Sign me up".
- Produces: `SeoMetaBuilder::forNewsletter(): SeoMeta`, with the title "Newsletter" and the description "Get the Emerald Coast's weekend events, beach conditions and new places in your inbox every Thursday.".
- Produces: the admin `SubscriberResource`, list only:
  - Navigation: label "Subscribers", group "Newsletter", icon `Heroicon::OutlinedEnvelope`.
  - Columns: Email, Home area, Extra areas, Status (badge), Signed up (Chicago date), Confirmed.
  - Filters: status, home area.
  - Header widget or description: "{n} confirmed subscribers".

- [ ] **Step 1: Write the failing tests**

```php
it('signs a visitor up as pending and mails a confirmation link', function (): void {
    Notification::fake();
    $this->seed(AreaSeeder::class);
    $area = Area::first();
    $this->post('/newsletter', ['email' => ' Sandy@Example.TEST ', 'home_area_id' => $area->id])
        ->assertRedirect()->assertSessionHas('status', 'Thanks! Check your inbox to confirm your subscription.');
    $subscriber = Subscriber::first();
    expect($subscriber)->email->toBe('sandy@example.test')->status->toBe(SubscriberStatus::Pending);
    Notification::assertSentOnDemand(ConfirmSubscription::class);
});

it('answers the same for a known address and sends no extra mail inside ten minutes', function (SubscriberStatus $status): void { … })
    ->with([SubscriberStatus::Pending, SubscriberStatus::Confirmed]);   // assert the same session message; at most one mail; confirmed: none

it('confirms with a signed link and refuses a tampered one', function (): void {
    $s = Subscriber::factory()->pending()->create();
    $url = URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $s->id]);
    $this->get($url.'x')->assertForbidden();
    $this->get($url)->assertOk()->assertSee("You're on the list.");
    expect($s->fresh()->status)->toBe(SubscriberStatus::Confirmed);
    $this->travel(8)->days();
    $this->get(URL::temporarySignedRoute('newsletter.confirm', now()->subDay(), ['subscriber' => $s->id]))->assertForbidden();
});

it('makes an unsubscribed address confirm again when it signs up again', function (): void { … });   // status pending, mail sent
it('stores nothing when the hidden field is filled', function (): void { … });                    // same success message, 0 subscribers
it('limits the form to five posts a minute', function (): void { … });                              // 6th post → 429
it('drops the home area and unknown ids from the extra areas', function (): void { … });
it('shows the signup band on every public page', function (string $path): void { … })->with(['/', '/events', '/beaches']);
```

`SubscriberResourceTest`: the owner sees the list with its badge labels, and a member gets 403.

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact --filter='Signup|SubscriberResource'`
Expected: FAIL (route `/newsletter` 404, `Subscriber` not found).

- [ ] **Step 3: Implement** everything in the Interfaces block. The controller only validates the honeypot, calls the Action and redirects. Writes go through the Actions and the repository.

- [ ] **Step 4: Run them to pass, then the whole suite, Pint and Larastan**

Run: `docker compose exec app php artisan test --parallel --compact && docker compose exec app vendor/bin/pint --dirty && docker compose exec app vendor/bin/phpstan analyse`
Expected: PASS. Restart `worker` (the notification is queued).

- [ ] **Step 5: Commit** — `feat(newsletter): signup with an email confirmation, and the subscribers list`

---

### Task 4: Privacy, terms and affiliate disclosure

**Files:**
- Create: `app/Actions/Page/InstallLegalPagesAction.php` and `database/seeders/LegalPagesSeeder.php` (it calls the Action; `DatabaseSeeder` calls it).
- Create: `resources/legal/{privacy,terms,affiliate-disclosure}.html`: the starter text as page-builder rich text HTML.
- Modify: `resources/views/site/partials/footer.blade.php`.
- Test: `tests/Feature/Content/LegalPagesTest.php`.

**Interfaces:**
- Consumes: `SavePageAction::execute(?Page $page, array $data): Page`, `PageRepository::findPublishedBySlug()` and `slugIsTaken()`, the `rich_text` section, and `site.contact_email`.
- Produces: `InstallLegalPagesAction::execute(): int`.
  - For each of `privacy` ("Privacy policy"), `terms` ("Terms of use") and `affiliate-disclosure` ("Affiliate disclosure") whose slug is not taken, it creates a published page with one `rich_text` section from its file and returns the count created.
  - A slug that exists is never touched.
  - `{contact_email}` and `{site_name}` in the text are replaced when the page is created.
- Produces: the starter text. Plain US English, written for this site. The executor writes it; this plan fixes what it must say:
  - **Privacy:**
    - what is collected: a member's display name, email and submissions; a subscriber's email and areas; the chosen town in a cookie; server logs;
    - why it is collected;
    - who else sees data: the mail service; the map tile provider (Stadia Maps) loading tiles; event, booking and affiliate partners only when a visitor follows a link to their site;
    - that data is never sold;
    - cookies: the session and the town choice; no advertising or tracking cookies; the site's own ads only;
    - how to unsubscribe or delete an account;
    - children under 13;
    - contact.
    - This covers the disclosure Ticketmaster's terms require: data collection, third-party links and cookies.
  - **Terms:**
    - use of the site;
    - conditions, events and places come from public sources and can be wrong or late. "Always check the posted flag at the beach.";
    - what members may submit, and the license they give, matching the photo confirmation text;
    - removal of content;
    - links to other sites;
    - no warranty, and the limit of liability;
    - Florida law;
    - contact.
  - **Affiliate disclosure:**
    - some links to booking partners (Viator, GetYourGuide, Expedia, Booking.com) earn the site a commission at no extra cost to the visitor;
    - cards marked "Sponsored" are ads, including the owner's own;
    - neither changes what the guide lists.
  - Each file ends with "Last updated {Month D, YYYY}", the day it was written.
- Produces: the footer gains a row of links: "Privacy", "Terms", "Affiliate disclosure" and "Newsletter".
  - Each legal link renders only when `findPublishedBySlug($slug)` finds it, and links `route('pages.show', $slug)`.
  - "Newsletter" links `route('newsletter.show')`.

- [ ] **Step 1: Write the failing tests**

```php
it('installs the three legal pages once and leaves owner edits alone', function (): void {
    expect(app(InstallLegalPagesAction::class)->execute())->toBe(3);
    $privacy = Page::where('slug', 'privacy')->first();
    app(SavePageAction::class)->execute($privacy, ['title' => 'Our privacy promise']);
    expect(app(InstallLegalPagesAction::class)->execute())->toBe(0)
        ->and($privacy->fresh()->title)->toBe('Our privacy promise');
    $this->get('/privacy')->assertOk()->assertSee('never sold');
    $this->get('/affiliate-disclosure')->assertOk()->assertSee('commission')->assertSee('Sponsored');
});

it('links the published legal pages from the footer only', function (): void {
    app(InstallLegalPagesAction::class)->execute();
    app(SavePageAction::class)->execute(Page::where('slug', 'terms')->first(), ['status' => PublishStatus::Draft->value]);
    $this->get('/')->assertSee('href="'.route('pages.show', 'privacy').'"', false)
        ->assertDontSee('href="'.route('pages.show', 'terms').'"', false)
        ->assertSee('href="'.route('newsletter.show').'"', false);
});

it('fills in the contact address', function (): void { … });   // a set site.contact_email appears on /privacy
```

- [ ] **Step 2: Run them to fail**

Run: `docker compose exec app php artisan test --compact --filter='LegalPages'`
Expected: FAIL (Action not found).

- [ ] **Step 3: Implement** the Action, the seeder, the three texts and the footer row.

- [ ] **Step 4: Run them to pass, then the whole suite**

Run: `docker compose exec app php artisan test --parallel --compact`
Expected: PASS.

- [ ] **Step 5: Commit** — `feat(legal): privacy, terms and affiliate disclosure pages, linked from the footer`

---

### Task 5: The production stack and the manual deploy

**Files**, ported from PrettyLeads (`/Users/dankern/Projects/PrettyLeads/tatanka-properties`). Read each source file before porting it, and strip brand/tenant, Stripe and PrettyLeads-only steps:
- Create:
  - `compose.prod.yml`, from its `compose.prod.yml`.
  - `docker/caddy/Caddyfile`, from `docker/caddy/Caddyfile`.
  - `docker/deploy/{deploy.sh,lib.sh,entry.sh,backup.sh,backup.env.example,restore-check.sh,lec-backup.service,lec-backup.timer}`, from `docker/deploy/*`.
  - `.github/workflows/deploy.yml`, from `.github/workflows/deploy.yml`.
  - `.env.production.example`.
  - `docs/runbook.md`.
- Modify: `docker/php/Dockerfile` only if the production image needs a step it lacks, such as `composer install --no-dev` and the built assets. Keep the dev targets unchanged.
- Test: `tests/Feature/Deploy/ProductionFilesTest.php`, which reads the files as text.

**Interfaces:**
- Produces: `compose.prod.yml`:
  - Services: `app`, `worker`, `scheduler`, `webserver` (nginx), `caddy`, `mysql`.
  - The same image for app, worker and scheduler. `restart: unless-stopped`.
  - Only `caddy` publishes ports: `80:80` and `443:443`, plus `443:443/udp` for HTTP/3.
  - Volumes for the Caddy data/config, MySQL data and `storage`.
  - No bind mount of the source tree.
- Produces: the Caddyfile:
  - `liveemeraldcoast.com` proxies to `webserver:80`.
  - `www.liveemeraldcoast.com` redirects permanently to the apex.
  - Headers: `Strict-Transport-Security "max-age=31536000"`, `X-Content-Type-Options nosniff`, `Referrer-Policy strict-origin-when-cross-origin`, `X-Frame-Options SAMEORIGIN`.
  - `encode zstd gzip`.
  - The hostnames come from `{$LEC_DOMAIN}`, default `liveemeraldcoast.com`.
- Produces: the deploy:
  - `deploy.sh` keeps PrettyLeads' two phases: lock, check, back up, fast-forward to `origin/main`; then build, assets, containers, `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`, restart worker and scheduler, then a doctor check of `/up` with retries.
  - Every step can run again.
  - It never prints the `.env` or `docker compose config`.
  - `entry.sh` accepts only the command `deploy`.
  - The backup timer runs `backup.sh` daily, keeping 14.
- Produces: `.github/workflows/deploy.yml`:
  - `on: workflow_dispatch` only, with `permissions: {}` and `concurrency: deploy-production`.
  - It refuses any ref but `refs/heads/main`.
  - It runs the runner's own `ssh` with the secrets `DEPLOY_HOST`, `DEPLOY_SSH_KEY` and `DEPLOY_KNOWN_HOSTS`.
  - Its header comment says only the owner runs it.
- Produces: `.env.production.example`:
  - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://liveemeraldcoast.com`, `LEC_DOMAIN=liveemeraldcoast.com`;
  - `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true`;
  - `MAIL_MAILER=smtp` with empty `MAIL_HOST`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS=hello@liveemeraldcoast.com`;
  - empty `LEC_TICKETMASTER_KEY` and the other `LEC_*` keys `.env.example` lists;
  - no real secrets.
- Produces: `docs/runbook.md`, for the owner, in plain steps:
  1. The VPS: Ubuntu LTS, Docker, a `deploy` user, the firewall open on 22, 80 and 443.
  2. DNS: A/AAAA records for the apex and `www`.
  3. The first deploy: clone, `.env` from the example, `APP_KEY`, `docker compose -f compose.prod.yml up -d --build`, `migrate --force`, `db:seed --force` (areas, towns, beaches, home and legal pages), creating the owner (the existing command or tinker steps).
  4. The GitHub secrets and the locked `authorized_keys` line for `entry.sh`.
  5. "Deploy now" (Actions → Deploy → Run workflow).
  6. Backups and the restore check.
  7. Mail: SPF, DKIM and DMARC records for the mail service.
  8. Turning on each provider key.

- [ ] **Step 1: Write the failing test**

```php
it('publishes only Caddy on the production stack', function (): void {
    $compose = file_get_contents(base_path('compose.prod.yml'));
    expect(preg_match_all('/^\s+ports:/m', $compose))->toBe(1)
        ->and($compose)->toMatch('/caddy:.*?ports:\s*\n\s*- "80:80"\s*\n\s*- "443:443"/s')
        ->and($compose)->not->toContain('./:/var/www');
});

it('ships a production env template that is closed by default', function (): void {
    $env = file_get_contents(base_path('.env.production.example'));
    expect($env)->toContain("APP_ENV=production\n")->toContain("APP_DEBUG=false\n")->toMatch('/^APP_KEY=$/m');
});

it('deploys only by hand from main', function (): void {
    $workflow = file_get_contents(base_path('.github/workflows/deploy.yml'));
    expect($workflow)->toMatch('/^on:\s*\n\s+workflow_dispatch:\s*$/m')->not->toMatch('/^\s+(push|pull_request|schedule):/m')
        ->toContain("github.ref != 'refs/heads/main'")->toContain('permissions: {}');
});

it('redirects www and sends the security headers', function (): void {
    $caddy = file_get_contents(base_path('docker/caddy/Caddyfile'));
    expect($caddy)->toContain('Strict-Transport-Security')->toContain('X-Content-Type-Options')->toMatch('/www\.\{\$LEC_DOMAIN[^}]*\}.*redir/s');
});
```

- [ ] **Step 2: Run it to fail**

Run: `docker compose exec app php artisan test --compact --filter='ProductionFiles'`
Expected: FAIL (files missing).

- [ ] **Step 3: Port the files** as the Interfaces block says.

- [ ] **Step 4: Verify**

Run:
- `docker compose exec app php artisan test --compact --filter='ProductionFiles'`
- `for f in docker/deploy/*.sh; do bash -n "$f" || exit 1; done`, on the host
- `docker compose -f compose.prod.yml --env-file .env.production.example config --quiet`, on the host. It parses only and starts nothing.

Expected: PASS, no syntax errors, the config parses. Never start the production stack, and never run `deploy.sh`.

- [ ] **Step 5: Commit** — `chore(deploy): production stack with Caddy, the manual deploy workflow, backups and the runbook`

---

### Task 6: Browser suite, manual check and the gate

**Files:**
- Modify: `app/Console/Commands/BrowserSeedCommand.php`. Add an Action `app/Actions/HouseAd/SeedBrowserHouseAdsAction.php` that makes one running ad per slot with headlines "E2E home feature", "E2E area sponsor" and "E2E conditions sponsor", reusing one generated picture. It also calls `InstallLegalPagesAction`.
- Create: `tests/Browser/ads.spec.ts`, `tests/Browser/newsletter.spec.ts`, `tests/Browser/legal.spec.ts`.
- Modify: `tests/Browser/admin.spec.ts` (the Own ads list), `tests/Feature/Console/BrowserSeedCommandTest.php` (counts under the standing approval).
- Create: `docs/manual-testing/2026-12-phase1e-a.md`.

- [ ] **Step 1: Extend the seed command test**
  - The command is idempotent.
  - It seeds three running ads, one per placed slot.
  - It installs the legal pages.

  Run it to fail, implement, then run it to pass.
- [ ] **Step 2: Write the Playwright specs.** Both projects, `getByRole`/`getByLabel`, axe on every page:
  - **`ads.spec.ts`:**
    - the home page shows "E2E home feature" with "Sponsored";
    - `/areas/destin` shows "E2E area sponsor";
    - `/beaches/navarre-beach` shows "E2E conditions sponsor" inside the conditions section;
    - each card's link has `rel` containing `sponsored`.
  - **`newsletter.spec.ts`:**
    - the band on `/events` takes an email (`e2e+{project}{timestamp}@example.test`) and an area, then shows "Thanks! Check your inbox to confirm your subscription.";
    - `/newsletter` shows the extra-area checkboxes.
  - **`legal.spec.ts`:** the footer links open "Privacy policy", "Terms of use" and "Affiliate disclosure".
  - **`admin.spec.ts`:** Ads → Own ads lists "E2E home feature".
- [ ] **Step 3: Run the browser suite**

Run: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test`
Expected: every spec passes in both projects.

- [ ] **Step 4: Run the full gate**

Run: `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95 && docker compose exec app vendor/bin/phpstan analyse && docker compose exec app vendor/bin/pint --test`
Expected: all green, with coverage ≥ 95 %. Close gaps with tests, never exclusions.

- [ ] **Step 5: Write the manual check, then do it yourself** in a browser at `http://localhost:8111`. Record each result in the file, each step ending with ✅ or ❌ and a note:
  1. In the dashboard, create an own ad for the home feature with a photo. Check the live preview, then the home page at 390 and 1366 px.
  2. Limit an ad to Navarre. Check it shows on `/areas/navarre` and not on `/areas/pensacola`.
  3. Sign up on `/newsletter` with two extra areas. Find the confirmation mail in `storage/logs/laravel.log`, follow its link, and check "You're on the list." and the Subscribers list.
  4. Open the confirmation link with one character changed: 403.
  5. Edit the privacy page in the dashboard, run `php artisan db:seed --class=LegalPagesSeeder` again, and check your edit is kept.
- [ ] **Step 6: Commit** — `test: own ads, newsletter and legal browser suite, seed data and the 1E-a gate`

---

## Before launch (owner, not code)

- **A VPS and the domain's DNS.** The runbook walks through both. The owner runs every deploy.
- **The mail service for production**, for example Resend over SMTP, with SPF, DKIM and DMARC on the domain. Members' sign-up mail and the newsletter confirmation need it.
- **Review the three legal pages** in the dashboard before launch. The starter text is a draft, not legal advice.
- **The existing home page predates the seeder's new section.** Add the "Sponsored card" section to it in the page editor.
- **Create your own ads** in Ads → Own ads, one or more for each slot, so no slot sits empty.
