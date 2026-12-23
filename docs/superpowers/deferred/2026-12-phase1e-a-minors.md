# Deferred minors: Phase 1E-a build

These were found while building plan 1E-a (own ads, newsletter sign-up, legal pages and the
production stack; commits 593d317..2c41aee) and left for later. Each is small and none blocks
Phase 1E-a. Pick them up in a later plan or a polish pass, each with a failing test first.

Found and fixed during the build (each with a test that failed first):

- Behind Caddy, every signed newsletter link would answer 403 and the sign-up limit would count all
  visitors as one IP. The app now trusts the private-network proxy.
- The dashboard could not save a page whose text section holds a list (a Livewire nesting limit).
  This blocked editing the legal pages. The limit is now 32.
- The Own ads preview was empty while a photo was still uploading. The clickable thumbnail had no
  text for screen readers.

Waiting for the owner:

- **One existing test is blocked.** `SectionRegistryTest` › "renders every variant of every section
  type with sample data" expects every section to render something. The sponsored card renders
  nothing when no ad runs, as the plan requires. The proposed change is to create one running own ad
  before the loop (`HouseAd::factory()->create()`). Until it is approved, the suite has this one
  failure.

## Newsletter

1. **Mail scanners can confirm a sign-up.** The confirmation link confirms on GET. Some company mail
   filters open every link in a mail, which would confirm an address its owner never clicked. A
   confirm page with a button (a POST, like unsubscribe) would close this.
2. **`/newsletter` is not in the sitemap.** The page is indexable and linked from every footer, but
   no sitemap source lists it.

## Own ads

3. **The preview frame has a fixed height.** The dashboard preview is 680 px tall. A card with a
   short text leaves white space under it; a very long text could still be cut off. Sizing the frame
   to its content would fix both.
4. **The browser seed switches off the owner's ads.** `lec:browser:seed` deactivates every other
   running ad in the three slots so the suite sees its own. That only runs in local and testing, but
   on a dev database with real ads it switches them off without saying so.

## Site

5. **Three queries for the footer.** The footer looks up each legal page (privacy, terms, affiliate
   disclosure) on every request. One query, or a cached list, would do.

## Tests and tooling

6. **The current town within one test.** `CurrentTown` is resolved once per application. In a Pest
   test that makes several requests, a town chosen in one request is not re-read in the next. Tests
   work around it; a reset between requests would be truer.
7. **Signed links in the Playwright container.** Inside the container the site is `http://webserver`,
   so a confirmation link written for `localhost:8111` fails its signature there. The manual check
   followed it from the host instead.
8. **The media picker logs a CORS error** in the browser console in the dev container setup. The
   picker still works.
9. **Manual edits break the browser suite.** The legal-page seeder keeps owner edits, as it should.
   An edit made during a manual check (for example the privacy title) therefore makes `legal.spec.ts`
   fail until it is undone.
10. **Pint in a second checkout.** `pint --dirty` does not work in the container of a git worktree
    (git cannot read the worktree's `.git` file there). Run Pint on the changed files by path.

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
