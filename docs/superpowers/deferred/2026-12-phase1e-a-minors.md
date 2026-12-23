# Deferred minors: Phase 1E-a build

These were found while building plan 1E-a (own ads, newsletter sign-up, legal pages and the
production stack) and in its whole-branch review, and left for later. Each is small and none blocks
Phase 1E-a. Pick them up in a later plan or a polish pass, each with a failing test first.

Found and fixed during the build (each with a test that failed first):

- Behind Caddy, every signed newsletter link would answer 403 and the sign-up limit would count all
  visitors as one IP. The app now trusts the private-network proxy.
- The dashboard could not save a page whose text section holds a list (a Livewire nesting limit).
  This blocked editing the legal pages. The limit is now 32.
- The Own ads preview was empty while a photo was still uploading. The clickable thumbnail had no
  text for screen readers.

The review's Important findings were fixed before merge:

- IPv6 visitors now keep their own address (the Docker network has an IPv6 side; the runbook checks
  real client addresses after a deploy).
- The mailed link shows a "Confirm my subscription" button; only the signed button confirms, so mail
  scanners can no longer confirm an address.
- A double-click on the sign-up form ends on one subscriber instead of an error page.
- Only the forwarded client, host and scheme headers are trusted (not port or prefix).
- Pages without a session (unrouted 404s) link to the newsletter page instead of showing a form that
  cannot post.
- Caddy gets the ACME email.
- The deploy migrates with the new image before switching, and the worker gets 630 s to finish a job.
- Signing up again after unsubscribing keeps the opt-out time until the address confirms.

Waiting for the owner:

- **One existing test is blocked.** `SectionRegistryTest` › "renders every variant of every section
  type with sample data" expects every section to render something. The sponsored card renders
  nothing when no ad runs, as the plan requires. The proposed change is to create one running own ad
  before the loop (`HouseAd::factory()->create()`). Until it is approved, the suite has this one
  failure.

## Newsletter

1. **Signed links reveal which subscriber ids exist.** Route model binding runs before the signature
   check, so `/newsletter/confirm/{id}` and `/newsletter/unsubscribe/{id}` with a bad signature answer
   404 for an unknown id and 403 for a known one. Check the signature first, or bind after it.
2. **`/newsletter` is not in the sitemap.** The page is indexable and linked from every footer, but
   no sitemap source lists it.

## Own ads

3. **The preview frame has a fixed height.** The dashboard preview is 680 px tall. A card with a
   short text leaves white space under it; a very long text could still be cut off. Sizing the frame
   to its content would fix both.
4. **The browser seed reaches past the layers and switches off more than it says.**
   `SeedBrowserHouseAdsAction` builds its query in the Action (`where('is_active', …)`,
   `whereNotIn('headline', …)` on the repository's builder) instead of a repository method. It also
   deactivates every other running ad, whatever its slots, category-sponsor-only ones included, not
   just the ads in the three slots it fills. It only runs in local and testing, but on a dev database
   with real ads it switches them off without saying so.
5. **"Category sponsor" can be picked but shows nowhere.** Nothing renders the CategorySponsor slot
   in 1E-a. Add helper text on the slot ("shown once category pages exist") or hide it until then.

## Site

6. **Three queries for the footer.** The footer looks up each legal page (privacy, terms, affiliate
   disclosure) on every request. One query, or a cached list, would do.
7. **An orphaned docblock.** In `SeoMetaBuilder`, `forNewsletter()` was inserted between
   `forPost()`'s docblock and `forPost()`, so the post docblock sits above the newsletter method.

## Tests and tooling

8. **The current town within one test.** `CurrentTown` is resolved once per application. In a Pest
   test that makes several requests, a town chosen in one request is not re-read in the next.
9. **Signed links in the Playwright container.** Inside the container the site is `http://webserver`,
   so a confirmation link written for `localhost:8111` fails its signature there. The manual check
   followed it from the host instead.
10. **The media picker logs a CORS error** in the browser console in the dev container setup. The
    picker still works.
11. **Manual edits break the browser suite.** The legal-page seeder keeps owner edits, as it should.
    An edit made during a manual check (for example the privacy title) therefore makes `legal.spec.ts`
    fail until it is undone.
12. **Pint in a second checkout.** `pint --dirty` does not work in the container of a git worktree
    (git cannot read the worktree's `.git` file there). Run Pint on the changed files by path.
13. **A flaky conditions test (from 1B).** `BeachConditionsSectionTest` › "takes the page's beach,
    else the beach nearest the page's town" gives its first beach random coordinates (latitude
    30.0–30.6, longitude −87.4 to −85.4). Now and then that beach lands nearer the test town than
    "Perdido Test Beach" and the test fails. It failed once in about eight full runs here. Fixing it
    means pinning that beach's coordinates in the test, which needs the owner's approval.

## Before launch (owner, not code)

- **A VPS and the domain's DNS.** The runbook (`docs/runbook.md`) walks through both. The owner runs
  every deploy.
- **The mail service for production**, for example Resend over SMTP, with SPF, DKIM and DMARC on the
  domain. Members' sign-up mail and the newsletter confirmation need it.
- **Review the three legal pages** in the dashboard before launch. The starter text is a draft, not
  legal advice. The contact address is the mail sender address until `site.contact_email` is set.
- **The existing home page predates the seeder's new section.** Add the "Sponsored card" section to
  it in the page editor.
- **Create your own ads** in Ads → Own ads, one or more for each slot, so no slot sits empty.
