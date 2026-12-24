# Phase 2 — The Weekly Newsletter Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every Thursday morning each confirmed subscriber gets one email for the weekend. The issue builds itself on Wednesday and the owner gets a preview. The owner can add notes and pause the issue, and it sends through Amazon SES. Bounces and complaints keep the list clean, and the dashboard shows each issue's numbers.

**Architecture:**
- **An issue** is one week, keyed by its Thursday (`newsletter_issues.sends_on`). It has one `newsletter_issue_areas` row per area, holding that area's picks (event ids, place ids, an activity, two ads), its note and its pin.
- **Building (Wednesday)** stores picks only, never HTML.
- **Sending (Thursday)** composes each subscriber's email from their areas' picks:
  - it merges and dedupes the events;
  - it drops anything that went stale;
  - it reads the beach outlook fresh;
  - it renders it with that subscriber's own tracked links.
- One delivery row per subscriber makes sending idempotent. The same row carries opens, clicks and SES reports.
- **SES reports** arrive through an Amazon SNS webhook whose signature the site checks itself.
- **A scheduler tick every minute** decides when to build, send, catch up or skip, from the owner's time settings.

**Tech Stack:** PHP 8.4, Laravel 13 (Mail over SMTP, queues, scheduler), Filament 5, MySQL 8.4, Blade (email HTML as tables with inline styles), GD, OpenSSL, Pest 4, Playwright + `@axe-core/playwright`, Pint, Larastan level 6.

**Spec:** `docs/superpowers/specs/2026-12-24-phase2-newsletter-design.md`, the whole document. It refines section 6.6 of `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md`. The approved email layout is option B in `docs/superpowers/specs/mockups/newsletter-email-layout.html`.

Earlier plans, whose Interfaces blocks describe the code this plan extends:
- `2026-12-22-phase1e-a-ads-signup-legal-deploy.md`: `Subscriber`, `HouseAd`, `AdSlot`, the newsletter routes.
- `2026-12-21-phase1b-beaches-and-conditions.md`: NWS and surf zone readings, `BeachConditionsService`.
- `2026-12-22-phase1e-b-sponsor-lighthouse-launch.md`: `LaunchCheck`, Lighthouse.

**Where it runs:**
- The main checkout `/Users/dankern/Projects/LiveEmeraldCoast`, branch `phase-2-newsletter` (already created, with the design committed).
- Stack `lec_*`, `http://localhost:8110`.
- Migrations are dated `2026_12_24_2xxxxx`.

## Global Constraints

- Everything in `AGENTS.md` applies:
  - Layering: thin entry points → Action/Service/Orchestrator → Repository → Model.
  - Code: `declare(strict_types=1)`, `final` classes, typed everything, PHPDoc over inline comments.
  - Data: `id` BIGINT, UTC storage, `America/Chicago` display, enum columns `VARCHAR(32)` cast to backed enums, FKs `RESTRICT` unless stated.
  - US English, `lec:*` commands, `LEC_` env prefix.
  - External calls only through `Illuminate\Http\Client`, no vendor SDKs.
  - The test suite never touches the network.
- No new Composer or npm package. SES goes over Laravel's built-in `smtp` transport. SNS signatures are checked with PHP's `openssl_*` functions.
- Sign-up mail keeps the default mailer (Resend in production). Only issues and the owner's "Send me a test" go through the newsletter mailer, `config('lec.newsletter.mailer')`. That mailer is `log` locally and is faked in tests.
- Rules every issue email follows:
  - **Required in every email:**
    - the postal address `Settings::get('newsletter.postal_address')`;
    - a visible "Unsubscribe" link and a "Change your areas" link;
    - the headers `List-Unsubscribe: <{signed one-click URL}>` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`;
    - a plain-text part.
  - **Sponsored cards** show the word "Sponsored", and their links carry `rel="nofollow sponsored noopener"`.
  - **Size:** the HTML stays under 90 KB (92,160 bytes).
  - **Pictures** are JPEG copies or https outside URLs, never WebP files.
  - **Look:** the palette from `AGENTS.md` and the system font stack. Body-size teal text uses `deep #0a6f73`, and muted text uses `muted-text #557079`.
- Days and times are Central:
  - The week's Thursday is `sends_on`.
  - "Friday", "Saturday" and "Sunday" are the three days after it.
  - "Next week" runs from the following Monday 00:00 to Friday 00:00.
  - Defaults: build Wednesday at `12:00` and send Thursday at `06:00`. The catch-up cutoff is Thursday at `12:00`.
- Writes go through Actions. Entry points (commands, jobs, controllers, Filament pages) only validate and delegate. Every command is idempotent.
- **Copy fixed by the spec:**
  - Owner notes are labeled "From the editor".
  - The extras block heading is "Your {area} extras".
  - The events overflow link reads "See all {n} events →".
  - The beach block always ends with "Check the posted flag at the beach."
- Quality gate when the plan closes (Task 11):
  - `php -d memory_limit=3G artisan test --parallel --coverage --min=95`;
  - `phpstan analyse`;
  - `pint --test`;
  - Playwright at 390 and 1366 px with no serious or critical axe violations;
  - Lighthouse on the audited pages.
  - Never weaken a test. Standing approval covers only list and count expectations (for example the slot list growing by two). Every other change to an existing assertion needs the owner's approval: push a notification and ask.
- Manual checks are done by the executor in a browser against `http://localhost:8110`, not by the owner.
- Commit after every task. Messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. After changing PHP that a job or command runs, run `docker compose restart worker scheduler`.

## Review Focus

1. **Multi-day and ongoing events.** A festival running Friday to Sunday, or an exhibit that opened last month, shows once, under the first day of the window it's on, with "All weekend" or "Ongoing" in place of a start time. It never appears under every day. Test in Task 3 (picks) and Task 4 (grouping).
2. **A subscriber who changes areas, unsubscribes or is suppressed between build and send.** The email uses their areas as they are when their batch runs. Someone no longer confirmed gets nothing, and no delivery row is written. Test in Task 7.
3. **An area with no outlook beach, a stale forecast, or no surf forecast for the weekend.** The beach block is left out, or shows only the days it knows. "Check the posted flag at the beach." is always there when the block shows. No exception is raised. Test in Task 2.
4. **A click or one-click unsubscribe from an old issue, after the subscriber was deleted or the target page was hidden.** Clicks still redirect to the stored URL. An unsubscribe for an unknown subscriber answers 403 or 404 without saying which. A deleted subscriber's deliveries cascade away. Test in Task 5.
5. **The same SNS message posted twice, or out of order** (a Delivery after a Bounce). Suppression is never undone by a later Delivery, and a repeated message changes nothing. Test in Task 9.

---

### Task 1: Newsletter ad slots, settings, the SES mailer and each area's outlook beach

**Files:**
- Create: `config/lec/newsletter.php`; migration `2026_12_24_200000_add_newsletter_beach_to_areas`.
- Modify: `app/Enums/AdSlot.php`, `config/mail.php` (a `ses_smtp` mailer), `config/lec.php` (`settings.newsletter`), `.env.example`, `app/Filament/Admin/Pages/SiteSettings.php`, `app/Models/Area.php`, the Areas resource form, `app/Actions/Settings/*` if the save needs the new keys.
- Test: `tests/Feature/Newsletter/NewsletterSettingsTest.php`, `tests/Feature/Ads/AdSlotTest.php` (or the existing slot list test).

**Interfaces:**
- Produces: `AdSlot::NewsletterHome` (`newsletter_home`, "Newsletter home-area sponsor") and `AdSlot::NewsletterExtra` (`newsletter_extra`, "Newsletter extra-area sponsor"). `LaunchCheck::ownAds()` covers them automatically, because it loops `AdSlot::cases()`.
- Produces: `config('lec.newsletter')`:

  ```php
  'mailer' => env('LEC_NEWSLETTER_MAILER', 'log'),          // 'ses_smtp' in production
  'from_address' => env('LEC_NEWSLETTER_FROM', 'news@example.com'),
  'configuration_set' => env('LEC_NEWSLETTER_SES_CONFIGURATION_SET'),
  'sns_topic_arn' => env('LEC_NEWSLETTER_SNS_TOPIC_ARN'),
  'rate_per_second' => (int) env('LEC_NEWSLETTER_RATE', 10),
  'batch_size' => 50,
  'catch_up_until' => '12:00',
  ```
- Produces: the `ses_smtp` mailer in `config/mail.php`: `smtp` transport, with host, port, username and password from `LEC_NEWSLETTER_SMTP_HOST`, `LEC_NEWSLETTER_SMTP_PORT` (587), `LEC_NEWSLETTER_SMTP_USERNAME` and `LEC_NEWSLETTER_SMTP_PASSWORD`.
- Produces: the settings `newsletter.on` (false), `newsletter.build_time` ('12:00'), `newsletter.send_time` ('06:00') and `newsletter.postal_address` (null).
  - Site settings gets a **Newsletter** section with a toggle "Send the weekly newsletter", two `HH:MM` inputs ("Build on Wednesday at", "Send on Thursday at"; regex `^([01]\d|2[0-3]):[0-5]\d$`) and a textarea "Postal address (shown in every issue)", max 200.
  - The textarea's helper text says US law requires the address, and a PO box is fine.
- Produces: `areas.newsletter_beach_id`, a nullable FK to `beaches` (RESTRICT), with the relation `Area::newsletterBeach()`. The Areas form gets a select "Beach for the newsletter outlook" (visible beaches of the area's towns), with the helper "Empty: the area's first beach with weather data".

- [ ] **Step 1: Write the failing tests**
  - `it('offers both newsletter slots to own ads')`: `AdSlot::options()` contains `newsletter_home` => "Newsletter home-area sponsor" and `newsletter_extra` => "Newsletter extra-area sponsor".
  - `it('saves the newsletter settings')`: Livewire `SiteSettings`; set the toggle on, `07:30`, `13:00` and an address; then `Settings::get('newsletter.send_time')` is `'07:30'`.
  - `it('refuses a time that is not HH:MM')`: `'7:5'` → validation error on `newsletter.send_time`.
  - `it('stores an outlook beach on an area')` through the Areas edit page.
  - Update any existing test that lists every slot, under the standing approval.
- [ ] **Step 2: Run to fail** — `docker compose exec app php artisan test --compact --filter='NewsletterSettings|AdSlot'` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block. Add the new env keys to `.env.example`, commented, with SES's SMTP host example `email-smtp.us-east-1.amazonaws.com`.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan: `docker compose exec app php artisan migrate && docker compose exec app php artisan test --parallel --compact && docker compose exec app vendor/bin/pint --dirty && docker compose exec app vendor/bin/phpstan analyse` → PASS.
- [ ] **Step 5: Commit** — `feat(newsletter): ad slots, settings, the SES mailer and each area's outlook beach`

---

### Task 2: The weekend outlook (NWS forecast days and rip current risk)

**Files:**
- Modify: `app/Data/Conditions/WeatherReading.php` (a `periods` list), `app/Services/Sources/Nws/NwsWeatherImporter.php` (keep the periods it already fetches).
- Create: `app/Data/Newsletter/OutlookDay.php`, `app/Services/Newsletter/WeekendOutlook.php`, `app/Services/Newsletter/NewsletterWeek.php`.
- Test: `tests/Unit/Newsletter/NewsletterWeekTest.php`, `tests/Feature/Newsletter/WeekendOutlookTest.php`, plus the existing NWS importer test.

**Interfaces:**
- Produces: `WeatherReading::$periods` (`list<ForecastPeriod>`, every period that hasn't ended, at most 14), stored as `periods` in the payload. `fromArray` reads a payload without `periods` as `[]`, so old readings still load.
- Produces: `final readonly class NewsletterWeek`. Every instance is in Central time:
  - `static forDate(CarbonImmutable $sendsOn): self`;
  - `static upcoming(CarbonImmutable $now): self`, the Thursday on or after `$now`'s Central date;
  - `sendsOn(): CarbonImmutable` (Thursday 00:00);
  - `buildAt(string $hhmm): CarbonImmutable` (the Wednesday before, at that time) and `sendAt(string $hhmm): CarbonImmutable`;
  - `catchUpUntil(): CarbonImmutable` (Thursday 12:00);
  - `days(): array<string, array{0: CarbonImmutable, 1: CarbonImmutable}>`, keyed `friday`, `saturday`, `sunday`, `next_week`, each `[start, end)`;
  - `windowStart()` (Friday 00:00) and `windowEnd()` (the next Friday 00:00).
  - Store and compare in UTC with `->utc()`.
- Produces: `OutlookDay(string $label, ?int $highF, ?string $shortForecast, ?RipCurrentRisk $rip)`.
- Produces: `WeekendOutlook::forArea(Area $area, NewsletterWeek $week): list<OutlookDay>`, with Friday, Saturday and Sunday in order.
  - The beach is `$area->newsletterBeach`, or the area's first visible beach (by name) with an `nws_office`.
  - Temperature and sky come from that day's daytime period.
  - The rip risk comes from the surf zone forecast's `forDate()`, so it's usually present for Friday only.
  - It returns `[]` when there is no beach, or the reading is older than 12 hours.
  - A day with no daytime period is left out.

- [ ] **Step 1: Write the failing tests**
  - `NewsletterWeekTest`, with `travelTo` Wednesday 2027-01-06 15:00 Central:
    - `upcoming()->sendsOn()` is 2027-01-07;
    - `days()['saturday']` runs from 2027-01-09 00:00 Central to 2027-01-10 00:00 Central;
    - `days()['next_week'][0]` is Monday 2027-01-11;
    - `buildAt('12:00')` is Wednesday 2027-01-06 12:00 Central.
  - The same week across the DST change in March 2027 keeps 00:00 Central boundaries.
  - `it('keeps the forecast periods')`: the faked NWS answer with 14 periods stores 14 that haven't ended, and `today` is unchanged.
  - `it('gives Friday to Sunday from the forecast, and the rip risk where the surf forecast covers it')`: Saturday `highF` 71 "Sunny", Friday `rip` Moderate, Saturday `rip` null.
  - `it('falls back to the first beach with weather data when the area has none picked')`.
  - `it('returns nothing for a stale reading or an area without a beach')` (Review Focus 3).
- [ ] **Step 2: Run to fail** — `--filter='NewsletterWeek|WeekendOutlook|NwsWeather'` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block. Reuse `ConditionsReadingRepository::find()` and the surf zone data classes. Don't call `BeachConditionsService::forBeach()`: its freshness rules are for "now", not for the weekend.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS. Restart `worker scheduler`.
- [ ] **Step 5: Commit** — `feat(newsletter): the weekend outlook from the NWS forecast`

---

### Task 3: Issues and the Wednesday build

**Files:**
- Create: migrations `2026_12_24_200100_create_newsletter_issues_table` and `2026_12_24_200101_create_newsletter_issue_areas_table`.
- Create: `app/Enums/IssueStatus.php`, `app/Models/{NewsletterIssue,NewsletterIssueArea}.php` and their factories, `app/Repositories/NewsletterIssueRepository.php`.
- Create: `app/Services/Newsletter/IssuePicker.php`, `app/Actions/NewsletterIssue/{OpenIssueAction,BuildIssueAction}.php`, `app/Console/Commands/NewsletterBuildCommand.php`.
- Modify: `EventRepository`, `PlaceRepository` and `ActivityRepository` (the queries below).
- Test: `tests/Feature/Newsletter/BuildIssueTest.php`.

**Interfaces:**
- Produces: `IssueStatus`: `draft` "Draft", `built` "Ready", `paused` "Paused", `sending` "Sending", `sent` "Sent", `stopped` "Stopped", `skipped` "Skipped".
- Produces: table `newsletter_issues`:
  - `sends_on` DATE, unique;
  - `status` VARCHAR(32);
  - `subject_override` VARCHAR(150), nullable;
  - `note_html` TEXT, nullable (the note for everyone, purified), and `note_media_id`, a nullable FK to `media`;
  - `built_at`, `send_started_at`, `sent_at`: TIMESTAMP, nullable;
  - `sent_without_preview` BOOL, default false;
  - `skip_reason` VARCHAR(255), nullable;
  - timestamps.
- Produces: table `newsletter_issue_areas`:
  - `newsletter_issue_id`, an FK with CASCADE, and `area_id`, an FK with RESTRICT; unique on the pair;
  - `note_html` TEXT, nullable, and `note_media_id`, nullable;
  - `pinned_place_id`, a nullable FK to `places`;
  - `event_ids` JSON (every listed event id of the window, by start, at most 200);
  - `place_ids` JSON (at most 3) and `activity_id`, nullable;
  - `home_ad_id` and `extra_ad_id`, nullable FKs to `house_ads` with SET NULL (an own ad may be deleted);
  - timestamps.
  - Models: `NewsletterIssue::areas()` and `NewsletterIssueArea::issue()`, `area()`, `pinnedPlace()`, `noteMedia()`. JSON columns cast to arrays of ints.
- Produces: `OpenIssueAction::execute(NewsletterWeek $week): NewsletterIssue`. It is `firstOrCreate` on `sends_on` (status `draft`) and makes sure there is one area row per area. Idempotent.
- Produces: `IssuePicker::forArea(Area $area, NewsletterWeek $week, ?int $pinnedPlaceId, ?NewsletterIssue $exceptIssue): array{event_ids: list<int>, place_ids: list<int>, activity_id: ?int, home_ad_id: ?int, extra_ad_id: ?int}`:
  - **Events:** `EventRepository::listedIdsOverlapping(list<int> $townIds, CarbonImmutable $from, CarbonImmutable $to, int $limit = 200): list<int>`, by `starts_at` then `id`. "Overlapping" means `ends_at > from` and `starts_at < to`, from Friday 00:00 to the next Friday 00:00.
  - **Places:** `PlaceRepository::listedForNewsletter(PlaceCategory $category, list<int> $townIds, list<int> $exceptIds, int $limit): list<int>`. Places with a `main_media_id` come first, then the others, each by `id`. It picks two `eat` places and one `do` place.
    - The exceptions are the place ids of that area's last 8 issues with status `sent`, not counting `$exceptIssue`.
    - A pinned place takes the first spot and ignores the exceptions. The other two spots are two `eat` places when the pin is `do`, and otherwise one `eat` and one `do`.
  - **Activity:** `ActivityRepository::bestRatedIdExcept(list<int> $townIds, list<int> $exceptIds): ?int`, with the same 8-week exceptions.
  - **Ads:** `HouseAdRepository::pick(AdSlot::NewsletterHome, [$area->id], $week->sendsOn())` and the same for `NewsletterExtra`.
  - The picker is deterministic: the same data gives the same picks.
- Produces: `BuildIssueAction::execute(NewsletterWeek $week): NewsletterIssue`:
  - it opens the issue, writes each area row's picks, sets `built_at`, and moves `draft`, `built` and `paused` to `built`, except that `paused` stays `paused`;
  - it refuses (`DomainException`) an issue that is `sending`, `sent`, `stopped` or `skipped`;
  - Rebuild is the same call.
- Produces: `lec:newsletter:build {--week=YYYY-MM-DD}`, by default `NewsletterWeek::upcoming(now())`. It prints "Built the issue for Thursday, January 7: {n} areas."

- [ ] **Step 1: Write the failing tests**, with `travelTo` Wednesday 2027-01-06 12:00 Central and seeded areas and towns:
  - `it('opens one issue per week with a row per area, and running it twice changes nothing')`.
  - `it('picks the window\'s events of the area\'s towns by start')`. It includes an event Thursday 23:00 to Friday 01:00 and a month-long exhibit that started in December (Review Focus 1). It excludes Thursday afternoon and the Friday after next.
  - `it('picks two Eat places and one Things to do place, photos first')`. With no place having a photo, it still picks three.
  - `it('does not repeat a place shown in the area\'s last 8 sent issues, but a pin may')`.
  - `it('picks the home-area and extra-area own ads for the area and the Thursday')`.
  - `it('keeps a paused issue paused when rebuilt, and refuses a sent one')`.
  - `it('builds from the command, idempotently')`: `artisan('lec:newsletter:build')` twice gives one issue and the same picks.
- [ ] **Step 2: Run to fail** — `--filter=BuildIssue` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS. Restart `worker scheduler`.
- [ ] **Step 5: Commit** — `feat(newsletter): weekly issues and the Wednesday build`

---

### Task 4: One subscriber's email (layout B)

**Files:**
- Create: `app/Data/Newsletter/{IssueContent,EventRow,PlaceCard,ExtraBlock}.php`, `app/Services/Newsletter/{IssueComposer,IssueSubject,EmailImages}.php`, `app/Contracts/NewsletterLinks.php`, `app/Services/Newsletter/DirectLinks.php`, `app/Mail/NewsletterIssueMail.php`.
- Create: `resources/views/mail/newsletter/{issue,issue-text}.blade.php` and partials in `resources/views/mail/newsletter/partials/`.
- Test: `tests/Feature/Newsletter/ComposeIssueTest.php`, `tests/Feature/Newsletter/IssueEmailTest.php`.

**Interfaces:**
- Produces: the `NewsletterLinks` contract: `to(string $url, string $key, ?int $houseAdId = null): string`, `openPixel(): ?string`, `unsubscribe(): string` and `changeAreas(): string`.
  - `DirectLinks` returns the URLs unchanged and no pixel. Its unsubscribe and change-areas links are `#`. The preview and the test send use it.
  - Task 5 adds the tracked implementation.
- Produces: `IssueComposer::compose(NewsletterIssue $issue, Area $home, list<Area> $extras): IssueContent`:
  - **Events:** it merges the `event_ids` of home plus extras, dedupes, and reloads them through `EventRepository::listed()`, which drops stale ones: hidden, missing, cancelled, duplicate or over. It sorts by `starts_at` then `id`.
  - **Grouping:** each event goes under the first `NewsletterWeek::days()` key it overlaps, never twice. Its time label is:
    - `g:i a` when it starts inside that day;
    - "All day" for an all-day event;
    - "All weekend" when it overlaps Friday to Sunday and started before Friday;
    - otherwise "Ongoing".
  - **Rows:** the first 10 in reading order get `withThumb: true`, the next 15 are one-line rows, and the rest only count toward `$totalEvents`.
  - **Places:** the home area's `place_ids`, reloaded through `PlaceRepository::listed()`, become `PlaceCard(name, kindLabel, townName, url, ?imageUrl)`. `imageUrl` is null without the place's own photo, which renders a text card. It never uses a stock picture.
  - **Activity and ads:** the home area's activity (through `ActivityRepository::listed()`) and its `home_ad_id`, if still showable. Showable means `HouseAdRepository::findShowable(int $id, CarbonImmutable $day): ?HouseAd`, which this task adds: active, with the day inside its dates.
  - **Notes:** `noteForAll` and `homeNote` come from the issue and the home row.
  - **Outlook:** `WeekendOutlook::forArea($home, $week)`.
  - **Extras:** one `ExtraBlock(areaName, ?noteHtml, ?noteImageUrl, ?HouseAd)` per extra area with a note or an `extra_ad_id`.
- Produces: `IssueSubject::for(NewsletterIssue $issue, Area $home, IssueContent $content): string`:
  - with `subject_override`: the override with `{area}` replaced by the home area's name;
  - with events: "This weekend in {home}: {n} events", plus ", sunny Saturday" when Saturday's forecast is "Sunny" or "Mostly Sunny", or ", storms Saturday" when it contains "Thunderstorm";
  - with no events: "This weekend in {home}: places to try and the beach outlook".
- Produces: `EmailImages`:
  - `forMedia(Media $media, int $width): string`, the absolute URL of a JPEG copy at `newsletter/{uuid}-{width}.jpg` on the `public` disk, made with GD from the nearest stored variant at least that wide (else the original), quality 80. It's made once and reused after that.
  - `forUrl(?string $url): ?string`, which keeps https URLs and returns null otherwise.
  - Widths: event thumbnail 128, place card 360, activity, ad and note photo 600.
- Produces: `NewsletterIssueMail(NewsletterIssue $issue, Area $home, IssueContent $content, NewsletterLinks $links)`, a Mailable:
  - `envelope()`: the subject from `IssueSubject`, and from `config('lec.newsletter.from_address')` under the site name;
  - `content()`: html `mail.newsletter.issue`, text `mail.newsletter.issue-text`;
  - `headers()`: `List-Unsubscribe` and `List-Unsubscribe-Post` from `$links->unsubscribe()`. Task 7 adds the SES headers.
- Produces: the HTML, built as in the spec's 5.3, in order:
  1. a header with "{Home} edition · Thursday, January 7";
  2. the notes, each labeled "From the editor";
  3. the home sponsored card;
  4. events grouped under "Friday", "Saturday", "Sunday" and "Next week". A thumbnail without a picture is a date tile: the weekday abbreviation and day number, white on `deep #0a6f73`. The list ends with "See all {n} events →" to `route('events.index', ['area' => $home->slug])`;
  5. "Places to try";
  6. "Things to do";
  7. "Beach & weather": three day tiles and "Check the posted flag at the beach.";
  8. "Your {area} extras" blocks;
  9. a footer with "You get the {Home} edition plus {extras joined with ", "}.", "Change your areas", "Unsubscribe" and the postal address.
  - The layout is tables with `role="presentation"`, inline styles, `lang="en"`, `alt` on every image, a 600 px width, and the system font stack. It uses no `<style>` except one optional media query.
  - An empty section renders nothing: no heading and no gap.

- [ ] **Step 1: Write the failing tests**
  - `ComposeIssueTest`:
    - `it('merges home and extra events and shows a shared event once')`;
    - `it('drops an event hidden or cancelled after the build, and adds nothing new')`;
    - `it('groups a Friday-to-Sunday festival once, as All weekend')` (Review Focus 1);
    - `it('gives thumbnails to the first 10 events and lists 15 more')`: 30 events give 10 thumbs, 15 rows and `totalEvents` 30;
    - `it('shows a place without its own photo as a text card')`: `imageUrl` is null;
    - `it('leaves out an extra area with neither note nor ad')`.
  - `IssueEmailTest`:
    - `it('renders every section of a full issue')`. It asserts "From the editor", "Sponsored", "Friday", "See all 30 events →", "Places to try", "Check the posted flag at the beach.", "Your Pensacola extras", the postal address, "Change your areas" and "Unsubscribe".
    - `it('labels ads and marks their links nofollow sponsored')`.
    - `it('stays under 90 KB at its largest')`: the largest issue (25 event rows with long titles, three places, an activity, every note at 2,000 characters, five extra areas with notes and ads) has `strlen($html)` below 92160.
    - `it('never links a WebP picture')`: there is no `.webp` in the HTML.
    - `it('writes a plain-text part')`.
    - `it('builds the subject')`, with the cases above, including the `{area}` override.
- [ ] **Step 2: Run to fail** — `--filter='ComposeIssue|IssueEmail'` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block. Render the views with `Mail::fake()`, or `(new NewsletterIssueMail(...))->render()`.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS.
- [ ] **Step 5: Manual check:** render a seeded issue to `storage/app/newsletter-sample.html`. Open it at 390 px and at 1366 px, and compare it with mockup B.
- [ ] **Step 6: Commit** — `feat(newsletter): the issue email, composed per subscriber`

---

### Task 5: Deliveries, opens and clicks

**Files:**
- Create: migrations `2026_12_24_200200_create_newsletter_deliveries_table` and `2026_12_24_200201_create_newsletter_clicks_table`.
- Create: `app/Enums/DeliveryStatus.php`, `app/Models/{NewsletterDelivery,NewsletterClick}.php` and their factories, `app/Repositories/NewsletterDeliveryRepository.php`.
- Create: `app/Services/Newsletter/TrackedLinks.php`, `app/Actions/NewsletterDelivery/{RecordOpenAction,RecordClickAction}.php`, `app/Http/Controllers/Site/NewsletterTrackingController.php`.
- Modify: `routes/site.php`.
- Test: `tests/Feature/Newsletter/TrackingTest.php`.

**Interfaces:**
- Produces: `DeliveryStatus`: `sent`, `delivered`, `soft_bounced`, `bounced`, `complained`, `failed`.
- Produces: table `newsletter_deliveries`:
  - `newsletter_issue_id`, an FK with RESTRICT, and `subscriber_id`, an FK with CASCADE; unique on the pair;
  - `token` CHAR(32), unique, random;
  - `home_area_id` and `extra_area_ids` JSON: the areas at send time;
  - `status` VARCHAR(32);
  - `sent_at`, `delivered_at`, `opened_at`, `bounced_at`, `complained_at`, `unsubscribed_at`: TIMESTAMP, nullable;
  - timestamps.
- Produces: table `newsletter_clicks`:
  - `newsletter_delivery_id`, an FK with CASCADE;
  - `link_key` VARCHAR(64) (`event:{id}`, `place:{id}`, `activity:{id}`, `ad:{id}`, `note`, `see-all`, `outlook`);
  - `url` VARCHAR(2048);
  - `house_ad_id`, a nullable FK with SET NULL;
  - `clicked_at`.
- Produces: `NewsletterDeliveryRepository`, with `findByToken(string): ?NewsletterDelivery`, `forIssueAndSubscriber(int, int): ?NewsletterDelivery`, `create(array)`, `update(NewsletterDelivery, array)`, `recordClick(NewsletterDelivery, string $key, string $url, ?int $houseAdId)`, and `stats(NewsletterIssue): IssueStats`.
  - `IssueStats` (`app/Data/Newsletter/IssueStats.php`) holds `sent`, `delivered`, `opened`, `clicked` (unique deliveries), `unsubscribed`, `bounced` and `complained`, plus `topLinks` (`list<array{key: string, url: string, clicks: int}>`, at most 10).
- Produces: routes, all before the catch-all:
  - `GET /newsletter/o/{token}.gif` → `newsletter.open`. It sets `opened_at` once and answers a 1×1 transparent GIF with `Cache-Control: no-store`. An unknown token gets the same GIF and records nothing.
  - `GET /newsletter/c/{token}` → `newsletter.click`, with `signed:relative` and the query `to` and `k` (plus `ad`). It records the click and redirects 302 to `to`.
    - The signature is checked before any lookup. A bad signature answers 403.
    - A valid signature with an unknown token still redirects to `to`, without recording.
    - `to` must be http(s).
- Produces: `TrackedLinks(NewsletterDelivery $delivery)` implements `NewsletterLinks`:
  - `to()` returns `URL::signedRoute('newsletter.click', [...], absolute: false)` made absolute against `config('app.url')`;
  - `openPixel()` returns the open route;
  - `unsubscribe()` returns the existing signed `newsletter.unsubscribe.store` route, adding `d={token}` to the signed parameters.
  - `changeAreas()` returns the site's `/newsletter` page for now. Task 6 points it at the new signed areas page.

- [ ] **Step 1: Write the failing tests**
  - `it('records the first open only and always answers a GIF')`.
  - `it('records a click and redirects to the signed target')`.
  - `it('refuses a click whose target was changed')`: replacing `to` with `https://evil.test` answers 403.
  - `it('still redirects an old link after the subscriber was deleted')` (Review Focus 4): the delivery cascades, and the redirect works with no row.
  - `it('records which own ad a click came from')`.
  - `it('counts an issue\'s numbers')`: three deliveries (one opened twice, one clicked, one bounced) give `opened` 1, `clicked` 1 and `bounced` 1.
- [ ] **Step 2: Run to fail** — `--filter=Tracking` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS.
- [ ] **Step 5: Commit** — `feat(newsletter): deliveries, open and click counting`

---

### Task 6: Subscriber links: one-click unsubscribe, change your areas, and the 1E-a leftovers

**Files:**
- Create: `app/Actions/Subscriber/ChangeAreasAction.php`, `resources/views/site/newsletter/areas.blade.php`, `app/Services/Seo/Sitemap/NewsletterSitemapSource.php`.
- Create: a middleware that checks the signature before binding, if Laravel's priority can't be set (the builder chooses; the test decides).
- Modify: `routes/site.php`, `NewsletterController`, `UnsubscribeAction`, `bootstrap/app.php` (CSRF exemption), the sitemap registration, `SeoMetaBuilder` (the docblock order fix from 1E-a minor 6).
- Test: `tests/Feature/Newsletter/SubscriberLinksTest.php`, plus the existing `SignupTest` and sitemap tests.

**Interfaces:**
- Produces: the new routes, signed with **relative** signatures (`signed:relative`), so the link also works in the Playwright container (1E-a minor 8):
  - `GET /newsletter/areas/{subscriber}` → `newsletter.areas`, `noindex`.
  - `POST /newsletter/areas/{subscriber}` → `newsletter.areas.store`.
  - `TrackedLinks::changeAreas()` now returns the signed `newsletter.areas` URL.
- Produces: the existing unsubscribe routes keep their absolute signatures and names, so the 1E-a tests stand unchanged. They accept an optional signed `d` (delivery token).
- Produces: `ChangeAreasAction::execute(Subscriber $s, int $homeAreaId, list<int> $extraAreaIds): Subscriber`. It uses the same validation and extra-area cleaning as `SubscribeAction`, and only for a `confirmed` subscriber. Otherwise it changes nothing.
  - The page shows the address, "Your area" and "Also send me", with the Save button "Save my areas".
  - On save: "Saved. Your next issue uses these areas."
- Produces: `UnsubscribeAction::execute(Subscriber $s, ?NewsletterDelivery $from = null)`. It also sets `$from->unsubscribed_at` when given.
- Produces: `POST newsletter/unsubscribe/*` is exempt from CSRF (`$middleware->validateCsrfTokens(except: [...])`), because Gmail's one-click POST carries no token. Its body `List-Unsubscribe=One-Click` is accepted.
- Produces: an invalid signature answers 403 before any lookup, for a known or unknown id alike (1E-a minor 1).
- Produces: `NewsletterSitemapSource`, which lists `/newsletter` (1E-a minor 2).

- [ ] **Step 1: Write the failing tests**
  - `it('answers 403 for a bad signature whether or not the subscriber exists')`: ids 1 and 999999, both 403.
  - `it('unsubscribes with a one-click POST without a CSRF token and records the issue')`. It posts `List-Unsubscribe=One-Click` to the signed URL with `d`, without `withoutMiddleware`. The result is `unsubscribed`, and the delivery's `unsubscribed_at` is set.
  - `it('changes a subscriber\'s areas from the signed page')`.
  - `it('does not let a pending or unsubscribed address change areas')`.
  - `it('marks the areas page noindex')`.
  - `it('lists /newsletter in the sitemap')`.
  - The existing signup tests stay green, unchanged.
- [ ] **Step 2: Run to fail** — `--filter='SubscriberLinks|Signup|Sitemap'` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS.
- [ ] **Step 5: Commit** — `feat(newsletter): change your areas, one-click unsubscribe, and signed links that reveal nothing`

---

### Task 7: Sending (batches, rate, stop, test send)

**Files:**
- Create: `app/Orchestrators/SendIssueOrchestrator.php`, `app/Jobs/SendNewsletterBatchJob.php`, `app/Actions/NewsletterDelivery/SendToSubscriberAction.php`.
- Create: `app/Actions/NewsletterIssue/{PauseIssueAction,ResumeIssueAction,StopIssueAction,FinishIssueAction}.php`, `app/Actions/NewsletterIssue/SendTestAction.php`, `app/Console/Commands/NewsletterSendCommand.php`.
- Modify: `NewsletterIssueMail::headers()` (SES headers), `SubscriberRepository` (`confirmedIdsAfter(int $afterId, int $limit): list<int>`).
- Test: `tests/Feature/Newsletter/SendIssueTest.php`.

**Interfaces:**
- Produces: `SendIssueOrchestrator::start(NewsletterIssue $issue): void`:
  - it refuses (`DomainException`) unless the issue is `built`;
  - it sets `sending` and `send_started_at`;
  - it dispatches the first `SendNewsletterBatchJob($issueId, afterSubscriberId: 0)`.
- Produces: `SendNewsletterBatchJob`:
  - it reloads the issue and returns at once unless it's `sending` (that's how Stop works);
  - it takes the next `batch_size` confirmed subscriber ids after `afterSubscriberId`;
  - for each, it calls `SendToSubscriberAction` and sleeps `1 / rate_per_second` seconds between sends (`Sleep`, faked in tests);
  - it then dispatches the next batch, or calls `FinishIssueAction` when there are none.
- Produces: `SendToSubscriberAction::execute(NewsletterIssue $issue, Subscriber $subscriber): ?NewsletterDelivery`:
  - it skips (returns null) a subscriber that is no longer confirmed (Review Focus 2) or already has a delivery for this issue (idempotent);
  - otherwise it creates the delivery first, with a token and the subscriber's current areas;
  - it composes with `TrackedLinks` and sends with `Mail::mailer(config('lec.newsletter.mailer'))->to($email)->send(...)`;
  - it sets `sent`, or `failed` on a transport exception, which is logged and not rethrown.
- Produces: SES headers on the email: `X-SES-CONFIGURATION-SET: {configuration_set}` (when set) and `X-SES-MESSAGE-TAGS: delivery={token}`.
- Produces: `PauseIssueAction` (`built` → `paused`) and `ResumeIssueAction` (`paused` → `built`). Both refuse other states.
- Produces: `StopIssueAction` (`sending` → `stopped`): batches already queued see the state and stop.
- Produces: `FinishIssueAction` (`sending` → `sent`, `sent_at`).
- Produces: `SendTestAction::execute(NewsletterIssue $issue, Area $home, list<Area> $extras, string $to): void`. It sends through the newsletter mailer with `DirectLinks`, writes no delivery, and puts "[Test] " before the subject.
- Produces: `lec:newsletter:send {--week=}`: it starts the send of a `built` issue, for manual use. The automatic flow is Task 8.

- [ ] **Step 1: Write the failing tests**, with `Mail::fake()` and `Queue` sync:
  - `it('sends one email to each confirmed subscriber and none to the rest')`: 3 confirmed, 1 pending and 1 unsubscribed give 3 mails and 3 deliveries.
  - `it('uses the areas a subscriber has when the batch runs')` (Review Focus 2): change the areas after `start` and before the job runs. The mail has the new extra block, and the delivery stores the new areas.
  - `it('never sends a second copy when a batch runs again')`.
  - `it('stops the remaining batches once the owner stops the issue')`: with `batch_size` 2 and 5 subscribers, stop after the first job, which sends 2 and ends `stopped`.
  - `it('sends a test to the owner without a delivery row, marked [Test]')`.
  - `it('carries the unsubscribe and SES headers')`: `List-Unsubscribe-Post` is `List-Unsubscribe=One-Click`, and `X-SES-MESSAGE-TAGS` is `delivery={token}`.
  - `it('marks a failed send and goes on')`: the transport throws for one address, which gives one `failed` and the others `sent`.
- [ ] **Step 2: Run to fail** — `--filter=SendIssue` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS. Restart `worker scheduler`.
- [ ] **Step 5: Commit** — `feat(newsletter): sending in throttled batches, with stop and test sends`

---

### Task 8: The schedule: build, preview, send, catch up, skip

**Files:**
- Create: `app/Orchestrators/NewsletterTick.php`, `app/Console/Commands/NewsletterRunCommand.php`, `app/Notifications/{NewsletterPreviewReady,NewsletterSkipped}.php`, `app/Actions/NewsletterIssue/SkipIssueAction.php`, `app/Services/Newsletter/IssuePreviewUrl.php`.
- Create: `app/Http/Controllers/Site/NewsletterPreviewController.php` and its route.
- Modify: `routes/console.php`, `app/Repositories/UserRepository.php` (`owner(): ?User`).
- Test: `tests/Feature/Newsletter/NewsletterTickTest.php`, `tests/Feature/Newsletter/PreviewTest.php`.

**Interfaces:**
- Produces: `IssuePreviewUrl::for(NewsletterIssue $issue, Area $home, list<int> $extraIds): string`, a temporary signed route `newsletter.preview` (`/preview/newsletter/{issue}?home=&extras[]=`), valid for 7 days. It follows `PagePreviewUrl`.
  - The controller renders `NewsletterIssueMail` with `DirectLinks` as an HTML page, with `noindex` headers.
- Produces: `NewsletterTick::run(CarbonImmutable $now): void`. It does nothing unless `newsletter.on` is set. For `$week = NewsletterWeek::upcoming($now)`, it applies the first rule that matches:
  1. `$now` ≥ `catchUpUntil()`, and the issue isn't `sending`, `sent`, `stopped` or `skipped`: `SkipIssueAction`.
     - The reason is "Paused by you" if it was paused. Otherwise it's "Not sent by Thursday noon", and the owner gets `NewsletterSkipped`.
  2. `$now` ≥ `sendAt(send_time)`, and the issue is `draft` or missing: build, set `sent_without_preview`, mail the owner `NewsletterPreviewReady` with the flag, and start sending.
  3. `$now` ≥ `sendAt(send_time)`, and the issue is `built`: start sending.
  4. `$now` ≥ `buildAt(build_time)`, and the issue is `draft` or missing: build, and mail the owner `NewsletterPreviewReady`.
  - Each rule runs at most once per issue, because the status changes. Overlapping ticks are prevented with `withoutOverlapping()` and an atomic status update (`where status = …`).
- Produces: `NewsletterPreviewReady`, sent through the default mailer to the owner:
  - subject "Thursday's newsletter is ready: preview it";
  - one line per area with its event count and a preview link;
  - the line "It sends Thursday at {time} unless you pause it.";
  - a button to the issue's dashboard page.
  - With `sent_without_preview`, the subject is "Thursday's newsletter went out without a preview", and the line explains why.
- Produces: `NewsletterSkipped`, with the subject "This week's newsletter was not sent" and the reason.
- Produces: in `routes/console.php`, `Schedule::command('lec:newsletter:run')->everyMinute()->withoutOverlapping()`.

- [ ] **Step 1: Write the failing tests**, using `travelTo` for each case and the default times:
  - Wednesday 11:59 does nothing; Wednesday 12:00 builds, and the owner gets the preview mail.
  - Thursday 06:00 starts sending a `built` issue.
  - **Late switch-on:** the newsletter is switched on Thursday 08:00 with no build. The tick builds, sends and flags `sent_without_preview`, and the owner's mail says so.
  - A scheduler that was down from 05:00 to 09:30 Thursday catches up at 09:30.
  - Thursday 12:00 with a `built` issue that never started gives `skipped`, "Not sent by Thursday noon", and `NewsletterSkipped`.
  - A paused issue at noon gives `skipped`, "Paused by you", and no mail.
  - A second tick at the same minute changes nothing.
  - With `newsletter.on` off, nothing happens.
  - `PreviewTest`:
    - the signed preview renders the home area plus a chosen extra;
    - a tampered signature answers 403;
    - the page has no tracking pixel.
- [ ] **Step 2: Run to fail** — `--filter='NewsletterTick|Preview'` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS. Restart `worker scheduler`.
- [ ] **Step 5: Commit** — `feat(newsletter): the weekly schedule, owner previews and catch-up`

---

### Task 9: SES reports through SNS: bounces, complaints, deliveries

**Files:**
- Create: migration `2026_12_24_200300_add_suppression_to_subscribers`.
- Create: `app/Enums/SuppressionReason.php`, `app/Services/Newsletter/SnsMessageVerifier.php`, `app/Actions/Subscriber/{SuppressSubscriberAction,RecordSesEventAction}.php`, `app/Http/Controllers/Site/SesReportController.php`.
- Modify: `SubscriberStatus` (adds `suppressed`, "Suppressed"), `Subscriber`, `SubscribeAction` (treats `suppressed` like `unsubscribed`), the Subscribers list (status badge and a "Reason" column), `bootstrap/app.php` (CSRF exempt `newsletter/ses`), `routes/site.php`.
- Test: `tests/Feature/Newsletter/SesReportTest.php`, `tests/Unit/Newsletter/SnsMessageVerifierTest.php`, `tests/Fixtures/sns/*.json`.

**Interfaces:**
- Produces: on `subscribers`: `suppressed_at` (TIMESTAMP, nullable), `suppressed_reason` (VARCHAR(32), nullable) and `soft_bounce_count` (UNSIGNED SMALLINT, default 0).
  - `SuppressionReason`: `hard_bounce` "Address doesn't exist", `complaint` "Marked as spam", `soft_bounces` "Kept bouncing".
- Produces: `SnsMessageVerifier::verify(array $message): bool`. It's true only when all of these hold:
  - `SigningCertURL` is https with a host matching `/^sns\.[a-z0-9-]+\.amazonaws\.com$/`;
  - `TopicArn` equals `config('lec.newsletter.sns_topic_arn')`;
  - the signature checks against the certificate's public key over the canonical string for the message's `Type`: SignatureVersion `1` is SHA1 and `2` is SHA256, with AWS's field order for Notification and for SubscriptionConfirmation;
  - the certificate is fetched through the HTTP client and cached for 1 day by URL.
- Produces: `POST /newsletter/ses` → `newsletter.ses`, CSRF exempt and throttled at 600 a minute:
  - The body is JSON (SNS sends `text/plain`).
  - If the message fails verification, it answers 403.
  - A `SubscriptionConfirmation` is confirmed with an HTTP GET of `SubscribeURL`, after checking that its host matches the same pattern.
  - A `Notification` passes `Message`, decoded, to `RecordSesEventAction`.
  - The answer is 200 otherwise.
- Produces: `RecordSesEventAction::execute(array $event): void`. It reads `eventType` and `mail.tags.delivery[0]` (the token):
  - `Delivery`: `delivered_at`, and `soft_bounce_count` back to 0. It never changes a `bounced` or `complained` status (Review Focus 5).
  - `Bounce` with `bounceType` `Permanent`: the delivery becomes `bounced`, and the subscriber is suppressed with `hard_bounce`.
  - `Bounce` with `bounceType` `Transient` or `Undetermined`: the delivery becomes `soft_bounced`, and the count goes up; at 3 the subscriber is suppressed with `soft_bounces`.
  - `Complaint`: the delivery becomes `complained`, and the subscriber is suppressed with `complaint`.
  - An unknown token, or a message seen before (keyed by the SNS `MessageId`, cached for 7 days), changes nothing.
- Produces: `SuppressSubscriberAction::execute(Subscriber $s, SuppressionReason $reason): Subscriber`: status `suppressed`, with `suppressed_at` and the reason. It's idempotent.

- [ ] **Step 1: Write the failing tests.** In `beforeEach`, make a throwaway key and self-signed certificate with `openssl_pkey_new` and `openssl_csr_sign`, fake `Http` for the certificate URL, and sign the fixture messages.
  - `it('accepts a correctly signed notification, version 1 and 2')`.
  - `it('refuses a wrong signature, another topic, or a certificate outside amazonaws.com')`.
  - `it('confirms the SNS subscription')`: `Http::assertSent` to the `SubscribeURL`.
  - `it('suppresses on a hard bounce and on a complaint')`.
  - `it('suppresses after three soft bounces in a row, and a delivery resets the count')`.
  - `it('ignores a repeated message and a Delivery after a Bounce')` (Review Focus 5).
  - `it('lets a suppressed address sign up again through the confirmation email')`.
  - `it('shows the suppression reason in the subscribers list')`.
- [ ] **Step 2: Run to fail** — `--filter='SesReport|SnsMessageVerifier'` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS.
- [ ] **Step 5: Commit** — `feat(newsletter): bounces and complaints from SES keep the list clean`

---

### Task 10: The dashboard: issues, notes, preview, pause and numbers

**Files:**
- Create: `app/Filament/Admin/Resources/NewsletterIssues/NewsletterIssueResource.php`, its `Pages/ListNewsletterIssues.php` and `Pages/EditNewsletterIssue.php`, and its schemas.
- Create: `app/Actions/NewsletterIssue/SaveIssueAction.php`.
- Test: `tests/Feature/Admin/NewsletterIssueResourceTest.php`.

**Interfaces:**
- Produces: the navigation item "Issues", in group "Newsletter", icon `Heroicon::OutlinedNewspaper`, sorted above "Subscribers".
- Produces: the list:
  - the columns Thursday (`sends_on`, "Thu, Jan 7, 2027"), Status (badge with the `IssueStatus` label), Sent, Opened ("~{n}"), Clicked, Unsubscribed and Bounced;
  - upcoming first, then past, newest first;
  - a header action "Plan a week" (a date picker restricted to future Thursdays), which calls `OpenIssueAction` and opens the edit page.
- Produces: the edit page:
  - **Notes and subject:** "Note for everyone" (RichEditor: bold, italic, link, bullet and numbered lists) with a `MediaPicker` photo. Then, per area, a section "{Area}" with its note, its photo and "Pin a place to try" (a search select over listed places in the area's towns). Then "Subject (optional)", with the helper "Leave empty for the automatic subject. {area} becomes the reader's home area."
  - **Saving:** `SaveIssueAction::execute(NewsletterIssue $issue, array $data): NewsletterIssue` purifies notes through `HtmlSanitizer::clean()`. It refuses changes once the issue is `sending` or later; the form is then read-only.
  - **Preview:** a select "Home area" plus "Add extra areas" checkboxes, and an `<iframe>` of `IssuePreviewUrl::for(...)` that updates on change. Above it, "Built {Wed 12:00 pm}" or "Not built yet. It builds Wednesday at {time}."
  - **Header actions, each shown only in the states where its Action accepts:**
    - "Pause this week" and "Resume";
    - "Stop sending" (with a confirmation modal);
    - "Rebuild", which calls `BuildIssueAction`;
    - "Send me a test", which calls `SendTestAction` to the owner's email with the previewed areas.
  - **After sending:** a "Numbers" section with `IssueStats`: sent, delivered, opened ("approximate"), clicked, unsubscribed, bounced, complained, and the top 10 links.
- Produces: once a note, pin or subject is saved, the preview shows it at once. The picks are not rebuilt.

- [ ] **Step 1: Write the failing tests** (Livewire):
  - `it('lists issues with their status and numbers')`;
  - `it('saves notes for everyone and per area, cleaned')`: a `<script>` is removed;
  - `it('pins a place and shows it in the preview without a rebuild')`;
  - `it('pauses, resumes and stops through the header actions in the right states only')`;
  - `it('sends the owner a test of the previewed areas')`;
  - `it('locks the form once the issue is sending')`;
  - `it('refuses a member')`, with 403.
- [ ] **Step 2: Run to fail** — `--filter=NewsletterIssueResource` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block.
- [ ] **Step 4: Run to pass**, then the suite, Pint and Larastan → PASS.
- [ ] **Step 5: Manual check** at `http://localhost:8110/admin`:
  - plan next week, write two notes, pin a place;
  - see the preview at 1366 px with Destin plus Pensacola;
  - pause and resume.
- [ ] **Step 6: Commit** — `feat(newsletter): the issues dashboard with notes, preview and numbers`

---

### Task 11: Launch check, docs, browser suite and the gate

**Files:**
- Modify: `app/Services/Launch/LaunchCheck.php`, `app/Actions/Page/InstallLegalPagesAction.php` (one privacy sentence), `docs/runbook.md`, `docs/launch-checklist.md`, `app/Console/Commands/BrowserSeedCommand.php` and the actions it calls, `tests/Browser/newsletter.spec.ts`, `tests/Browser/admin.spec.ts`.
- Create: `docs/manual-testing/2026-12-phase2.md`, `docs/superpowers/deferred/2026-12-phase2-minors.md`.
- Test: `tests/Feature/Launch/LaunchCheckTest.php` (or the existing file), `tests/Feature/Content/LegalPagesTest.php`.

**Interfaces:**
- Produces: `LaunchCheck::newsletter()`:
  - ❌ "Newsletter" when `newsletter.on` is set and the postal address is empty, `lec.newsletter.mailer` is `log`, or `sns_topic_arn` is empty, naming what's missing;
  - ⚠️ "Newsletter is off" while `newsletter.on` is off;
  - ⚠️ "No SES reports yet" when an issue was sent more than an hour ago and none of its deliveries has a `delivered_at` or `bounced_at`.
- Produces: the privacy starter text gains, under the newsletter part: "Our newsletter counts opens with a small image and counts clicks on its links, to learn what readers find useful. You can unsubscribe from any issue with one click." The installer keeps owner edits, so existing pages are untouched. That's why the deferred file reminds the owner.
- Produces: in `lec:browser:seed`:
  - a confirmed subscriber `e2e-reader@example.test` (Destin plus Pensacola);
  - a built issue for the coming Thursday, with a note;
  - its relative signed change-areas path, written to `storage/app/e2e/newsletter-areas-path.txt`, which the Playwright container reads from `/work/storage/app/e2e/`.
- Produces: Playwright specs:
  - `newsletter.spec.ts` opens the change-areas page at both widths, changes the extras, sees "Saved. Your next issue uses these areas.", and has no serious or critical axe violations.
  - `admin.spec.ts` opens Newsletter → Issues → the seeded issue and sees the preview iframe with "From the editor".
  - The change-areas page is `noindex`, like the confirm and unsubscribe pages, so it isn't in the Lighthouse list. A noindex page fails Lighthouse's SEO audit by design.
- Produces: `docs/runbook.md` gets a section "Newsletter through Amazon SES":
  1. Create the AWS account, in region us-east-1.
  2. In SES, verify the domain `news.liveemeraldcoast.com`: add the three Easy DKIM CNAMEs, a custom MAIL FROM `bounce.news.liveemeraldcoast.com` (MX and SPF TXT), and DMARC `_dmarc.news…` `v=DMARC1; p=none; rua=mailto:{owner}`.
  3. Create the SMTP credentials and put `LEC_NEWSLETTER_*` in the server's `.env`.
  4. Create the configuration set `lec-newsletter`, with an SNS event destination for Delivery, Bounce and Complaint, and a topic subscribed over HTTPS to `https://liveemeraldcoast.com/newsletter/ses`. The site confirms the subscription itself.
  5. Request production access. The runbook includes this text to paste: "LiveEmeraldCoast.com sends one weekly local-events newsletter to people who signed up on our website and confirmed their address by email (double opt-in). Every issue has a one-click unsubscribe link and header. Bounces and complaints are processed automatically through SNS and those addresses are never mailed again."
  6. Set the postal address in Settings → Newsletter, then switch the newsletter on.
  - `docs/launch-checklist.md` gets a matching item in "Accounts and keys", and "Own ads" lists the two newsletter slots.

- [ ] **Step 1: Write the failing tests**
  - The launch check cases: on with no address gives ❌ naming "postal address"; off gives ⚠️; all set gives ✅.
  - The privacy sentence in a fresh install.
  - The Playwright specs above.
- [ ] **Step 2: Run to fail**: `docker compose exec app php artisan test --compact --filter='LaunchCheck|LegalPages'`, then `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test newsletter admin` → FAIL.
- [ ] **Step 3: Implement** the Interfaces block and the docs.
- [ ] **Step 4: The gate.** All of these must pass:
  - `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95`
  - `docker compose exec app vendor/bin/phpstan analyse`
  - `docker compose exec app vendor/bin/pint --test`
  - `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test`
  - `docker compose --profile e2e run --rm playwright npm run lighthouse`
- [ ] **Step 5: Manual check**, following `docs/manual-testing/2026-12-phase2.md`, which this step writes:
  - switch the newsletter on and set the times a few minutes ahead;
  - watch the build, then the preview mail in `storage/logs/laravel.log`;
  - watch the send to the seeded subscribers in the log;
  - follow a logged click link from the host and see it counted;
  - post a one-click unsubscribe with `curl` and see the subscriber unsubscribed;
  - check the numbers on the issue page.
- [ ] **Step 6: Write `docs/superpowers/deferred/2026-12-phase2-minors.md`** with the review leftovers and these owner tasks:
  - the AWS and SES steps;
  - the postal address;
  - own ads for both newsletter slots;
  - adding the privacy sentence if the privacy page was edited;
  - outlook beaches per area if the default isn't right.
- [ ] **Step 7: Commit** — `feat(newsletter): launch check, runbook, browser suite and the Phase 2 gate`
