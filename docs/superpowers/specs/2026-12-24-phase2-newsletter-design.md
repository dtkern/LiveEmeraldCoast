# Phase 2: The weekly newsletter — design

Date: 2026-12-24
Status: written up from the brainstorm with the owner on 2026-12-23/24.

This builds Phase 2 of `2026-12-18-liveemeraldcoast-design.md` (section 6.6). Where the two disagree, this document wins.

## 1. Intent

Every Thursday morning each subscriber gets one email for the weekend: events across their areas, places worth a try, something to book, and the beach and weather outlook. It is a reason to come back to the site every week, and a revenue stream: the email carries sponsored cards, sold later in Phase 3, and the owner's own ads until then.

It runs on its own. The issue builds itself on Wednesday, the owner gets a preview, and it sends on Thursday unless the owner pauses it. The owner can write a note into any issue, for every area or for one area, when something is going on. A week with no note is normal.

Sign-up (Phase 1E-a) already collects subscribers, each with a confirmed address, a home area and any extra areas.

## 2. Goals, non-goals, anti-goals

**Goals**
- A weekly issue that assembles itself, is previewed and pausable, and goes out without any action.
- Optional owner notes, per area and for everyone.
- One combined email per subscriber, home area plus extras.
- One-click unsubscribe and a page to change areas, both without a login.
- Bounces and complaints keep the list clean automatically.
- Per-issue numbers in the dashboard, collected so Phase 3 can report ad views and clicks.

**Non-goals (this plan)**
- Automatic Thursday social posts (spec 6.11). They wait on Meta and X accounts and app reviews, and get their own plan.
- Selling newsletter ads (Phase 3). This plan adds the two newsletter slots and fills them with the owner's own ads.
- A public archive of past issues on the site.
- A send time per subscriber, or a daily edition.

**Anti-goals**
- Hurting the domain's mail reputation: complaints, mail to dead addresses, a hard-to-find unsubscribe (spec 3).
- Stale content: an event cancelled after the preview still going out.
- "New" places that are not new (see 5.2).
- Needing the owner every week.
- An email Gmail clips, which hides the unsubscribe link at the bottom.

## 3. Constraints

- The project's stack and rules (`AGENTS.md`): Laravel 13, Filament 5, entry points → Action/Service/Orchestrator → Repository → Model; no vendor SDKs (external calls through `Illuminate\Http\Client`); GD for images; `mews/purifier` for HTML; 95 % coverage; Larastan level 6; Playwright with axe at 390 and 1366 px; Lighthouse on public pages.
- Law and mailbox rules: CAN-SPAM (a valid postal address in every issue, a working unsubscribe honored promptly); Gmail and Yahoo bulk-sender rules (SPF, DKIM, DMARC, `List-Unsubscribe` with `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, complaints under 0.3 %).
- Everything is Central time (`America/Chicago`); storage is UTC.
- Email clients: Outlook on Windows does not show WebP; Gmail clips an email whose HTML passes about 102 KB.

## 4. Approaches considered

### 4.1 Who sends the newsletter

- **A. Resend for everything.** One account, already planned for sign-up mail; simple signed webhooks; $20/month for 50,000 emails.
- **B. Amazon SES for the newsletter, Resend for sign-up mail.** Cheapest at volume (about $0.10–0.16 per 1,000); a new account starts in Amazon's sandbox and needs approval; Laravel's SES mailer needs the AWS SDK, which the project rules forbid, so it goes over SMTP; bounce notices come through Amazon SNS, whose signatures the site checks itself.
- **C. Postmark for everything.** Separate transactional and broadcast streams by design; $15/month for 10,000, about $55 for 50,000.

**Picked by the owner: B, Amazon SES.** A self-hosted mail server was ruled out: VPS addresses are often blocklisted and port 25 is often blocked.

### 4.2 "New places"

OpenStreetMap, the source of places, has no opening dates; "new" can only mean "new to our database", so the launch import makes everything new, and a long-open restaurant someone just mapped would show as new.

- **A. "New to the guide"**, honestly labeled, capped, skipped for weeks after the first import.
- **B. "Places to try"**: a rotating pick of places with photos in the subscriber's areas, not repeated for several weeks; the owner can pin one.
- **C. Both**: owner-marked openings first, then the rotation.

**Picked by the owner: B.**

### 4.3 The email's look

Three mockups (`mockups/newsletter-email-layout.html`): A, a text-first weekend planner; B, a magazine with photos throughout; C, beach outlook first, then A's lists.

**Picked by the owner: B, the magazine.**

### 4.4 How an issue is held (my call)

- **Content chosen per area on Wednesday, rendered per subscriber at send (picked).** The build stores, for each area, which events, places, activity and ads it shows. At send, each subscriber's email is put together from their areas' picks, with their own unsubscribe and tracking links. The number of area combinations stays small, and the preview shows exactly the picks that go out.
- Rendering one stored HTML per area combination was dropped: every subscriber needs their own links anyway.
- Building everything at send time was dropped: the owner would preview something other than what goes out.

## 5. The design

### 5.1 The weekly cycle

- **An issue** is one week's newsletter, identified by its Thursday (`sends_on`). An issue row exists as soon as the owner opens a future week to write a note, or when the build runs.
- **Wednesday build** (default 12:00 Central): picks the content of each area (5.2), creates the issue if needed, and mails the owner a preview: one email listing each home area's version with a link to the dashboard. The preview mail goes through the ordinary mailer (Resend), not SES.
- **The owner's window**, Wednesday to the send: read the preview in the dashboard, add or change notes (the preview updates), pause this week, or press "Rebuild" to pick the content again.
- **Pause** skips this week only. The next week builds and sends as usual. A paused issue can be resumed until its send time; after that it stays skipped.
- **Stop sending** (my call): once sending has started, the owner can stop it. Batches not yet run are dropped, and the issue ends as "stopped", partly sent, with its numbers for those who got it. Every batch checks the issue's state before it sends.
- **Rebuild** (my call) runs the same picking rules against today's data: it picks up events approved, added or hidden since the build, and is deterministic (the same data gives the same picks). To swap a place the owner doesn't want, they pin another; a pin, a note or a subject change shows in the preview at once, without a rebuild. An issue's own picks never count against its own 8-week rotation.
- **Missed runs** (my call): if no build exists at send time (the build failed, the server was down, or the newsletter was switched on after the build time), the send builds first and goes out without a preview; the owner gets the usual preview mail marked "sent without a preview". A send missed at its time catches up on the next scheduler run until 12:00 Central Thursday; after that the issue is "skipped" and the owner is mailed why. A build missed on Wednesday catches up the same way until the send.
- **Thursday send** (default 06:00 Central): for each confirmed subscriber, render and hand the email to SES (5.6). At send time, every event, place or activity hidden, removed or (for events) cancelled since the build is left out; nothing is added. The beach and weather outlook is read fresh at send time, because a Wednesday forecast of Sunday is stale by Thursday.
- **A master switch** (`newsletter.on` setting, off by default) keeps the build and the send from running before SES is approved. The launch check flags it.
- Build and send are idempotent: running either twice for the same week gives the same issue and sends nobody a second copy.
- Times are settings the owner can change; the days stay Wednesday and Thursday.

### 5.2 What each area's content is

For each area, from the towns in it:

- **Events**, grouped Friday, Saturday, Sunday and "Next week" (Monday to Thursday after the weekend). Listed events only. In each day, by start time.
- **Places to try (owner's choice: rotation)**: three listed places, two from Eat and one from Things to do (my call on the mix), not shown in that area's issues of the last 8 weeks. Places with their own main photo are picked first; the rest of the spots go to places without one, shown as text cards (5.3). Today almost no place has its own photo (dev database: 0 of 1,406 Eat, 8 of 185 Things to do), so most cards start as text and turn into photo cards as businesses claim listings and the owner uploads pictures. The owner can pin one place per area per issue; a pinned place takes the first spot and ignores the 8-week rule.
- **Things to do**: one activity, the best rated in the area not shown in the last 8 weeks. Left out when no activity source is connected.
- **Ad slots**: the home-area sponsor and the extra-area sponsor (5.4), picked for the area and the send date.
- **The beach and weather outlook** is not stored at build (see 5.1). Each area gets an outlook beach: an owner pick per area in the dashboard, defaulting to the area's first visible beach that has NWS data (my call).

### 5.3 One subscriber's email (layout B)

The approved mockup is `mockups/newsletter-email-layout.html`, option B. From top to bottom:

1. Header: site name, "{Home area} edition", the date.
2. The owner's note for everyone, then the note for the home area, when written.
3. The home-area sponsored card.
4. **Events** from the home area and all extra areas merged: an event in two of the subscriber's areas shows once. Each row has a thumbnail, title, time and a town tag. At most 10 rows with thumbnails, then up to 15 more as one-line rows, then "See all N events →" to the site's events page.
5. **Places to try**: three picture cards, from the home area.
6. **Things to do**: one card, from the home area.
7. **Beach and weather**: Friday, Saturday and Sunday for the home area's outlook beach: temperature and sky from the NWS forecast; rip current risk for the days the surf zone forecast covers (today and tomorrow only, so usually Friday); always "Check the posted flag at the beach".
8. **"Your {area} extras"**, once per extra area: that area's note, when written, and its sponsored card.
9. Footer: which areas this subscriber gets, "Change your areas", "Unsubscribe", the postal address.

Rules:
- A section with nothing in it is left out. An issue with no events still goes out, led by places and the outlook.
- Every item links to its page on the site; every link goes through the click counter (5.7).
- **Pictures (owner's decision: photo or text card)**: an item with its own picture shows it. A place without one shows a text card in the same grid: name, kind or cuisine, town, on a brand-colored card. It never shows a category stock picture. An event without a picture gets a date tile (weekday and day number on a brand color) in the thumbnail's spot. No town has a photo today, so the town photo is not used as a fallback. The site's WebP pictures get JPEG copies for email, made with GD at build time and kept per picture and width. Pictures that come as outside URLs (feed events, Viator activities) are used as given when they are https.
- The HTML stays under 90 KB, so Gmail never clips it. A test renders the largest possible issue and fails above that.
- There is a plain-text version of every email.
- Email HTML is tables with inline styles, built from Blade, in the site's palette and system fonts. It does not use the site's Tailwind build.
- **Subject**, generated: "This weekend in {home area}: {n} events" plus a weather phrase when one stands out ("sunny Saturday"). The owner can type a subject for an issue, used for every area; `{area}` in it becomes the home area's name (my call).
- From: the site name, at an address on the `news.` subdomain (`LEC_NEWSLETTER_FROM`).

### 5.4 Newsletter ad slots

- Two new `AdSlot` cases: **Newsletter home-area sponsor** and **Newsletter extra-area sponsor**. The owner's own ads (`HouseAd`) can be given these slots like any other, with their areas and dates.
- The pick uses the existing rule (`HouseAdRepository::pick`) for the area and the send date.
- The card is the email version of the sponsored card: photo, "Sponsored" label, headline, a line of text and a button. Its link carries `rel="nofollow sponsored"` where the email client honors it, and goes through the click counter like every link.
- An empty slot is left out.
- `lec:launch:check` counts both new slots in "Own ads in every slot".

### 5.5 Owner notes

- Per issue: one optional note for everyone, plus one optional note per area.
- A note is rich text (paragraphs, bold, italic, links, lists), cleaned by the HTML purifier, with one optional photo from the media library.
- Placement: the everyone note and the home-area note at the top; each extra area's note in that area's "extras" block. A subscriber never sees notes for areas they don't follow.
- Notes can be written for any week that hasn't sent, weeks ahead, up to the send time.
- No note, no box: the email is unchanged.

### 5.6 Sending through Amazon SES

- A mailer of its own, `newsletter`, configured as SMTP to SES (`LEC_NEWSLETTER_*` env settings). Sign-up mail keeps the default mailer. Locally and in tests the newsletter mailer is `log`/`array`.
- Each email carries:
  - `List-Unsubscribe` (the signed one-click URL, plus a `mailto:` only if the builder finds it needed) and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`;
  - the SES configuration set header, so SES reports events for it;
  - a header or tag that ties SES's reports back to the delivery row.
- The one-click POST comes from the mailbox provider without a CSRF token: that route is exempt from CSRF and checks only its signature.
- Sending runs on the queue in batches (my call: 50 per job), throttled to a configurable rate per second (SES gives a new account a low limit, about 14 a second). A job that fails retries without resending to those already sent.
- Only confirmed subscribers get the issue, as of the moment their batch runs.

### 5.7 Numbers, opens and clicks

- A **delivery** row per issue and subscriber: when it was handed to SES, its message id, delivered, opened (first time), bounced or complained.
- **Opens**: a tiny tracking image per email. Labeled "approximate" in the dashboard: Apple Mail loads images for privacy, and some clients block them.
- **Clicks**: every link goes through `/newsletter/c/{token}`, which records the click (delivery, link and when) and redirects. The token is signed and says where it goes, so a changed token cannot redirect elsewhere. Ad links are recorded with their ad, so Phase 3 can report ad clicks and views.
- **Per issue**, in the dashboard: sent, delivered, opened (approximate, unique), clicked (unique and per link), unsubscribed through this issue, bounced, complained.
- The privacy page's starter text gains a sentence on newsletter open and click counting. The legal seeder keeps owner edits, so the owner is told to add it to an edited page (before-launch list).

### 5.8 Bounces and complaints

- SES sends bounce, complaint and delivery reports to an Amazon SNS topic, which posts them to `POST /newsletter/ses` on the site (CSRF exempt).
- The site checks every SNS message's signature before acting: the signing certificate URL must be an https `sns.<region>.amazonaws.com` address; the signature is verified with OpenSSL against that certificate (cached). A message that fails the check is refused.
- An SNS subscription confirmation is confirmed automatically (the site calls its `SubscribeURL` through the HTTP client, after the signature check).
- **Hard bounce** or **complaint**: the subscriber is suppressed at once (a new status `Suppressed`, with the reason and time). **Soft bounce**: counted; three in a row suppress; a delivery resets the count.
- A suppressed address that signs up again goes back through the confirmation email (sent with Resend), like an unsubscribed one.
- Suppressed subscribers show in the Subscribers list with their reason.

### 5.9 Subscriber pages (public site)

- **Change your areas** (`/newsletter/areas/{subscriber}`, signed, no expiry, linked from every issue): shows the address, the home-area choice and the extra-area checkboxes, as on `/newsletter`, and a Save button. Changes apply from the next issue. Not indexed.
- **Unsubscribe** stays as built in 1E-a; its signed link from an issue also records which issue it came from.
- **Fixes carried in from 1E-a's deferred list**:
  - signed newsletter links must not reveal which subscriber ids exist: check the signature before loading the subscriber, so a bad signature always answers 403;
  - `/newsletter` goes into the sitemap.

### 5.10 Dashboard (Filament, group "Newsletter")

- **Issues**: upcoming and past weeks, each with its status (draft, built, paused, sending, sent, stopped, skipped) and, once sent, its numbers.
- **An issue's page**:
  - the notes editor: everyone, and one per area;
  - the subject override;
  - a pin per area for Places to try;
  - the preview: one home area at a time, with checkboxes to add extra areas and see a combined email exactly as it renders;
  - Pause / Resume, Stop sending, Rebuild, and "Send me a test", which sends the previewed version to the owner through SES;
  - after sending: the numbers and the top links.
- **Subscribers** (exists): gains the Suppressed status and reason.
- **Settings → Newsletter**: on/off switch, build time, send time, the postal address. Each area's outlook beach is set on the area's own form (Areas).
- **`lec:launch:check`**: ❌ when the newsletter is on and the postal address is empty or the SES mailer is not configured; ⚠️ while the newsletter is off, and when no SNS report has arrived within the 7 days after an issue was sent.

### 5.11 Commands and schedule

- `lec:newsletter:build {--week=}` and `lec:newsletter:send {--week=}`, both idempotent, for manual use. `lec:newsletter:run` runs every minute and applies the build, send, catch-up and skip rules from the time settings (Central), so a changed time takes effect without a deploy (my call).

## 6. Decisions

**Made by the owner**
- Amazon SES sends the newsletter; Resend stays for sign-up mail.
- "Places to try" (rotation, optional pin) instead of "new places".
- The owner can write a note per area and one for everyone; extra-area notes sit with that area's block, not at the top.
- The magazine layout (B).
- Items without a photo: a text card for places, a date tile for events (no stock pictures).
- Social posts are their own plan later (agreed with the rest of the scope: "Go ahead").

**My calls, open to correction**
- Pause skips one week only; Stop sending drops the batches not yet run.
- Rebuild is deterministic; a pin, note or subject change shows at once.
- Missed runs: send builds without a preview if needed; catch-up until Thursday 12:00, then skipped.
- Re-check at send: stale items left out, nothing added; the outlook read fresh at send.
- 10 events with thumbnails plus 15 one-line rows; 90 KB cap.
- Places mix (two Eat, one Things to do); 8-week rotation; one activity.
- Outlook beach per area, defaulting to the first beach with NWS data.
- Hard bounce or complaint suppresses at once; three soft bounces in a row.
- Subject override with `{area}`.
- Preview mail through Resend; "Send me a test" through SES.
- Master switch off by default.
- Batches of 50, a configurable send rate.

## 7. Left to the builder

- Table and column names, the delivery/click/link schema, how picks are stored (ids per area per issue), indexes.
- The NWS weather importer keeps only the current forecast period today. The outlook needs Friday to Sunday: extend it to keep the forecast periods it already fetches.
- How the signature check runs before route-model binding.
- The email's markup within layout B; the plain-text layout; the exact subject wording.
- Whether a `mailto:` unsubscribe is added.
- How the click token is built (signed URL or HMAC), so long as it can't be altered to redirect elsewhere.
- The SNS signature check details (SignatureVersion 1 and 2).
- Playwright coverage: the change-areas page and the dashboard issue page; a Lighthouse entry for the change-areas page.
- The runbook and launch-checklist steps the owner follows: AWS account, verifying `news.liveemeraldcoast.com` in SES (DKIM, a custom MAIL FROM for SPF alignment, DMARC), the sandbox exit request (with text the owner can paste), the configuration set, the SNS topic and its subscription to `/newsletter/ses`, the postal address, and switching the newsletter on.
