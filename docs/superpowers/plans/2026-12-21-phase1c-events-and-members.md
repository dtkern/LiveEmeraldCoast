# Phase 1C — Events and Members Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The coast's events come in by themselves from Ticketmaster and six public calendar feeds. The same event from two sources is listed once, and past events drop off. Every event has its own page. Each town has a "This weekend in [town]" page, and town, area and beach pages carry an "Events in this area" section. Visitors can open a free member account to share events and photos of towns and beaches. Submissions go to the owner's review queue unless the member is trusted. Approved photos fill each page's gallery, and the owner can make one the page's main photo.

**Architecture:**
- **Imports:** events use the 1B import framework (`Importer`, `RunImportAction`, Data feeds). Each source turns its answer into `EventData` DTOs, and one `EventSync` does the rest: horizon, town, owner locks, hiding what went missing, and the guard against empty answers. `MarkDuplicateEventsAction` then folds matching events into one canonical record.
- **Members:** members use a second Filament panel at `/account` with sign-up, email verification, password reset and profile. Their submissions are `events` rows with a review status, and `gallery_photos` rows on a town or a beach. The owner reviews both in the dashboard.
- **Public pages:** they follow the 1B pattern, with thin controllers, `SeoMetaBuilder`, `JsonLdBuilder`, a sitemap source, live sections and automatic sections.

**Tech Stack:** PHP 8.4, Laravel 13, Filament 5 (two panels), MySQL 8.4, Blade, Tailwind CSS 4 (Vite), Alpine, Leaflet 1.9, Pest 4, Playwright + `@axe-core/playwright`, Pint, Larastan level 6, Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md`. The sections this plan implements:
- 6.1, "Every place, beach, event and activity has a location (lat/lng) and a town"
- 6.2, the Events row, "Pictures" item 2, "Provider accounts" and "Rules for every import"
- 6.3, "Every item has its own page" and "This weekend in [town]"
- 6.4, live sections and structured data `Event`
- 6.5, accounts and submissions
- 6.9, approval queues and the members list

Earlier plans, whose Interfaces blocks describe the code this plan extends:
- `docs/superpowers/plans/2026-12-19-phase1a-foundation.md`
- `docs/superpowers/plans/2026-12-21-phase1b-beaches-and-conditions.md`

**Source research (2026-12-21):**
- **Ticketmaster Discovery API v2** (developer.ticketmaster.com reference, getting-started and terms pages):
  - Endpoint: `GET https://app.ticketmaster.com/discovery/v2/events.json?apikey=…`.
  - Location: `geoPoint` takes a geohash; `latlong` is deprecated.
  - Paging: `size * page < 1000`.
  - Limits: 5000 calls a day; the docs give 2 or 5 per second, so plan for 2.
  - Errors: an invalid key answers HTTP 401 with `"faultstring":"Invalid ApiKey"`, and the quota answers HTTP 429.
  - Venue: `_embedded.venues[]` sits inside each event.
  - Status: `dates.status.code` is one of `onsale|offsale|canceled|postponed|rescheduled`.
  - Time not set: an event with `timeTBA: true` has only `dates.start.localDate`.
  - Coordinates come as strings.
  - The key is free and instant; the owner has none yet.
  - The fixtures under `tests/Fixtures/http/ticketmaster/` follow the documented examples, with synthetic ids, names and prices; the empty answer is inferred.
  - The terms allow storing event content only "for reasonable periods": we keep an event until it ends and refresh it twice a day.
  - Images: we hotlink their image URLs and never copy them, because the terms forbid using Ticketmaster "as a generic image hosting service".
- **Calendar feeds**, checked live:
  - Picked, all public with no terms against reuse, and each fetching only paths its `robots.txt` allows:
    - Visit Panama City Beach (RSS)
    - Seaside (WordPress "The Events Calendar" JSON)
    - Mexico Beach (the same JSON, since its robots disallow the iCal export but not the JSON API)
    - Mattie Kelly Arts Center in Niceville (iCal)
    - City of Panama City recreation programs (CivicPlus iCal)
    - University of West Florida (Localist JSON, filtered to public athletics, performances and special events)
  - Not used:
    - Visit South Walton: its terms forbid republishing.
    - Okaloosa County's CalendarWiz: robots disallow it.
    - Destin-FWB CVB, the City of Destin, the Navarre Chamber, Saenger and Panama City Beach city: they block bots (403 or challenge).
    - Visit Pensacola and the Pensacola Beach and Escambia calendars: they publish HTML only.
    - City of Pensacola's iCal: stale since 2014.
    - The library feeds (NWRLS, Santa Rosa County): high-volume story times and closures, and NWRLS mixes Eastern-time branches.
  - **Time zone traps in the picked feeds:** CivicPlus labels Central wall-clock times `TZID=America/New_York`, Seaside labels them `UTC+0`, and Mexico Beach uses a fixed `UTC-5`. These feeds are read as wall-clock times in America/Chicago and the label is ignored. Mattie Kelly and UWF label their times correctly.
  - Trimmed live answers are committed under `tests/Fixtures/http/feeds/`.

## Global Constraints

- Everything in `AGENTS.md` applies:
  - Stack and layering: thin entry points → Action/Service → Repository → Model.
  - Code: `declare(strict_types=1)`, `final` classes, typed everything, PHPDoc over inline comments.
  - Data: `id` BIGINT, UTC storage and `America/Chicago` display, enum columns `VARCHAR(32)` cast to backed enums, lat/lng `DECIMAL(10,7)`, FKs `RESTRICT` unless stated.
  - US English, `lec:*` commands, `LEC_` env prefix.
- "External calls go through `Illuminate\Http\Client`, no vendor SDKs." Every outside call goes through `SourceHttp::client()`. The test suite never touches the network; every importer test fakes HTTP with a fixture.
- Spec 6.2 import rules, verbatim:
  - "An import never overwrites what the owner edited by hand."
  - "Past events drop off listings automatically; items a source stops returning are hidden, not deleted."
  - "The same event from two sources is shown once."
  - "No scraping where terms forbid it."
- Spec 6.5, verbatim:
  - "one free account type for people who submit events and for businesses that advertise."
  - The event form: "title, date and time, venue/town, description, photo, link". "Members the owner marks as **trusted** skip the queue."
  - Photos: "one or several at a time, with an optional caption. Before uploading they confirm the photo is theirs and allow the site to show it; the credit line is their display name … approved photos join that page's gallery, and the owner can promote one to the page's main photo or remove it later. A rejection can carry a short note to the member."
- **Listed event** (the one rule every list, section, sitemap and count uses, `EventRepository::listed()`): `is_visible`, `missing_since` null, `duplicate_of_id` null, `review_status = approved`, `status = scheduled`, and `ends_at >= now()`. Every event has an `ends_at`:
  - When the source gives no end, a timed event ends 2 hours after it starts, and `end_is_estimated` is set.
  - An all-day event ends at 23:59:59 Chicago time of its last day.
- Member content is untrusted:
  - Descriptions are plain text, shown escaped with line breaks.
  - Links must be `http(s)`.
  - Outbound links from member events carry `rel="nofollow ugc noopener"`; imported ones carry `rel="nofollow noopener"`.
- Look: the palette and AA rules from `AGENTS.md`. Both Filament panels use `AdminPanelProvider::primaryPalette()`.
- Credits are shown where the data is shown: "Ticketmaster", "Visit Panama City Beach", "Seaside, Florida", "Mexico Beach Community Development Council", "Mattie Kelly Arts Center", "City of Panama City", "University of West Florida". A member event shows "Shared by {display name}".
- Quality gate when the plan closes:
  - `php -d memory_limit=3G artisan test --parallel --coverage --min=95`
  - `phpstan analyse` (level 6)
  - `pint --test`
  - Playwright at 390 and 1366 px, including the `/account` pages, with no serious or critical axe violations.
  - Never weaken a test to make it pass. Changing an existing test's expected value (counts of automatic sections, registry lists) needs the owner's approval first, as in 1B.
- Commit after every task on the working branch. Messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. After changing PHP that a job runs: `docker compose restart worker scheduler`.

## Review Focus

1. **One member never sees or touches another member's submissions.**
   - What could leak: the `/account` lists, the edit URL of someone else's event (`/account/events/{id}/edit`), and the remove action on someone else's photo.
   - Expected: each is scoped to the signed-in member, and any other id answers 404.
   - Tests in Tasks 8 and 9.
2. **Times land in the coast's time.**
   - A Panama City feed event labeled `TZID=America/New_York:…T170000` is shown at 5:00 PM, not 4:00 PM, and Seaside's `UTC+0` 4:00 PM is shown at 4:00 PM.
   - An all-day event stays on its own date.
   - "This weekend" computed at Thursday 11:30 PM Chicago (already Friday in UTC) is the coming weekend, and at Sunday 11:30 PM it is still the current one.
   - Tests in Tasks 5 and 7.
3. **Nothing unapproved, hidden or over leaks.**
   - Every event that is not listed stays out of `/events`, "This weekend", the sections and the sitemap: pending, rejected, removed, hidden, missing from its source, a duplicate, canceled, postponed or ended.
   - Its page answers 404. The exceptions:
     - A duplicate redirects (301) to its canonical event.
     - An ended, canceled or postponed event keeps a `noindex` page that says so.
   - Test in Task 6.
4. **A feed that answers with nothing or garbage keeps the events on file.**
   - An empty answer from a source with ≥ 5 upcoming events on file fails the run and hides nothing.
   - A body that isn't the expected XML, JSON or iCal throws `SourceException`.
   - Tests in Tasks 4 and 5.
5. **Member text and links cannot harm visitors or the site's search standing.**
   - HTML in a description shows as text.
   - `javascript:` and `data:` links are refused at submission and never linked.
   - Outbound member links carry `rel="nofollow ugc noopener"`.
   - Tests in Tasks 6 and 8.

---

### Task 1: Member accounts and the `/account` area

**Files:**
- Create: migration `add_is_trusted_to_users_table`, which adds `is_trusted` BOOLEAN default false after `is_owner`.
- Create: `app/Providers/Filament/AccountPanelProvider.php`, `app/Filament/Account/Pages/Auth/{Register,EditProfile}.php` and `app/Filament/Account/Pages/Home.php`.
- Create: `app/Actions/User/{RegisterMemberAction,SetMemberTrustAction}.php`.
- Create: `app/Filament/Admin/Resources/Members/MemberResource.php` and `Pages/ListMembers.php`.
- Modify: `app/Models/User.php`, `bootstrap/providers.php`, `app/Repositories/UserRepository.php`, `resources/views/site/partials/footer.blade.php` (the "Member sign in" link) and `database/factories/UserFactory.php` (`trusted()`, `owner()`).
- Test: `tests/Feature/Account/MemberAccountTest.php`, `tests/Feature/Admin/MemberResourceTest.php`.

**Interfaces:**
- Produces: `User` now:
  - It implements `MustVerifyEmail` and has `@property bool $is_trusted` (cast boolean).
  - `canAccessPanel(Panel $panel): bool` returns `$this->is_owner` for `AdminPanelProvider::ID` and true for `AccountPanelProvider::ID`.
  - Its `name` is the member's **display name**: the credit line on their photos and events.
- Produces: `AccountPanelProvider::ID = 'account'`. The panel:
  - Path and identity: path `account`, `brandName('LiveEmeraldCoast')`, colors `['primary' => AdminPanelProvider::primaryPalette()]`.
  - Auth: `login()`, `registration(Register::class)`, `passwordReset()`, `emailVerification()`, `profile(EditProfile::class)`.
  - It discovers resources in `app/Filament/Account/Resources` (Tasks 8 and 9).
  - Navigation item "Back to the site" (url `/`, icon `Heroicon::OutlinedArrowLeft`, sort 99).
  - Home page: `Home`, title "Your account", showing "Thanks for helping keep the coast's guide current." and buttons to share an event or photos (added by Tasks 8 and 9).
- Produces: `Register` and `EditProfile` extend Filament's own auth pages:
  - The name field is labeled "Display name", with the helper "Shown with the events and photos you share." and max 60.
  - `Register::handleRegistration()` calls `RegisterMemberAction`.
- Produces:
  - `RegisterMemberAction::execute(string $name, string $email, string $password): User`, with `is_owner` false and `is_trusted` false.
  - `SetMemberTrustAction::execute(User $member, bool $trusted): User`.
- Produces: `UserRepository::membersQuery(): Builder<User>`, meaning the users who are not the owner.
- Produces: the admin `MemberResource`:
  - Navigation: label "Members", group "Members", icon `Heroicon::OutlinedUserGroup`, sort 10. List only.
  - Columns: Display name, Email, Verified (icon), Trusted (icon), Joined (Chicago date).
  - Record actions "Mark as trusted" / "Remove trust", each through `SetMemberTrustAction`, with the notification "{name} is now trusted: their submissions go live without review." / "{name}'s submissions go to review again.".
  - Task 8 adds an Events count column and Task 9 a Photos count.
- Produces: the footer gets a "Member sign in" link to `filament.account.auth.login`.

- [ ] **Step 1: Write the failing tests**

```php
it('signs a member up and asks them to verify the address', function (): void {
    Notification::fake();
    Livewire::test(Register::class)
        ->fillForm(['name' => 'Sandy Toes', 'email' => 'sandy@example.test', 'password' => 'a-long-password-1', 'passwordConfirmation' => 'a-long-password-1'])
        ->call('register')->assertHasNoFormErrors();
    $member = User::where('email', 'sandy@example.test')->first();
    expect($member)->name->toBe('Sandy Toes')->is_owner->toBeFalse()->is_trusted->toBeFalse();
    Notification::assertSentTo($member, \Filament\Auth\Notifications\VerifyEmail::class);
});

it('keeps an unverified member at the verification prompt', function (): void {
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/account')->assertRedirect('/account/email-verification/prompt');
});

it('lets a member into the account area and never into the dashboard', function (): void {
    $member = User::factory()->create();
    $this->actingAs($member)->get('/account')->assertOk()->assertSee('Your account');
    $this->actingAs($member)->get('/admin')->assertForbidden();
});

it('lists members for the owner and marks one trusted', function (): void {
    $member = User::factory()->create(['name' => 'Sandy Toes']);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListMembers::class)->assertCanSeeTableRecords([$member])
        ->callTableAction('trust', $member)->assertNotified('Sandy Toes is now trusted: their submissions go live without review.');
    expect($member->fresh()->is_trusted)->toBeTrue();
});
```

Also test that the owner row is not listed, and that "Remove trust" clears the flag.

- [ ] **Step 2: Run to verify they fail.** Run `docker compose exec app php artisan test --compact --filter='MemberAccount|MemberResource'`. Expected: FAIL (no panel or route).
- [ ] **Step 3: Implement** the migration, the model change, the panel, the pages, the actions, the resource and the footer link. Run `php artisan migrate`.
- [ ] **Step 4: Run to verify they pass.** Same filter: PASS. Then run the whole suite. The 1A owner tests must stay green, because the owner factory state still verifies the email.
- [ ] **Step 5: Commit.** `git commit -m "feat(members): member accounts, the /account area and the members list"`

---

### Task 2: Events, the listing rule and the owner's Events screen

**Files:**
- Create: migration `create_events_table` with these columns:
  - `id`, `slug` VARCHAR(220) unique, `title` VARCHAR(200), `description` TEXT nullable.
  - Times: `starts_at` and `ends_at` TIMESTAMP, `end_is_estimated` BOOLEAN default false, `is_all_day` BOOLEAN default false, `status` VARCHAR(32) default `scheduled`.
  - Place: `venue_name` VARCHAR(160) nullable, `address` VARCHAR(255) nullable, `town_id` FK restrict, `latitude`/`longitude` DECIMAL(10,7).
  - Links and pictures: `url` VARCHAR(500) nullable, `image_media_id` FK `media` nullable nullOnDelete, `image_url` VARCHAR(500) nullable, `price_text` VARCHAR(80) nullable.
  - Origin: `import_source` VARCHAR(32) nullable, `external_id` VARCHAR(191) nullable, `submitted_by_id` FK `users` nullable restrict.
  - Review: `review_status` VARCHAR(32) default `approved`, `review_note` VARCHAR(500) nullable, `reviewed_at` nullable.
  - State: `is_visible` BOOLEAN default true, `missing_since` nullable, `duplicate_of_id` FK `events` nullable nullOnDelete, `locked_fields` JSON nullable.
  - `SeoColumns::add($table)` and timestamps.
  - Indexes: unique `(import_source, external_id)`, plus `(starts_at)`, `(ends_at)` and `(town_id, starts_at)`.
- Create:
  - Enums `app/Enums/{EventStatus,ReviewStatus,EventOrigin}.php`.
  - `app/Models/Event.php`, `database/factories/EventFactory.php` and `app/Repositories/EventRepository.php`.
  - `app/Support/{EventTimes,EventSlug}.php`.
  - `app/Actions/Event/{SaveEventAction,UnlockEventAction}.php`.
  - `app/Filament/Admin/Resources/Events/EventResource.php` with `Pages/{ListEvents,CreateEvent,EditEvent}.php`.
- Test: `tests/Unit/EventTimesTest.php`, `tests/Feature/Events/EventRepositoryTest.php`, `tests/Feature/Admin/EventResourceTest.php`.

**Interfaces:**
- Produces: the enums:
  - `EventStatus`: `Scheduled = 'scheduled'`, `Postponed = 'postponed'`, `Canceled = 'canceled'`, with `label()` returning "Scheduled", "Postponed" and "Canceled".
  - `ReviewStatus`: `Pending = 'pending'`, `Approved = 'approved'`, `Rejected = 'rejected'`, `Removed = 'removed'`, with `label()` returning "Waiting for review", "Approved", "Not approved" and "Removed". Photos use it too (Task 9).
  - `EventOrigin`: `Owner`, `Member`, `Imported`, with `static of(Event $event): self`. The rule: `import_source` set means Imported, otherwise `submitted_by_id` set means Member, otherwise Owner. `label()` returns "Added by you", "Member" and "Imported".
- Produces: `Event`:
  - Casts: the enums, `import_source` → `ImportSource`, datetimes immutable, `locked_fields` array.
  - Relations: `town`, `image` (Media, `image_media_id`), `submittedBy`, `duplicateOf` and `duplicates`.
  - It implements the 1A `HasSeoFields`.
  - `public const array LOCKABLE = ['title', 'description', 'starts_at', 'ends_at', 'is_all_day', 'status', 'venue_name', 'address', 'town_id', 'latitude', 'longitude', 'url', 'image_url', 'price_text', 'is_visible', 'duplicate_of_id']`.
- Produces: `EventRepository`:
  - `listed(): Builder<Event>`, the Global Constraints rule.
  - `findBySlug(string $slug): ?Event`.
  - `bySourceAndExternalId(ImportSource $source, string $externalId): ?Event`.
  - `upcomingOfSource(ImportSource $source): Collection<int, Event>`, meaning `ends_at >= now()` and `missing_since` null.
  - `listedInTowns(list<int> $townIds, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): Collection<int, Event>`. It returns events overlapping the window, ordered by `starts_at`, with `town` eager-loaded.
  - `paginateListedInTowns(?list<int> $townIds, int $perPage): LengthAwarePaginator`, where null means every town.
  - `pendingCount(): int`, plus `create(array): Event` and `update(Event, array): Event`.
- Produces: `EventTimes`, all in Chicago time:
  - `allDay(CarbonImmutable $localDate, ?CarbonImmutable $localLastDate = null): array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}` returns local 00:00:00 and 23:59:59 as UTC.
  - `endOrEstimate(CarbonImmutable $startsAt, ?CarbonImmutable $endsAt): array{ends_at: CarbonImmutable, end_is_estimated: bool}` uses +2 h when the end is missing or is not after the start.
  - `label(Event $event): string` formats as shown in Step 1.
  - `dayHeading(CarbonImmutable $date): string`, e.g. "Saturday, January 9".
- Produces: `EventSlug::for(string $title, CarbonImmutable $startsAt): string` gives `SlugGenerator::unique("{title} {Y-m-d of the Chicago start date}", fn ($s) => slug taken, 220)`. The slug never changes after creation, so it is not editable.
- Produces: `SaveEventAction::execute(?Event $event, array $data): Event` for the owner.
  - It validates:
    - title required, max 200; starts_at required; ends_at after starts_at when set; town_id is a visible town;
    - lat/lng numeric within -90..90 and -180..180 (defaults: the town's);
    - url through `SafeLink::href` (a non-http(s) URL gives "The link must start with http:// or https://.");
    - status an `EventStatus`; `is_visible` and `duplicate_of_id` (another event).
  - A new event gets the origin Owner, review Approved, and a slug from `EventSlug`.
  - An edit of an **Imported** event adds every changed `LOCKABLE` field to `locked_fields`. A change to `duplicate_of_id` is locked on any event, so the owner's "not the same event" survives `MarkDuplicateEventsAction`.
  - All-day input goes through `EventTimes::allDay`.
  - It dispatches `SiteContentChanged`.
- Produces: `UnlockEventAction::execute(Event $event): Event` sets `locked_fields` to null.
- Produces: the admin `EventResource`:
  - Navigation: label "Events", icon `Heroicon::OutlinedCalendarDays`, sort 30, with a warning badge counting pending events (hidden at 0).
  - Tabs: "Upcoming" (default; `ends_at >= now`), "Waiting for review", "Duplicates" (`duplicate_of_id` set), "Past".
  - Columns: Title, When (`EventTimes::label`), Town, Origin badge, and an Attention badge (the first that applies): "Waiting for review", "Not approved", "Canceled", "Postponed", "Duplicate of {title}", "Hidden", "Missing from source", else grey "OK".
  - Filters: origin, source, town.
  - Form: title; all day; starts at and ends at (DateTimePicker, timezone Chicago); status; venue name; address; town; latitude/longitude; link; image (1A `MediaPicker`); image URL (read only); price; description (Textarea, max 5000); visible; "Duplicate of" (searchable select of other upcoming events); `SeoFieldset`.
  - Header action "Let the import update this again", shown only on locked imported events, through `UnlockEventAction`.
  - Saving goes through `SaveEventAction`.

- [ ] **Step 1: Write the failing tests**

```php
it('labels event times in coast time', function (): void {
    $timed = Event::factory()->make(['starts_at' => '2027-01-11 01:00:00', 'ends_at' => '2027-01-11 03:00:00']);
    $allDay = Event::factory()->make(['is_all_day' => true, 'starts_at' => '2027-04-22 05:00:00', 'ends_at' => '2027-04-26 04:59:59']);
    $estimated = Event::factory()->make(['starts_at' => '2027-01-11 01:00:00', 'ends_at' => '2027-01-11 03:00:00', 'end_is_estimated' => true]);
    expect(EventTimes::label($timed))->toBe('Sun, Jan 10 · 7:00 PM – 9:00 PM')
        ->and(EventTimes::label($allDay))->toBe('Thu, Apr 22 – Sun, Apr 25 · All day')
        ->and(EventTimes::label($estimated))->toBe('Sun, Jan 10 · 7:00 PM');
});

it('lists only approved, visible, scheduled events that are not over', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 05:30', 'UTC'));   // 11:30 PM Dec 21 in Chicago
    $listed = Event::factory()->create(['title' => 'Listed']);
    $today = Event::factory()->allDayOn('2026-12-21')->create(['title' => 'All day today']);
    Event::factory()->pending()->create(); Event::factory()->create(['review_status' => ReviewStatus::Rejected]);
    Event::factory()->create(['is_visible' => false]); Event::factory()->create(['missing_since' => now()]);
    Event::factory()->create(['status' => EventStatus::Canceled]); Event::factory()->create(['status' => EventStatus::Postponed]);
    Event::factory()->create(['duplicate_of_id' => $listed->id]);
    Event::factory()->create(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHours(3)]);
    expect(app(EventRepository::class)->listed()->pluck('title')->sort()->values()->all())->toBe(['All day today', 'Listed']);
});

it('lets the owner add an event and locks what they change on an imported one', function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(CreateEvent::class)->fillForm(['title' => 'Sunset Concert', 'starts_at' => '2027-01-15 18:00', 'town_id' => Town::where('slug', 'destin')->value('id')])
        ->call('create')->assertHasNoFormErrors();
    expect(Event::where('title', 'Sunset Concert')->first())->slug->toBe('sunset-concert-2027-01-15')
        ->starts_at->toDateTimeString()->toBe('2027-01-16 00:00:00')->latitude->toBe('30.3935000');
    $imported = Event::factory()->imported(ImportSource::Ticketmaster)->create();
    Livewire::test(EditEvent::class, ['record' => $imported->id])->fillForm(['title' => 'Better title'])->call('save');
    expect($imported->fresh()->locked_fields)->toBe(['title']);
    Livewire::test(EditEvent::class, ['record' => $imported->id])->callAction('unlock');
    expect($imported->fresh()->locked_fields)->toBeNull();
});
```

Factory states: `pending()`, `imported(ImportSource $source)`, `allDayOn(string $date)`, `ofMember(User $member)`. The default is an approved owner event in a factory town, starting tomorrow 7 PM Chicago and ending 2 h later.

- [ ] **Step 2: Run to verify they fail.** `--filter='EventTimes|EventRepository|EventResource'`: FAIL.
- [ ] **Step 3: Implement** the migration, enums, model, factory, repository, support classes, actions and resource.
- [ ] **Step 4: Run to verify they pass.** Same filter: PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(events): events, the listing rule and the owner's Events screen"`

---

### Task 3: Duplicate matching

**Files:**
- Create: `app/Services/Events/EventMatcher.php`, `app/Actions/Event/MarkDuplicateEventsAction.php`
- Test: `tests/Unit/EventMatcherTest.php`, `tests/Feature/Events/MarkDuplicateEventsActionTest.php`

**Interfaces:**
- Consumes: `Event`, `EventOrigin`, `EventRepository`, `Distance::miles`.
- Produces: `EventMatcher::tokens(string $title): list<string>`.
  1. HTML entities are decoded, the text is ASCII-folded (`Str::ascii`) and lowercased.
  2. It is split on anything that is not a letter or digit.
  3. Dropped: tokens of 1 character, 4-digit years `19xx`/`20xx`, and the stopwords `the a an and at of in on with for by to live presents featuring feat ft`.
  4. The result is unique and sorted.
- Produces: `EventMatcher::isSameEvent(Event $a, Event $b): bool`. It is true when all of these hold:
  1. **Same Chicago start date.**
  2. **Same place:** the same `town_id`, or coordinates within **1 mile**.
  3. **Same title:** the token sets are equal, or their Jaccard similarity is ≥ 0.6, or the smaller set has ≥ 2 tokens and is a subset of the larger one.
  4. **Same time:** when neither is all-day, the start times are ≤ 60 minutes apart.
- Produces: `MarkDuplicateEventsAction::execute(): int`.
  - **Scope:** upcoming events (`ends_at >= now`) that are visible, approved, not missing, and not `status = canceled`.
  - **Grouping:** by Chicago start date. Matching pairs join one group (union-find).
  - **Canonical:** the member of the group with the highest rank wins (Owner 4, Member 3, Imported Ticketmaster 2, other Imported 1). A tie goes to the lowest id.
  - **Marking:** every other member gets `duplicate_of_id = canonical id`. An event in no group gets null.
  - **Locks:** an event whose `locked_fields` contains `duplicate_of_id` keeps its value, and never becomes another's canonical against its lock.
  - **Return value:** how many events are marked. Running it twice gives the same state.
  - When anything changed, it dispatches `SiteContentChanged`.
  - `EventSync` (Task 4), approvals and member submissions (Task 8) call it.

- [ ] **Step 1: Write the failing tests**

```php
dataset('pairs', [
    'subtitle added' => ['MYSTIC PIZZA The Musical', '19:00', 'Mystic Pizza: The Musical (Touring Production)', '19:00', true],
    'year in one title' => ['30A Songwriters Festival', 'all-day', '30A Songwriters Festival 2027', 'all-day', true],
    'two shows the same day' => ['The Magic School Bus – Lost in the Solar System', '09:45', 'The Magic School Bus – Lost in the Solar System', '11:30', false],
    'different events' => ['Blue Angels Homecoming Air Show', '10:00', 'Blue Angels Practice', '10:00', false],
]);

it('tells the same event from a different one', function (string $titleA, string $timeA, string $titleB, string $timeB, bool $same): void {
    $town = Town::factory()->make(['id' => 1]);
    $a = eventAt($titleA, '2027-01-10', $timeA, $town); $b = eventAt($titleB, '2027-01-10', $timeB, $town);
    expect(app(EventMatcher::class)->isSameEvent($a, $b))->toBe($same);
})->with('pairs');

it('never matches events in towns miles apart', function (): void { /* "Farmers Market" in Mexico Beach and in Destin, same day and time → false */ });

it('keeps the member event and folds the imported copy into it', function (): void {
    $member = Event::factory()->ofMember(User::factory()->create())->create(['title' => 'Mystic Pizza the Musical']);
    $imported = Event::factory()->imported(ImportSource::EventsMattieKelly)->create(['title' => 'MYSTIC PIZZA The Musical', 'town_id' => $member->town_id, 'starts_at' => $member->starts_at, 'ends_at' => $member->ends_at]);
    expect(app(MarkDuplicateEventsAction::class)->execute())->toBe(1)
        ->and($imported->fresh()->duplicate_of_id)->toBe($member->id)
        ->and(app(MarkDuplicateEventsAction::class)->execute())->toBe(1);   // idempotent
});

it('respects the owner saying two events are not the same', function (): void { /* lock duplicate_of_id = null on $imported via SaveEventAction → stays null after execute() */ });
```

`eventAt(string $title, string $date, string $time, Town $town): Event` is an unsaved factory model ('all-day' builds an all-day event). It goes in `tests/Pest.php`.

- [ ] **Step 2: Run to verify they fail.** `--filter='EventMatcher|MarkDuplicateEvents'`: FAIL.
- [ ] **Step 3: Implement** both classes.
- [ ] **Step 4: Run to verify they pass.** Same filter: PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(events): duplicate matching across sources"`

---

### Task 4: The event import pipeline and Ticketmaster

**Files:**
- Create: `app/Data/EventData.php`, `app/Support/{PlainText,Geohash}.php` and `app/Services/Events/{TownResolver,EventSync}.php`.
- Create: `app/Services/Sources/Events/{TicketmasterClient,TicketmasterImporter}.php` and `config/lec/events.php`.
- Modify:
  - `app/Enums/ImportSource.php` (+ `Ticketmaster = 'ticketmaster'`) and `config/lec/sources.php` (its entry).
  - `app/Services/Sources/SourceHealth.php` (a disabled source).
  - `app/Providers/AppServiceProvider.php` (tag the importer).
  - `.env.example` (`LEC_TICKETMASTER_KEY=`) and `.env.testing` (`LEC_TICKETMASTER_KEY=test-key`).
  - `config/queue.php` and `compose.yml`, for deferred 1B minor 7: database `retry_after` default `env('DB_QUEUE_RETRY_AFTER', 660)`, and the worker runs `--timeout=620`.
- Test: `tests/Unit/{PlainTextTest,GeohashTest}.php`, `tests/Feature/Events/{TownResolverTest,EventSyncTest}.php`, `tests/Feature/Sources/TicketmasterImporterTest.php` and `tests/Feature/Sources/SourceHealthTest.php` (extend), plus `tests/Feature/Sources/QueueLimitsTest.php`.

**Interfaces:**
- Produces: `EventData(string $externalId, string $title, ?string $description, CarbonImmutable $startsAt, ?CarbonImmutable $endsAt, bool $isAllDay, EventStatus $status = EventStatus::Scheduled, ?string $venueName = null, ?string $address = null, ?string $city = null, ?float $latitude = null, ?float $longitude = null, ?string $url = null, ?string $imageUrl = null, ?string $priceText = null, list<string> $categories = [])`.
  - Times are UTC.
  - An all-day event carries Chicago midnight of its first day in `startsAt`, and the midnight of its last day, or null, in `endsAt`.
- Produces: `PlainText::fromHtml(?string $html, int $max = 5000): ?string`.
  - Line breaks: `<br>`, `</p>`, `</li>`, `</div>` and `</h1-6>` become line breaks.
  - Clean-up: tags are stripped, entities decoded (`ENT_QUOTES | ENT_HTML5`), and spaces collapsed within each line.
  - Lines and length: at most one blank line in a row; trimmed; empty gives null; longer than `$max` is cut at a word boundary and ends with "…".
  - `PlainText::line(?string $text, int $max)` is the same thing on one line, for titles and venues.
- Produces: `Geohash::encode(float $latitude, float $longitude, int $precision = 9): string`.
- Produces: `config/lec/events.php`:
  - `horizon_days` 180 and `town_max_miles` 12.
  - `ticketmaster`: `key` env `LEC_TICKETMASTER_KEY`, `center` `[30.3935, -86.4958]` (Destin; 75 miles reaches Mexico Beach at 71 and Perdido Key at 59), `radius_miles` 75, `page_size` 200, `page_delay_ms` 600 (0 under `testing`).
  - `members`: `daily_event_limit` 10, `daily_photo_limit` 30, `photos_per_upload` 10 (Tasks 8 and 9).
- Produces: `TownResolver::resolve(EventData $event, ?string $defaultTownSlug): ?Town` tries these rules in order:
  1. The venue name contains a visible town's name, longest names first, so "Panama City Beach" beats "Panama City" (case-insensitive, whole words).
  2. The city equals a town's name.
  3. The address contains a town's name.
  4. The coordinates' nearest visible town is within `town_max_miles`.
  5. The default town.
  6. Otherwise null.
- Produces: `EventSync::sync(ImportSource $source, list<EventData> $incoming, ?string $defaultTownSlug = null, list<string> $warnings = []): ImportResult`. The `$warnings` from the reader or client come first in the result's warnings. The steps:
  1. **Filter:** drop events whose end (or start, when there is no end) is before now, or that start after now + `horizon_days`. Drop repeated `externalId`s, keeping the first.
  2. **Guard:** when nothing remains and the source has ≥ 5 events in `upcomingOfSource`, throw `SourceException` with "{label}: returned no upcoming events; keeping the {n} on file. Nothing was changed."
  3. **Town:** `TownResolver`. When it finds none, warn "Skipped "{title}": not on the coast." Warnings are capped at 20, and the last one reads "…and {n} more skipped.".
  4. **Upsert** by `(source, externalId)`. Each event gets these values:
     - title: `PlainText::line(…, 200)`; description: `PlainText::fromHtml`.
     - times through `EventTimes` (all-day → `allDay`; timed → `endOrEstimate`).
     - lat/lng from the event, else from the town.
     - url and image URL only when `SafeLink::href` accepts them; `price_text`.
     - A new event also gets a slug from `EventSlug` and review Approved.
     - An existing event gets every field **not in its `locked_fields`**, and its `missing_since` is cleared.
     - Counts: created, updated, unchanged.
  5. **Missing:** each event of `upcomingOfSource` that is not in the incoming set gets `missing_since = now()` (counted as hidden). Events are never deleted.
  6. **Afterwards:** run `MarkDuplicateEventsAction`, and dispatch `SiteContentChanged` when anything changed.
- Produces: `TicketmasterClient::events(CarbonImmutable $from, CarbonImmutable $to): list<array<string, mixed>>`.
  - Request: `GET https://app.ticketmaster.com/discovery/v2/events.json` through `SourceHttp::client()`.
  - Query: `apikey`; `geoPoint` (`Geohash::encode(center, 9)`, i.e. `dj6kzszwv`); `radius=75`, `unit=miles`, `countryCode=US`, `sort=date,asc`, `size=200`, `page`; and `startDateTime` / `endDateTime` as `Y-m-d\TH:i:s\Z`.
  - It reads `_embedded.events`, which is absent when there are none. It pages while `page.number + 1 < page.totalPages` and `(page + 1) * size < 1000`, waiting `page_delay_ms` between pages.
  - Errors:
    - A 401 throws `SourceException` "Events (Ticketmaster): the API key was refused ({faultstring})."
    - A 429 throws "Events (Ticketmaster): the daily request quota is used up."
    - A body that is not JSON throws `badResponse`.
- Produces: `TicketmasterImporter` (source `Ticketmaster`) with `import()`, which covers now to now + horizon through `EventSync`. Its `public static function map(array $event): ?EventData` reads these fields:
  - `externalId`, `title`, `url`: `id`, `name` and `url`.
  - `status`: `dates.status.code` `canceled`/`cancelled` → Canceled, `postponed` → Postponed, else Scheduled.
  - **Timed:** when `dates.start.dateTime` is set and neither `timeTBA` nor `noSpecificTime` is true, the start is that UTC time.
  - **All-day:** when there is only `dates.start.localDate`, it is all-day on that date.
  - **No date:** null. `import()` collects "Skipped {name}: no date yet." and passes it to `EventSync` as a warning.
  - `endsAt` from `dates.end.dateTime` or `localDate`.
  - Venue: `_embedded.venues[0]`. `venueName` = `name`, `address` = `address.line1`, `city` = `city.name`, and lat/lng from `location.latitude/longitude` (strings or numbers).
  - `imageUrl`: the widest `images[]` with ratio `16_9`, width ≥ 640 and `fallback` false, else the widest image.
  - `priceText` from `priceRanges[0]` in USD, whole dollars without decimals: "$45–$125", or "$45" when min equals max.
  - `description`: `info` ?? `pleaseNote`. `categories`: segment and genre names.
- Produces: the `sources.php` entry for `ticketmaster`: label "Events (Ticketmaster)", credit "Ticketmaster", schedule `10 5,17 * * *`, `stale_after_minutes` 1500, and `enabled` true only when the key is set (`filled(env('LEC_TICKETMASTER_KEY'))`).
- Produces: `SourceHealth::of()` for a disabled source: `isStale` false and problem "Not connected.". `staleCount()` ignores it.

- [ ] **Step 1: Write the failing tests**

```php
it('encodes geohashes', fn () => expect(Geohash::encode(57.64911, 10.40744, 11))->toBe('u4pruydqqvj')
    ->and(Geohash::encode(30.3935, -86.4958))->toBe('dj6kzszwv'));

it('turns feed HTML into plain text', fn () => expect(PlainText::fromHtml('<p>Farmers &#038; Craft Market</p><p>Bring <b>cash</b><br>and a bag</p><script>x</script>'))
    ->toBe("Farmers & Craft Market\nBring cash\nand a bag"));   // script content dropped with its tags

beforeEach(fn () => $this->seed(AreaSeeder::class));

it('imports the coast\'s Ticketmaster events', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Http::fake(['app.ticketmaster.com/*' => Http::response(fixtureBody('ticketmaster/search-destin.json'))]);
    $run = app(RunImportAction::class)->execute(ImportSource::Ticketmaster);
    expect($run->status)->toBe(ImportRunStatus::Succeeded)->and($run->created)->toBe(3)
        ->and(Event::where('external_id', 'vvG1fZ9KpQx7Lm')->first())
            ->town->slug->toBe('pensacola')->starts_at->toDateTimeString()->toBe('2027-02-14 01:30:00')
            ->end_is_estimated->toBeTrue()->price_text->toBe('$45–$125')->slug->toBe('the-saltwater-sound-gulf-coast-tour-2027-02-13')
        ->and(Event::where('external_id', 'Z7r9jZ1A7kPqE')->first())->status->toBe(EventStatus::Canceled)->town->slug->toBe('destin')
        ->and(Event::where('external_id', 'G5vYZb4kLs0Ta')->first())
            ->is_all_day->toBeTrue()->starts_at->toDateTimeString()->toBe('2027-04-22 05:00:00')->town->slug->toBe('panama-city-beach');
    Http::assertSent(fn (Request $r): bool => $r['geoPoint'] === 'dj6kzszwv' && $r['radius'] === '75' && $r['apikey'] === 'test-key'
        && $r['startDateTime'] === '2026-12-21T12:00:00Z' && $r['endDateTime'] === '2027-06-19T12:00:00Z');
});

it('reports a refused key', function (): void {
    Http::fake(['app.ticketmaster.com/*' => Http::response(fixtureBody('ticketmaster/error-invalid-key.json'), 401)]);
    expect(app(RunImportAction::class)->execute(ImportSource::Ticketmaster))
        ->status->toBe(ImportRunStatus::Failed)->error->toContain('the API key was refused (Invalid ApiKey)');
});

it('keeps the events on file when Ticketmaster answers with none', function (): void {
    Event::factory()->count(6)->imported(ImportSource::Ticketmaster)->create();
    Http::fake(['app.ticketmaster.com/*' => Http::response(fixtureBody('ticketmaster/search-empty.json'))]);
    expect(app(RunImportAction::class)->execute(ImportSource::Ticketmaster))->error->toContain('returned no upcoming events; keeping the 6 on file')
        ->and(Event::whereNotNull('missing_since')->count())->toBe(0);
});

it('keeps owner edits and hides what Ticketmaster stopped returning', function (): void {
    /* run with the fixture; owner renames vvG1fZ9KpQx7Lm through SaveEventAction; run with the fixture minus Z7r9jZ1A7kPqE
       → the title is kept, Z7r9jZ1A7kPqE has missing_since, run->hidden === 1; run again with it back → missing_since null */
});

it('resolves towns by venue name before coordinates', function (): void {
    $uwf = new EventData('x', 'Game', null, now(), null, false, city: 'Pensacola', latitude: 30.545338, longitude: -87.22093);
    expect(app(TownResolver::class)->resolve($uwf, null)->slug)->toBe('pensacola');   // Pace is nearer, the city says Pensacola
});

it('shows a source without a key as not connected', function (): void {
    config(['lec.sources.ticketmaster.enabled' => false]);
    expect(app(SourceHealth::class)->of(ImportSource::Ticketmaster))->isStale->toBeFalse()->problem->toBe('Not connected.');
});

it('gives import jobs room to finish before the queue retries them', fn () => expect((int) config('queue.connections.database.retry_after'))
    ->toBeGreaterThan((new RunImportJob(ImportSource::Ticketmaster))->timeout));
```

Add `fixtureWithoutPath(string $path, string $jsonPath, string $id): string` to `tests/Pest.php`, used for "the fixture minus one Ticketmaster event". The existing `ScheduleTest` counts one scheduled event per `ImportSource` case. It keeps passing because `.env.testing` sets the key, and the calendar feeds (Task 5) are enabled by default.

- [ ] **Step 2: Run to verify they fail.** `--filter='Geohash|PlainText|TownResolver|EventSync|TicketmasterImporter|SourceHealth|QueueLimits'`: FAIL.
- [ ] **Step 3: Implement** the DTO, the support classes, the resolver, the sync, the client and the importer; then the config, the enum case, the health change and the queue limits. Tag the importer.
- [ ] **Step 4: Run to verify they pass.** Same filter: PASS, then the whole suite. No live run: the owner has no key yet. After `docker compose up -d worker`, confirm with `docker compose exec app php artisan lec:import` that Ticketmaster is listed and Data feeds shows "Not connected.".
- [ ] **Step 5: Commit.** `git commit -m "feat(events): event import pipeline and Ticketmaster"`

---

### Task 5: Calendar feeds (iCal, The Events Calendar, Localist, RSS)

**Files:**
- Create: `config/lec/event_feeds.php`, `app/Data/{FeedConfig,FeedRead}.php` and `app/Contracts/EventFeedReader.php`.
- Create: `app/Services/Sources/Events/Feeds/{IcalReader,TribeReader,LocalistReader,RssReader}.php` and `app/Services/Sources/Events/CalendarFeedImporter.php`.
- Modify: `app/Enums/ImportSource.php`, `config/lec/sources.php` and `app/Providers/AppServiceProvider.php` (one importer per feed source, tagged).
- Already done with this plan: `.gitattributes` has `tests/Fixtures/http/feeds/** -text`, so the fixtures keep their CRLF line endings byte for byte.
- Test: `tests/Feature/Sources/Feeds/{IcalReaderTest,TribeReaderTest,LocalistReaderTest,RssReaderTest,CalendarFeedImporterTest}.php`. The fixtures in `tests/Fixtures/http/feeds/` are already committed.

**Interfaces:**
- Consumes: `EventData`, `EventSync`, `PlainText`, `SourceHttp`, `SourceException`.
- Produces: the new `ImportSource` cases, their `sources.php` entries (label, credit, schedule, stale after 2880 minutes) and their `event_feeds.php` entries:

| Case = value | Label | Credit | Schedule | Format | URL | Default town | Wall-clock zone | Filters |
|---|---|---|---|---|---|---|---|---|
| `EventsVisitPcb = 'events_visit_pcb'` | Events (Visit Panama City Beach) | Visit Panama City Beach | `40 5 * * *` | rss | `https://www.visitpanamacitybeach.com/event/rss/` | panama-city-beach | — | — |
| `EventsSeaside = 'events_seaside'` | Events (Seaside) | Seaside, Florida | `50 5 * * *` | tribe | `https://seasidefl.com/wp-json/tribe/events/v1/events` | seaside | America/Chicago | exclude categories "Fitness & Wellness", "group fitness" |
| `EventsMexicoBeach = 'events_mexico_beach'` | Events (Mexico Beach) | Mexico Beach Community Development Council | `0 6 * * *` | tribe | `https://mexicobeach.com/wp-json/tribe/events/v1/events` | mexico-beach | America/Chicago | — |
| `EventsMattieKelly = 'events_mattie_kelly'` | Events (Mattie Kelly Arts Center) | Mattie Kelly Arts Center | `10 6 * * *` | ical | `https://mattiekellyartscenter.org/events/list/?ical=1` | niceville | — | — |
| `EventsPanamaCity = 'events_panama_city'` | Events (City of Panama City) | City of Panama City | `20 6 * * *` | ical | `https://www.panamacity.gov/common/modules/iCalendar/iCalendar.aspx?catID=23&feed=calendar` | panama-city | America/Chicago | — |
| `EventsUwf = 'events_uwf'` | Events (University of West Florida) | University of West Florida | `30 6 * * *` | localist | `https://events.uwf.edu/api/2/events` | pensacola | — | audience "General Public"; types "Athletics", "Performance", "Special Event" |

- Produces: `FeedConfig(ImportSource $source, string $url, string $format, ?string $defaultTown, ?string $wallClockZone, list<string> $excludeCategories, list<string> $includeAudiences, list<string> $includeTypes, int $pageLimit = 20, int $pageDelayMs = 1000)`, and `FeedConfig::for(ImportSource $source): self` (it throws for a source without a feed entry). `page_delay_ms` is 0 under `testing`.
- Produces: `FeedRead(list<EventData> $events, list<string> $warnings = [])` and `EventFeedReader::read(FeedConfig $feed): FeedRead`. The readers fetch through `SourceHttp::client()`. A body they cannot parse throws `SourceException::badResponse($source, 'not a valid {iCal|JSON|RSS} answer')`. Each reader also has a `public static function parse…` that a test can call with a fixture.
  - **`IcalReader`:**
    - Line handling: lines are unfolded (CRLF or LF followed by a space or tab), and text values unescaped (`\,` `\;` `\n` `\N` `\\`).
    - Start times in each form:
      - `DTSTART;VALUE=DATE:` → all-day.
      - `DTSTART;TZID=X:` → read in X, or in the feed's wall-clock zone when one is set (the label is ignored).
      - A trailing `Z` → UTC.
      - Floating (no zone) → the wall-clock zone, else America/Chicago.
    - An all-day `DTEND` is exclusive: the last day is DTEND − 1 day when it is after DTSTART, else DTSTART (CivicPlus).
    - An event with an `RRULE` keeps its first date, with the warning "{title} repeats; only its first date is listed.". The warning goes in `FeedRead::$warnings`.
    - `LOCATION`: HTML stripped. The venue is the text before the first " - " or ",", and the address the rest, with spaces collapsed.
    - `URL`: kept only when it is absolute `http(s)`, else the first absolute URL in `DESCRIPTION`.
    - Also read: `ATTACH;FMTTYPE=image/*` → `imageUrl`, `CATEGORIES` → categories.
    - `externalId` = `UID`, plus `'@'.DTSTART` when `RECURRENCE-ID` is present.
  - **`TribeReader`:**
    - Query: `start_date` = today 00:00:00 Chicago, `end_date` = the horizon, `per_page=50`, `status=publish`.
    - Paging: it follows `next_rest_url` up to `pageLimit` pages, waiting `pageDelayMs` between them.
    - Skipped: `hide_from_listings`, and events whose decoded category names meet `excludeCategories`.
    - Times: `start_date`/`end_date` are wall-clock times in the feed's zone when one is set, else `utc_start_date` is read as UTC. `all_day` means all-day.
    - Other fields: `title` (entities decoded), `description` (HTML), the venue array (`venue`, `address`, `city`, and `geo_lat`/`geo_lng` when numeric), `url`, `image.url`, `cost` → `priceText`.
    - `externalId` = `id`.
  - **`LocalistReader`:**
    - Query: `days=180`, `pp=100`, `page=n`, up to `page.total` and `pageLimit`.
    - Filters: an event needs one of `includeAudiences` in `filters.event_audience[].name`, and one of `includeTypes` in `filters.event_types[].name`.
    - It yields one `EventData` per `event_instances[].event_instance`, with `externalId` = the instance `id`.
    - Times: `start`/`end` are ISO-8601 with offsets. `all_day` means all-day.
    - Other fields: `title`, `description_text`, `location_name`, `address`, `geo.city`, `geo.latitude`/`longitude`, `localist_url` → url, `photo_url`, `ticket_cost`.
  - **`RssReader`:**
    - Parsing: `simplexml_load_string($body, options: LIBXML_NONET | LIBXML_NOCDATA)`.
    - One all-day `EventData` per `item`, on the Chicago date of its `pubDate`, whose offset is correct.
    - Fields: `externalId` = `guid`, `title`, `link` → url, `description` (HTML), and `category` → categories.
    - No image: the feed's thumbnails are 150 px.
- Produces: `CalendarFeedImporter(ImportSource $source, EventFeedReader $reader, EventSync $sync)` implements `Importer`, and its `import()` reads the feed, then calls `sync($source, $read->events, $feed->defaultTown, $read->warnings)`. `AppServiceProvider` binds the importers by feed source and tags them under `ImporterRegistry::TAG`. The binding names are `lec.importers.feed.{value}`, and each one builds its reader from the feed's `format`.

- [ ] **Step 1: Write the failing tests** (`beforeEach`: `AreaSeeder`; each test fakes the feed's host). The subsections below list what each test covers.

**Mattie Kelly (iCal with correct zone labels)**
```php
it('reads an iCal feed with correct zone labels', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'UTC'));
    Http::fake(['mattiekellyartscenter.org/*' => Http::response(fixtureBody('feeds/mattie-kelly.ics'))]);
    $run = app(RunImportAction::class)->execute(ImportSource::EventsMattieKelly);
    $pizza = Event::where('title', 'MYSTIC PIZZA The Musical')->first();
    expect($run->created)->toBe(5)
        ->and($pizza)->starts_at->toDateTimeString()->toBe('2027-01-11 01:00:00')->ends_at->toDateTimeString()->toBe('2027-01-11 03:00:00')
            ->venue_name->toBe('Mattie Kelly Arts Center')->address->toBe('100 College Blvd East, Niceville, FL, 32578, United States')
            ->town->slug->toBe('niceville')->url->toBe('https://mattiekellyartscenter.org/event/mystic-pizza-the-musical/')
            ->image_url->toBe('https://mattiekellyartscenter.org/wp-content/uploads/2026/09/Mystic-Pizza_social.jpg')
        ->and(Event::where('title', 'like', 'The Magic School Bus%')->whereNull('duplicate_of_id')->count())->toBe(2);
});
```

**Panama City (CivicPlus iCal, times labeled New York)**
```php
it('reads CivicPlus times as Central although they are labeled New York', function (): void {
    $this->travelTo(CarbonImmutable::parse('2030-07-01 12:00', 'UTC'));
    Http::fake(['www.panamacity.gov/*' => Http::response(fixtureBody('feeds/panama-city-rec.ics'))]);
    app(RunImportAction::class)->execute(ImportSource::EventsPanamaCity);
    expect(Event::where('external_id', '7617')->first())
        ->starts_at->toDateTimeString()->toBe('2030-12-02 23:00:00')     // 5:00 PM CST
        ->title->toBe('VOICES - Veteran Outreach')->venue_name->toBe('Glenwood Community Center')
        ->address->toBe('722 East 9th Court Panama City FL 32401')->url->toBe('https://www.panamacity.gov/calendar.aspx?EID=7617')
        ->town->slug->toBe('panama-city')
        ->and(Event::where('external_id', '7613')->value('starts_at')->toDateTimeString())->toBe('2030-08-05 22:00:00');   // 5:00 PM CDT
});
```

**Seaside (The Events Calendar JSON, times labeled UTC)**
- Fake the first page with the fixture, and the page at its `next_rest_url` with `{"events":[]}`.
- It imports 1 event; the four water aerobics classes are excluded.
- "SEASIDE® New Year’s Eve Celebration" starts `2026-12-31 22:00:00` UTC (4:00 PM Central although labeled `UTC+0`) in town `seaside` (venue "Seaside Amphitheater"; postal city Santa Rosa Beach).
- `image_url` starts with `https://cdn.seasidefl.com/`.
- A request was sent to the `page=2` URL.

**Mexico Beach (The Events Calendar JSON, fixed UTC-5)**
- 3 × "Farmers & Craft Market", with slugs `farmers-craft-market-2026-12-26`, `…-2027-01-09` and `…-2027-01-23`.
- The first starts `2026-12-26 15:00:00` UTC (9:00 AM Central, ignoring the fixed `UTC-5`), in town `mexico-beach`, at venue "Parker Park".

**UWF (Localist JSON)**
- Page 2 is faked as `{"events":[],"page":{"current":2,"total":2}}`.
- 4 events: the nursing campus visit, with type "Public Meeting", is excluded.
- "University of West Florida Women's Basketball vs North Alabama - Jersey Night with Jersey Raffle" starts `2026-12-22 00:00:00` UTC in town `pensacola`, with latitude `30.5453380`.

**Visit Panama City Beach (RSS)**
- 5 all-day events. "Duplin Winery Music Bingo" starts `2026-12-21 06:00:00` and ends `2026-12-22 05:59:59` UTC, in town `panama-city-beach`, with url `https://www.visitpanamacitybeach.com/event/duplin-winery-music-bingo/28898/`.
- "Duplin Winery Karaoke" is on Dec 23.

**Garbage answers**
- A JSON feed answering `<html>` fails with "not a valid JSON answer".
- An RSS feed answering `{}` fails with "not a valid RSS answer".
- In both cases nothing is hidden.

**Wiring**
- Every `events_*` case has a `sources.php` entry and an `event_feeds.php` entry.
- `ImporterRegistry::for()` returns a `CalendarFeedImporter` for each one.

- [ ] **Step 2: Run to verify they fail.** `--filter='IcalReader|TribeReader|LocalistReader|RssReader|CalendarFeedImporter'`: FAIL.
- [ ] **Step 3: Implement** the config, the enum cases, the four readers, the importer and the bindings.
- [ ] **Step 4: Run to verify they pass.** Same filter: PASS, then the whole suite (including `ScheduleTest`).
  - Live run: `docker compose restart worker scheduler && docker compose exec app php artisan lec:import --all`. Expected: all six feeds succeed, and Ticketmaster is skipped as not connected.
  - Open Data feeds and the admin Events "Upcoming" tab and look over a few events from each feed: correct time, town and link.
  - If a feed has drifted from its fixture, adjust the feed's config: data, not the tests.
- [ ] **Step 5: Commit.** `git commit -m "feat(events): calendar feed imports (iCal, The Events Calendar, Localist, RSS)"`

---

### Task 6: Event pages, the events list, structured data and the sitemap

**Files:**
- Create: `app/Http/Controllers/Site/{EventIndexController,EventPageController}.php`, `resources/views/site/events/{index,show}.blade.php`, `resources/views/site/partials/event-card.blade.php` and `app/Services/Seo/Sitemap/EventSitemapSource.php` (next to the other sources).
- Modify: `routes/site.php`, `app/Services/Seo/{SeoMetaBuilder,JsonLdBuilder}.php`, `app/Providers/AppServiceProvider.php` (tag the sitemap source) and `app/Filament/Admin/Resources/Events/Pages/EditEvent.php` (header action "View on site").
- Test: `tests/Feature/Site/{EventPageTest,EventIndexTest}.php`, `tests/Feature/Seo/EventSitemapSourceTest.php`.

**Interfaces:**
- Consumes: `EventRepository`, `EventTimes`, `EventOrigin`, `SafeLink`, `<x-site.map>` (1B Task 9), `CurrentTown`.
- Produces: routes `GET /events` → `events.index` (it turns on the "Events" menu item and tab) and `GET /events/{slug}` → `events.show` (slug `[a-z0-9-]+`). Both are registered before the catch-all.
- Produces: the `EventPageController` behavior:
  - It answers 404 when there is no event, or the event is not visible, missing, or not approved.
  - A duplicate answers a 301 to its canonical event's page.
  - It otherwise renders the page, including for ended, canceled and postponed events:
    - **Hero:** the image (`image` media, else `image_url` with `referrerpolicy="no-referrer"` and `loading="lazy"`, else the gradient hero), the title `h1`, and `EventTimes::label`.
    - **Notices:**
      - ended: "This event has ended." with a link "Upcoming events in {town}" → `events.index?area={first area}`
      - canceled: "This event was canceled."
      - postponed: "This event was postponed. Check with the organizer for the new date."
    - **Where:** the venue, the address, the town linked to its page, and a one-point `<x-site.map>`.
    - **Price and text:** the price; the description as escaped paragraphs (split on blank lines, `nl2br(e())`).
    - **Button:** "Event details" for the link, with `rel` "nofollow ugc noopener" for member events, "nofollow noopener" for imported ones, and `SafeLink::rel` for the owner's.
    - **Credit line:** "Source: {credit}" (imported) or "Shared by {member display name}" (member).
- Produces: `SeoMetaBuilder::forEvent(Event $event): SeoMeta` and `forEvents(?Area $area, int $page = 1): SeoMeta`.
  - Default title: "{title} — {D, M j, Y} in {town}".
  - Default description: the description excerpt, else "{title} at {venue or town} in {town}, Florida, on {l, F j, Y}.".
  - `noindex` when the event is ended, canceled or postponed, or the owner set it.
  - Share image: the owner's OG image, else the event's media, else `image_url`.
  - `forEvents` gives "Events on the Emerald Coast" or "Events in {area}", with " — page {n}" from page 2.
- Produces: `JsonLdBuilder::event(Event $event, string $url, ?string $imageUrl): array`:
  - `@type` Event, `name`, `url`, `image`, and `description` (excerpt).
  - Dates: `startDate` as Chicago ISO-8601 with its offset (`Y-m-d` alone for all-day events), and `endDate` unless the end is estimated.
  - Status: `eventStatus` is `https://schema.org/EventScheduled|EventCancelled|EventPostponed`, and `eventAttendanceMode` is `https://schema.org/OfflineEventAttendanceMode`.
  - `location`: a `Place` with `name` (the venue or the town), an `address` `PostalAddress` (`streetAddress`, `addressLocality` = the town's name, `addressRegion` FL, `addressCountry` US) and `geo`.
  - The page also carries breadcrumbs: Home › Events › {title}.
- Produces: the `EventIndexController` page `/events`:
  - **Area:** `?area={slug}` picks one area, and `all` means every area. The default is the visitor's `CurrentTown`'s first area. A made-up or hidden slug falls back to the default, with no error.
  - **Chips:** "All areas" plus the six areas, with `aria-current` on the chosen one.
  - **List:** listed events in that area's towns, 30 per page, grouped under `EventTimes::dayHeading` headings. Each event is shown with `event-card`: picture, date, title link, time, and "{venue} · {town}".
  - **Empty state:** "No upcoming events are listed here yet."
  - **Pagination:** `rel="prev/next"` links.
- Produces: `EventSitemapSource`: `/events` plus every listed event, with `lastmod` = `updated_at`.

- [ ] **Step 1: Write the failing tests**

```php
it('shows an event with its details and structured data', function (): void {
    $event = Event::factory()->create(['title' => 'MYSTIC PIZZA The Musical', 'starts_at' => '2027-01-11 01:00:00', 'ends_at' => '2027-01-11 03:00:00',
        'venue_name' => 'Mattie Kelly Arts Center', 'url' => 'https://example.test/pizza', 'description' => "Line one <b>bold</b>\n\nSecond paragraph"]);
    $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00', 'UTC'));
    $html = $this->get("/events/{$event->slug}")->assertOk()
        ->assertSee('Sun, Jan 10 · 7:00 PM – 9:00 PM')->assertSee('Line one &lt;b&gt;bold&lt;/b&gt;', false)->getContent();
    $jsonLd = collect(app(JsonLdValidator::class)->validateHtml($html))->firstWhere('@type', 'Event');
    expect($jsonLd['startDate'])->toBe('2027-01-10T19:00:00-06:00')->and($jsonLd['location']['name'])->toBe('Mattie Kelly Arts Center');
});

it('marks member links as user content and never links a script URL', function (): void {
    $member = Event::factory()->ofMember(User::factory()->create(['name' => 'Sandy Toes']))->create(['url' => 'https://example.test/e']);
    $this->get("/events/{$member->slug}")->assertSee('rel="nofollow ugc noopener"', false)->assertSee('Shared by Sandy Toes');
    $bad = Event::factory()->create(['url' => 'javascript:alert(1)']);   // stored by a factory, bypassing validation
    $this->get("/events/{$bad->slug}")->assertDontSee('javascript:', false)->assertDontSee('Event details');
});

it('keeps unlisted events off every list and answers their pages honestly', function (): void {
    $canonical = Event::factory()->create(['title' => 'Canonical']);
    $dupe = Event::factory()->create(['duplicate_of_id' => $canonical->id]);
    $pending = Event::factory()->pending()->create(['title' => 'Pending one']);
    $hidden = Event::factory()->create(['is_visible' => false, 'title' => 'Hidden one']);
    $ended = Event::factory()->create(['title' => 'Ended one', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHours(2)]);
    $canceled = Event::factory()->create(['title' => 'Canceled one', 'status' => EventStatus::Canceled]);
    $this->get("/events/{$dupe->slug}")->assertRedirect("/events/{$canonical->slug}")->assertStatus(301);
    $this->get("/events/{$pending->slug}")->assertNotFound();
    $this->get("/events/{$hidden->slug}")->assertNotFound();
    $this->get("/events/{$ended->slug}")->assertOk()->assertSee('This event has ended.')->assertSee('noindex', false);
    $this->get("/events/{$canceled->slug}")->assertOk()->assertSee('This event was canceled.');
    $this->get('/events?area=all')->assertSee('Canonical')->assertDontSee('Pending one')->assertDontSee('Hidden one')
        ->assertDontSee('Ended one')->assertDontSee('Canceled one');
    expect(app(SitemapBuilder::class)->xml())->toContain("/events/{$canonical->slug}")->not->toContain($dupe->slug)
        ->not->toContain($ended->slug)->not->toContain($pending->slug);
});
```

Also test the `/events` default area: with a Destin cookie, only events in that area's towns show, under "Saturday, January 9" style headings. A made-up `?area=nowhere` falls back to the default. Page 2 has `rel="prev"`.

- [ ] **Step 2: Run to verify they fail.** `--filter='EventPage|EventIndex|EventSitemapSource'`: FAIL.
- [ ] **Step 3: Implement** the routes, controllers, views, SEO, JSON-LD, sitemap source and "View on site".
- [ ] **Step 4: Run to verify they pass.** Same filter: PASS. Then the whole suite: the navigation tests must now show "Events".
- [ ] **Step 5: Commit.** `git commit -m "feat(events): event pages, events list, structured data and sitemap"`

---

### Task 7: "This weekend in [town]" and the `events_in_area` section

**Files:**
- Create: `app/Support/Weekend.php`, `app/Http/Controllers/Site/TownWeekendController.php`, `resources/views/site/towns/weekend.blade.php`, `app/Services/Content/LiveSections/EventsInAreaSection.php` and `resources/views/site/sections/events_in_area/{cards,list}.blade.php`.
- Modify: `routes/site.php`; `app/Providers/AppServiceProvider.php` (automatic sections: town `events_in_area` `cards` `{window: weekend}` at 25, area `events_in_area` `list` `{window: upcoming}` at 20, beach `events_in_area` `list` `{window: upcoming, limit: 4}` at 45; register the section); `app/Services/Content/LiveSectionRegistry.php` (if registration lives there); `app/Services/Seo/SeoMetaBuilder.php` (`forTownWeekend`); `app/Services/Seo/Sitemap/TownSitemapSource.php` (each town's weekend page); `database/seeders/HomePageSeeder.php` (a `events_in_area` `cards` section, `{heading: 'This weekend', window: 'weekend'}`, after the conditions).
- Test: `tests/Unit/WeekendTest.php`, `tests/Feature/Site/TownWeekendPageTest.php`, `tests/Feature/Content/EventsInAreaSectionTest.php`.
- **Existing tests whose expected values change (ask the owner first, as in 1B):** `TownPageTest`'s automatic-section count (+1), the area and beach page section lists, `SectionRegistryTest`'s type list (+ `events_in_area`), and the home seeder's section list.

**Interfaces:**
- Produces: `Weekend::around(CarbonImmutable $now): array{0: CarbonImmutable, 1: CarbonImmutable}`. It returns the start Friday 00:00 and end Monday 00:00 in Chicago, as UTC. On a Friday, Saturday or Sunday (Chicago) that is the current weekend, otherwise the next one. `Weekend::label(array $window): string` gives "Friday, December 25 – Sunday, December 27".
- Produces: route `GET /towns/{slug}/this-weekend` → `towns.weekend`, served by `TownWeekendController`:
  - **Town:** a visible town, else 404.
  - **Events:** the listed events in the towns of the town's areas, overlapping `Weekend::around(now())`.
  - **Day groups:** "Friday", "Saturday", "Sunday". An event appears once, under the first weekend day it overlaps. A multi-day event adds "Through {weekday}". Each event shows its town.
  - **Text:**
    - `h1`: "This weekend in {town}"
    - subtitle: "{Weekend::label} · Events in {town} and nearby towns"
    - empty state: "Nothing is listed for this weekend yet."
    - link: "All upcoming events" → `events.index?area={first area}`
  - **SEO:** `SeoMetaBuilder::forTownWeekend(Town $town, array $window)` gives the title "This weekend in {town}: events {Dec 25–27}", canonical `/towns/{slug}/this-weekend`, and breadcrumbs Home › {town} › This weekend.
- Produces: `EventsInAreaSection`:
  - Identity: type `events_in_area`, label "Events in this area", variants `['cards', 'list']`, fields `['heading', 'window', 'limit']`.
  - Options: `window` is `upcoming` (default) or `weekend`; `limit` is 3–12 (default 6, clamped); `heading` defaults to "Events in this area", or "This weekend" for the weekend window.
  - **Towns it reads:**
    - beach context → the towns of the beach's town's areas;
    - town → the towns of its areas;
    - area → the area's towns;
    - none → the current town's first area's towns.
  - **Footer link:**
    - weekend with a town: "See this weekend in {town}" → `towns.weekend`
    - otherwise: "All events in {area}" → `events.index?area=`
  - **Empty:** the heading plus "No upcoming events are listed for this area yet." (Task 8 adds the share link.)

- [ ] **Step 1: Write the failing tests**

```php
dataset('weekends', [
    'Thursday 11:30 PM (already Friday in UTC)' => ['2026-12-25 05:30', '2026-12-25 06:00', '2026-12-28 06:00'],
    'Sunday 11:30 PM' => ['2026-12-28 05:30', '2026-12-25 06:00', '2026-12-28 06:00'],
    'Monday 12:30 AM' => ['2026-12-28 06:30', '2027-01-01 06:00', '2027-01-04 06:00'],
]);
it('finds the weekend in coast time', function (string $nowUtc, string $from, string $to): void {
    [$start, $end] = Weekend::around(CarbonImmutable::parse($nowUtc, 'UTC'));
    expect($start->toDateTimeString())->toBe($from)->and($end->toDateTimeString())->toBe($to);
})->with('weekends');

it('lists this weekend in a town and its nearby towns, each event once', function (): void {
    $this->seed(AreaSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-23 18:00', 'UTC'));   // Wednesday
    $destin = Town::where('slug', 'destin')->first(); $niceville = Town::where('slug', 'niceville')->first();
    Event::factory()->create(['title' => 'Boat Parade', 'town_id' => $destin->id, 'starts_at' => '2026-12-26 23:00:00', 'ends_at' => '2026-12-27 01:00:00']);
    Event::factory()->create(['title' => 'Winter Fest', 'town_id' => $niceville->id, 'is_all_day' => true, 'starts_at' => '2026-12-25 06:00:00', 'ends_at' => '2026-12-28 05:59:59']);
    Event::factory()->create(['title' => 'Next week', 'town_id' => $destin->id, 'starts_at' => '2026-12-30 23:00:00', 'ends_at' => '2026-12-31 01:00:00']);
    Event::factory()->create(['title' => 'Pensacola show', 'town_id' => Town::where('slug', 'pensacola')->value('id'), 'starts_at' => '2026-12-26 23:00:00', 'ends_at' => '2026-12-27 01:00:00']);
    $this->get('/towns/destin/this-weekend')->assertOk()
        ->assertSee('This weekend in Destin')->assertSee('Friday, December 25 – Sunday, December 27')
        ->assertSeeInOrder(['Friday', 'Winter Fest', 'Through Sunday', 'Saturday', 'Boat Parade'])
        ->assertDontSee('Next week')->assertDontSee('Pensacola show');
});

it('fills a town page with this weekend and links the weekend page', function (): void { /* town page shows the cards and "See this weekend in Destin" */ });
it('says so when an area has no events', function (): void { /* "No upcoming events are listed for this area yet." */ });
it('clamps the limit', function (): void { /* limit 50 → 12, limit 1 → 3 */ });
```

- [ ] **Step 2: Run to verify they fail.** `--filter='Weekend|TownWeekendPage|EventsInAreaSection'`: FAIL.
- [ ] **Step 3: Implement** the support class, route, controller, view, section, automatic sections, SEO, sitemap entries and home seeder. Ask the owner before updating the listed existing tests.
- [ ] **Step 4: Run to verify they pass.** Same filter, then the whole suite: PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(events): This weekend in [town] and the Events in this area section"`

---

### Task 8: Event submissions and the review queue

**Files:**
- Create: `app/Filament/Account/Resources/Events/EventResource.php` (+ `Pages/{ListEvents,CreateEvent,EditEvent}.php`).
- Create: `app/Actions/Event/{SubmitEventAction,UpdateSubmittedEventAction,WithdrawEventAction,ApproveEventAction,RejectEventAction}.php` and `app/Notifications/SubmissionReviewed.php`.
- Modify:
  - `app/Filament/Admin/Resources/Events/EventResource.php` (the Approve and "Don't approve" actions) and `app/Filament/Admin/Resources/Members/MemberResource.php` (Events count).
  - The public CTAs: `resources/views/site/events/index.blade.php`, `resources/views/site/sections/events_in_area/*.blade.php` and `resources/views/site/partials/footer.blade.php`.
  - `app/Filament/Account/Pages/Home.php` (the "Share an event" button).
- Test: `tests/Feature/Account/{SubmitEventTest,MemberEventScopeTest}.php`, `tests/Feature/Admin/EventReviewTest.php`.

**Interfaces:**
- Consumes: `MediaUploader` (1A), `EventSlug`, `EventTimes`, `MarkDuplicateEventsAction`, `ReviewStatus`, `config('lec.events.members')`.
- Produces: the account `EventResource`:
  - Navigation and URLs: label "My events", slug `events`, so the URLs are `/account/events`, `/account/events/create` and `/account/events/{record}/edit`. `getEloquentQuery()` is scoped to `submitted_by_id = auth()->id()`, so any other record answers 404.
  - **Form:**
    - title (required, max 200)
    - "Date" (DatePicker, required, not before today in Chicago)
    - "Start time" (TimePicker, required unless "All day")
    - "All day" toggle
    - "End date" (optional, ≥ date) and "End time" (optional)
    - "Venue" (required, max 160) and "Address" (optional, max 255)
    - "Town" (Select of visible towns, searchable, required)
    - "Description" (Textarea, required, max 5000)
    - "Photo" (FileUpload, image, one file, max 12288 KB, `image/jpeg`, `image/png`, `image/webp`, stored on the `local` disk and passed to the action as bytes)
    - "Link" (url, max 500, helper "A page with tickets or details.")
  - **Table:** Title, When, Status (the `ReviewStatus` label; Approved shows "Live" linking to the event page), "Note from the editor" (the review note).
  - **Permissions:**
    - Edit only while Pending or Rejected; an approved event shows read-only.
    - "Withdraw" deletes a Pending event, through `WithdrawEventAction`.
- Produces: `SubmitEventAction::execute(User $member, array $data, ?string $photo): Event`:
  - **Validation:** the form rules above. The link goes through `SafeLink::href`, else "The link must start with http:// or https://.".
  - **Daily limit:** at most `daily_event_limit` (10) submissions by this member in the past 24 h, else the `ValidationException` "You can share up to 10 events a day. Please try again tomorrow.".
  - **Times:** the inputs are Chicago times, converted with `EventTimes`.
  - **Place:** lat/lng = the town's.
  - **Photo:** through `MediaUploader::store($photo, MediaSource::Member, alt: $title, credit: $member->name, field: 'photo')`.
  - **Status:** `review_status` = Approved when `$member->is_trusted`, else Pending. A trusted member's submission also gets `reviewed_at` = now and runs `MarkDuplicateEventsAction`.
  - **Slug:** from `EventSlug`.
- Produces: `UpdateSubmittedEventAction::execute(User $member, Event $event, array $data, ?string $photo): Event`:
  - It is allowed only on the member's own Pending or Rejected event, else it throws `AuthorizationException`.
  - The event goes back to Pending (Approved when trusted), and the note is cleared.
- Produces: `WithdrawEventAction::execute(User $member, Event $event): void`, allowed only on the member's own Pending event.
- Produces: `ApproveEventAction::execute(Event $event): Event` and `RejectEventAction::execute(Event $event, ?string $note): Event` (note max 500):
  - Both set `reviewed_at`. Approve runs `MarkDuplicateEventsAction` and dispatches `SiteContentChanged`.
  - Both notify the submitter with `SubmissionReviewed`.
- Produces: `SubmissionReviewed(string $kind, string $title, bool $approved, ?string $note, ?string $url)`, which implements `ShouldQueue` and is sent by mail:
  - Approved: subject "Your {kind} is live: {title}", with a button "See it on LiveEmeraldCoast" → `$url`.
  - Not approved: subject "Your {kind} wasn't approved: {title}", with the line "Note from the editor: {note}" when there is a note.
  - Task 9 uses it for photos.
- Produces: the admin actions on Pending events in `EventResource` (table and edit page):
  - "Approve" (success color).
  - "Don't approve", with a modal Textarea "Note to the member (optional)", max 500.
- Produces: the public CTAs, each linking "Know of an event? Share it" → `route('filament.account.resources.events.create')`:
  - the empty states of `/events` and `events_in_area`
  - the foot of `/events`
  - a footer link "Share an event"

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(fn () => $this->seed(AreaSeeder::class));

it('sends a member\'s event to review, in coast time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00', 'UTC'));
    $member = User::factory()->create(['name' => 'Sandy Toes']);
    $this->actingAs($member);
    Livewire::test(CreateEvent::class)->fillForm([
        'title' => 'Beach Cleanup', 'date' => '2027-01-15', 'start_time' => '18:00', 'venue_name' => 'Henderson Beach',
        'town_id' => Town::where('slug', 'destin')->value('id'), 'description' => 'Bring gloves.', 'url' => 'https://example.test/cleanup',
    ])->call('create')->assertHasNoFormErrors();
    expect(Event::where('title', 'Beach Cleanup')->first())->review_status->toBe(ReviewStatus::Pending)
        ->starts_at->toDateTimeString()->toBe('2027-01-16 00:00:00')->submitted_by_id->toBe($member->id)
        ->and(app(EventRepository::class)->listed()->where('title', 'Beach Cleanup')->exists())->toBeFalse();
});

it('lets a trusted member skip the queue', function (): void { /* is_trusted → Approved, listed */ });
it('stores the photo as the member\'s, credited to their display name', function (): void { /* UploadedFile::fake()->image('a.jpg') → image->source Member, credit 'Sandy Toes' */ });
it('refuses a script link', function (): void { /* url 'javascript:alert(1)' → error on url */ });
it('limits a member to ten events a day', function (): void { /* 10 created by factory in the last 24 h → the 11th fails with the message */ });

it('keeps each member to their own submissions', function (): void {
    $alice = User::factory()->create(); $bob = User::factory()->create();
    $hers = Event::factory()->ofMember($alice)->pending()->create(['title' => 'Alice event']);
    $this->actingAs($bob);
    Livewire::test(ListEvents::class)->assertCanNotSeeTableRecords([$hers]);
    $this->get("/account/events/{$hers->id}/edit")->assertNotFound();
    expect(fn () => app(UpdateSubmittedEventAction::class)->execute($bob, $hers, ['title' => 'Mine now'], null))
        ->toThrow(AuthorizationException::class);
});

it('approves or declines a submission with a note to the member', function (): void {
    Notification::fake();
    $member = User::factory()->create();
    $event = Event::factory()->ofMember($member)->pending()->create(['title' => 'Beach Cleanup']);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(\App\Filament\Admin\Resources\Events\Pages\ListEvents::class)->callTableAction('reject', $event, ['note' => 'Please add the start time.']);
    expect($event->fresh()->review_status)->toBe(ReviewStatus::Rejected);
    Notification::assertSentTo($member, SubmissionReviewed::class, fn (SubmissionReviewed $n): bool => ! $n->approved && $n->note === 'Please add the start time.');
    /* member edits it → Pending again with the note cleared; owner approves → listed and an approved notification */
});
```

- [ ] **Step 2: Run to verify they fail.** `--filter='SubmitEvent|MemberEventScope|EventReview'`: FAIL.
- [ ] **Step 3: Implement** the resource, actions, notification, admin actions and CTAs.
- [ ] **Step 4: Run to verify they pass.** Same filter, then the whole suite: PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(members): event submissions and the review queue"`

---

### Task 9: Photo submissions, page galleries and the main photo

**Files:**
- Create:
  - migration `create_gallery_photos_table`, with these columns:
    - `id`, `media_id` FK restrict, `subject_type` VARCHAR(32), `subject_id` BIGINT UNSIGNED, `user_id` FK `users` restrict, `caption` VARCHAR(200) nullable
    - `review_status` VARCHAR(32), `review_note` VARCHAR(500) nullable, `reviewed_at` nullable, `rights_confirmed_at` TIMESTAMP, timestamps
    - index `(subject_type, subject_id, review_status)`
  - migration `add_main_media_id_to_towns_and_beaches`: `main_media_id` FK `media` nullable nullOnDelete on both tables
- Create: `app/Enums/PhotoSubject.php`, `app/Models/GalleryPhoto.php`, `database/factories/GalleryPhotoFactory.php` and `app/Repositories/GalleryPhotoRepository.php`.
- Create: `app/Actions/GalleryPhoto/{SubmitPhotosAction,ApprovePhotoAction,RejectPhotoAction,RemovePhotoAction,SetMainPhotoAction}.php`.
- Create: `app/Filament/Account/Resources/Photos/PhotoResource.php` (+ `Pages/{ListPhotos,UploadPhotos}.php`) and `app/Filament/Admin/Resources/GalleryPhotos/GalleryPhotoResource.php` (+ `Pages/ListGalleryPhotos.php`).
- Create: `app/Services/Content/LiveSections/PhotoGallerySection.php` and `resources/views/site/sections/photo_gallery/grid.blade.php`.
- Modify:
  - `app/Models/{Town,Beach}.php` (`main_media_id`, `mainPhoto()` relation)
  - `resources/views/site/towns/show.blade.php` and `resources/views/site/beaches/show.blade.php` (the automatic hero shows the main photo when set, with "Photo: {credit}")
  - `app/Services/Seo/SeoMetaBuilder.php` (`forTown`/`forBeach` share image: the intro's, else the main photo)
  - `app/Providers/AppServiceProvider.php` (automatic `photo_gallery` `grid` at 60 for towns and beaches; register the section)
  - `app/Filament/Admin/Resources/Members/MemberResource.php` (Photos count) and `app/Filament/Account/Pages/Home.php` (the "Share photos" button)
- Test: `tests/Feature/Account/{UploadPhotosTest,MemberPhotoScopeTest}.php`, `tests/Feature/Admin/PhotoReviewTest.php`, `tests/Feature/Content/PhotoGallerySectionTest.php`.
- **Existing tests whose expected values change (ask the owner first):** the town and beach automatic-section counts (+1) and `SectionRegistryTest` (+ `photo_gallery`).

**Interfaces:**
- Produces: `PhotoSubject`: `Town = 'town'` and `Beach = 'beach'`, with `label()` and `modelClass()`.
- Produces: `GalleryPhoto`, with relations `media`, `user` and `subject` (`morphTo`, using the morph names `town`/`beach` already used by intro pages; add them to the morph map if they are not there yet), and `ReviewStatus` cast.
- Produces: `GalleryPhotoRepository`: `approvedFor(Model $subject, int $limit = 12): Collection` (newest `reviewed_at` first), `ofMember(User $member): Builder`, `pendingCount(): int`, `countByMemberSince(User $member, CarbonImmutable $since): int`, `create` and `update`.
- Produces: `SubmitPhotosAction::execute(User $member, PhotoSubject $subject, int $subjectId, list<string> $photos, ?string $caption, bool $rightsConfirmed): list<GalleryPhoto>`.
  - **Refusals**, each a `ValidationException`:
    - `$rightsConfirmed` false: "Please confirm the photos are yours." (`rights`)
    - a subject that is not a visible town or beach (`place`)
    - zero photos, or more than `photos_per_upload` (10): "Choose up to 10 photos at a time."
    - more than `daily_photo_limit` (30) in 24 h: "You can share up to 30 photos a day. Please try again tomorrow."
    - the caption is limited to 200 characters
  - **Each photo** goes through `MediaUploader::store($bytes, MediaSource::Member, alt: $caption ?? "{place name}, photo by {member name}", credit: $member->name, field: 'photos')`.
  - **Rows:** each photo gets a `GalleryPhoto` with `rights_confirmed_at = now()`. The review status is Approved with `reviewed_at` when the member is trusted, else Pending.
- Produces: `ApprovePhotoAction::execute(GalleryPhoto $photo): GalleryPhoto` and `RejectPhotoAction::execute(GalleryPhoto $photo, ?string $note): GalleryPhoto`. Both notify the member with `SubmissionReviewed('photo', '{place name}', …, url: the place's page)`.
- Produces: `RemovePhotoAction::execute(GalleryPhoto $photo, ?User $byMember = null): GalleryPhoto`:
  - It sets the status to Removed.
  - A member may remove only their own photo; another member's photo throws `AuthorizationException`.
  - When the photo's media is the subject's `main_media_id`, that is cleared.
- Produces: `SetMainPhotoAction::execute(GalleryPhoto $photo): void`. Only an Approved photo qualifies. It sets the subject's `main_media_id` through `TownRepository::update` or `BeachRepository::update`, and dispatches `SiteContentChanged`.
- Produces: the account `PhotoResource` (label "My photos", slug `photos`; the list is scoped to the member, as in Task 8):
  - **Table:** thumbnail, place, caption, status, note. The action "Remove" goes through `RemovePhotoAction` with `$byMember`.
  - **Page `UploadPhotos`** at `/account/photos/upload`:
    - "Place": a Select grouped "Towns" / "Beaches", with values `town:{id}` / `beach:{id}`, preselected from `?place=`.
    - "Photos": FileUpload, multiple, max 10 files, 12288 KB each, JPEG/PNG/WebP.
    - "Caption (optional)".
    - Checkbox "These photos are mine, and I allow LiveEmeraldCoast to show them with my display name." (`accepted`).
    - Submitting notifies "Thanks! Your photos will appear once they're reviewed." (or "Your photos are live." when the member is trusted).
- Produces: the admin `GalleryPhotoResource`:
  - Navigation: label "Member photos", group "Members", sort 20, with a warning badge counting pending photos.
  - Tabs: "Waiting for review", "Approved", "Not approved", "Removed".
  - Columns: thumbnail, place (linked), member, caption, submitted.
  - Actions: "Approve", "Don't approve" (note), "Remove", and "Make main photo" (Approved only), which notifies "This is now the main photo of {place}.".
- Produces: `PhotoGallerySection`:
  - Identity: type `photo_gallery`, label "Photo gallery", variants `['grid']`, fields `['heading']`; the heading defaults to "Photos of {place}".
  - **Subject:** the context's beach, else its town.
  - **Grid:** up to 12 approved photos, each a `<figure>` with `<x-site.picture>` and a `figcaption` holding the caption and "Photo: {credit}".
  - **Link:** "Share your photos of {place}" → `/account/photos/upload?place={type}:{id}`.
  - **Empty:** the heading plus "No photos yet. Be the first to share one." with the same link.

- [ ] **Step 1: Write the failing tests**

```php
beforeEach(function (): void { Storage::fake('public'); $this->seed([AreaSeeder::class, BeachSeeder::class]); });

it('queues a member\'s photos for a beach with their credit', function (): void {
    $member = User::factory()->create(['name' => 'Sandy Toes']);
    $beach = Beach::where('slug', 'navarre-beach')->first();
    $this->actingAs($member);
    Livewire::test(UploadPhotos::class, ['place' => "beach:{$beach->id}"])
        ->fillForm(['photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800), UploadedFile::fake()->image('b.png', 800, 600)], 'caption' => 'Sunset at the pier', 'rights' => true])
        ->call('submit')->assertHasNoFormErrors()->assertNotified('Thanks! Your photos will appear once they\'re reviewed.');
    expect(GalleryPhoto::where('review_status', ReviewStatus::Pending)->count())->toBe(2)
        ->and(GalleryPhoto::first()->media)->source->toBe(MediaSource::Member)->credit->toBe('Sandy Toes');
    $this->get('/beaches/navarre-beach')->assertDontSee('Sunset at the pier');
});

it('requires the rights confirmation', function (): void { /* rights false → error 'Please confirm the photos are yours.' */ });
it('refuses a HEIC file', function (): void { /* UploadedFile::fake()->create('a.heic', 100, 'image/heic') → error on photos */ });

it('puts approved photos in the gallery and can make one the main photo', function (): void {
    $photo = GalleryPhoto::factory()->onBeach('navarre-beach')->pending()->create(['caption' => 'Sunset at the pier']);
    $this->actingAs(User::factory()->owner()->create());
    Livewire::test(ListGalleryPhotos::class)->callTableAction('approve', $photo);
    $this->get('/beaches/navarre-beach')->assertSee('Sunset at the pier')->assertSee('Photo: '.$photo->media->credit);
    Livewire::test(ListGalleryPhotos::class, ['activeTab' => 'approved'])->callTableAction('makeMain', $photo)
        ->assertNotified('This is now the main photo of Navarre Beach.');
    $this->get('/beaches/navarre-beach')->assertSee($photo->media->url(1600), false);   // hero picture
    app(RemovePhotoAction::class)->execute($photo->fresh());
    expect(Beach::where('slug', 'navarre-beach')->value('main_media_id'))->toBeNull();
});

it('keeps each member to their own photos', function (): void {
    $alice = User::factory()->create(); $bob = User::factory()->create();
    $hers = GalleryPhoto::factory()->onTown('destin')->for($alice)->create();
    $this->actingAs($bob);
    Livewire::test(ListPhotos::class)->assertCanNotSeeTableRecords([$hers]);
    expect(fn () => app(RemovePhotoAction::class)->execute($hers, $bob))->toThrow(AuthorizationException::class);
});

it('invites the first photo', function (): void { /* town page with none → 'No photos yet. Be the first to share one.' and the upload link with ?place=town:{id} */ });
```

The width `1600` in the hero assertion stands for whatever variant the hero's `<x-site.picture>` selects; assert the `src` the hero renders. The factory states are `onTown(string $slug)`, `onBeach(string $slug)` and `pending()`; the default is approved, with a `MediaFactory` member picture.

- [ ] **Step 2: Run to verify they fail.** `--filter='UploadPhotos|MemberPhotoScope|PhotoReview|PhotoGallerySection'`: FAIL.
- [ ] **Step 3: Implement** the migrations, model, repository, actions, both resources, the section, the hero and the SEO change. Ask the owner before updating the listed existing tests.
- [ ] **Step 4: Run to verify they pass.** Same filter, then the whole suite: PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(members): photo submissions, page galleries and the main photo"`

---

### Task 10: Browser suite and phase gate

**Files:**
- Modify: `app/Console/Commands/BrowserSeedCommand.php`. It also seeds:
  - members: a verified member "E2E Member" (`MEMBER_EMAIL = 'member@e2e.test'`, `MEMBER_PASSWORD = 'e2e-password-123'`) and a pending event by them, "E2E Pending Cleanup"
  - three listed events relative to seed time, in the Destin area (Destin, Niceville), each titled "E2E …": one on the coming weekend (Saturday 7 PM), one all-day on the coming weekend in Niceville, and one next Wednesday
  - an approved gallery photo of Navarre Beach, a GD-generated 1200×800 PNG through `MediaUploader`, credited "E2E Member"
- Modify: `tests/Feature/Console/BrowserSeedCommandTest.php`.
- Create: `tests/Browser/{events,account}.spec.ts`.
- Modify:
  - `tests/Browser/auth.setup.ts`: also signs the member in at `/account/login` and saves `MEMBER_SESSION`.
  - `tests/Browser/support/axe.ts`: `MEMBER`, `MEMBER_SESSION`.
  - `tests/Browser/admin.spec.ts`.
- Create: `docs/manual-testing/2026-12-phase1c.md`.

**Interfaces:**
- Consumes: everything above.

- [ ] **Step 1: Write the seed command test.** It covers four things:
  - The command is idempotent.
  - It still refuses outside `local`/`testing`.
  - It seeds the member, the three listed events, the pending event and the Navarre Beach photo.
  - The `TownWeekendController` for Destin, at seed time, shows both weekend events.

  Run it to fail, implement, then run it to pass.
- [ ] **Step 2: Write the Playwright specs.** They run in both projects, use `getByRole`/`getByLabel`, and run axe on every page (no serious or critical violations):
  - `events.spec.ts`:
    - `/events` shows the area chips and the E2E events under day headings.
    - An event page shows its time, venue, map region and `application/ld+json`.
    - `/towns/destin/this-weekend` shows "This weekend in Destin" and both weekend events.
    - The Destin town page shows the "This weekend" cards and links to the weekend page.
    - "Events" is in the menu (desktop) and the tabs (mobile).
  - `account.spec.ts` (with `MEMBER_SESSION`):
    - `/account` shows "Your account".
    - The member submits an event (Destin, next month, 6:00 PM) and sees it in "My events" as "Waiting for review".
    - The member uploads a PNG (`tests/Browser/support/photo.png`, 800×600) to Navarre Beach with the confirmation checked and sees "Thanks! Your photos will appear once they're reviewed.".
    - Signed out, `/account/register` shows the "Display name" field.
  - `admin.spec.ts` (extend): the owner opens Events → "Waiting for review", approves "E2E Pending Cleanup", and its page then answers `/events/{slug}`. The owner also opens Member photos and sees the Navarre Beach photo under "Approved".
- [ ] **Step 3: Run the browser suite.**

Run: `docker compose exec app php artisan lec:browser:seed && docker compose --profile e2e run --rm playwright npx playwright test`
Expected: every spec passes in both projects.

- [ ] **Step 4: Run the full gate.**

Run: `docker compose exec app php -d memory_limit=3G artisan test --parallel --coverage --min=95 && docker compose exec app vendor/bin/phpstan analyse && docker compose exec app vendor/bin/pint --test`
Expected: all green, with coverage ≥ 95 %. Close gaps with tests, never exclusions.

- [ ] **Step 5: Write down the manual check.** Create `docs/manual-testing/2026-12-phase1c.md`. Each step ends with its expected result marked ✅:
  1. Run `lec:import --all` live and open Data feeds: six feeds are green, and Ticketmaster shows "Not connected.".
  2. Open `/events` and three event pages from different feeds at 390 px in a real browser, and check the times against each source's own page.
  3. Sign up a new member on `/account/register`: the verification mail appears in `storage/logs/laravel.log` (the `log` mailer), and following its link opens the account area.
  4. Submit an event and a photo as that member, approve both as the owner, and check the event page, the gallery, the approval mail in the log and "Make main photo" on the beach page.
  5. Rename an imported event in the dashboard, run its feed again, and check that the title is kept.
- [ ] **Step 6: Commit.**

```bash
git add -A && git commit -m "test: events and members browser suite, seed data and Phase 1C gate"
```

---

## Before launch (owner, not code)

- **Ticketmaster key:** create a free account on developer.ticketmaster.com and set `LEC_TICKETMASTER_KEY` in the server's `.env`. Events from Ticketmaster then start on the next scheduled run, and Data feeds turns green.
  - The terms forbid "deriving revenues from the use or provision of the Ticketmaster API". Ask Ticketmaster (Contact Us, or through their affiliate program on Impact) whether an ad-supported guide that links to their ticket pages is fine.
  - Joining the affiliate program also earns commissions on those links.
- **Mail for members:** sign-up needs a verification email. Configure a transactional mail service (the `MAIL_*` settings; PrettyLeads uses Resend) and SPF/DKIM for the domain before members can join. In development, mails go to the log.
- **More event feeds:** these have no open feed, so a partner feed or an agreement is the way to add them:
  - Destin-Fort Walton Beach CVB, the City of Destin, Visit Pensacola and the Navarre Beach Area Chamber.
  - Visit South Walton's terms forbid republishing; it can be added only with written permission.
- **Privacy policy:** Ticketmaster's terms require one that discloses data collection and third-party ads and cookies. It is planned in 1E.
