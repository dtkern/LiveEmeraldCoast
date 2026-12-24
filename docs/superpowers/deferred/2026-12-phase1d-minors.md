# Deferred minors: Phase 1D final review

These were found while building plan 1D (commits e2f5d7b..HEAD) and in its whole-branch review,
and left for later. Each is small and none blocks Phase 1D. Pick them up in a later plan or a
polish pass, each with a failing test first.

The review's four Important findings were fixed before merge:

- A place name can no longer change the inner link of a network deep link. The search text is encoded once more for each level the link is nested.
- One person can no longer hide places from many IPv6 addresses:
  - reports and their limit count an IPv6 visitor by its /64 network;
  - the limit has a bucket of its own;
  - visitors whose reports the owner dismissed no longer count toward hiding that place again.
- The owner can read each report's note ("Read reports" on the Reports list).
- The owner can stop a member managing a place ("Stop … managing this page" on the place).

## Imports and data

1. ✅ **Done in the pre-launch polish.** **A partial Overpass answer.** Overpass can answer 200 with a `remark` ("runtime error: Query timed out / out of memory") and only part of the elements. When that part is above the 50 % guard, the missing places are hidden until the next good run. Fail the run when the remark holds "runtime error".
2. ✅ **Done in the pre-launch polish (Attribution is the fallback; a CC BY file with no author is skipped).** **Wikimedia credits without an author.** When `Artist` is empty, a CC BY or BY-SA picture is credited only with its license, which falls short of the license's attribution. The importer asks for `Attribution` and `Credit` but never reads them. Use them as a fallback, or skip BY files without an author.
3. ✅ **Done in the pre-launch polish.** **Viator's Retry-After.** `ViatorClient` sleeps as long as Viator's Retry-After says. Cap it at about 60 s.
4. ✅ **Done in the pre-launch polish (the confirmation names the business).** **Unlock gives back the business's fields too.** "Let OpenStreetMap update this again" also clears the locks on the fields the managing business changed, so the next import overwrites their hours and phone. The confirmation only says "your changes". Reword it, or unlock only the owner's fields.

## Pages and SEO

5. ✅ **Done in the pre-launch polish.** **The report box opens on any notice.** Any session `status` flash opens "Report a problem" and shows the notice inside it.
6. **Viator's rating in structured data.** An activity's JSON-LD repeats Viator's rating as `aggregateRating`, which Google's review-snippet rules discourage for third-party reviews. The risk is low: TouristTrip isn't eligible for review snippets.
7. **A wasted sitemap query.** `ActivitySitemapSource` loads every listed place only to read the latest `updated_at`.
8. ✅ **Done in the pre-launch polish.** **"My Places".** The account page heading title-cases the plural label. The menu says "My places".
9. **A town under two areas (from 1A).** Inlet Beach and Rosemary Beach are listed under both Panama City and Santa Rosa Beach in the town picker. A visitor in Rosemary Beach gets "Places to eat in Panama City".

## Google Places (switched off)

10. **Crawlers can spend the monthly cap.** Every page view takes a call, bots included, so a crawl can use the month's cap in hours. Skip known bots, or keep the answer briefly within Google's terms.
11. **Attribution wording.** Google's display policy asks for "Google Maps" attribution, and "Information from Google" may not meet it. Check this before switching the feature on.

## Code and tests

12. **A dead branch.** Both branches of `PictureResolver::forPlace` return the same thing, and the class doc describes a ranking the code doesn't do.
13. **A test that doesn't do what its name says.** `ReportPlaceTest` › "keeps an owner-confirmed closing through the next import" never runs an import.

## For the owner to decide

- **The business's photo replaces yours.** Decided 2026-12-22: it does. A managing business's upload becomes the main photo, and you can put yours back from the place page.
- **Activities without a key on a local machine.** On a local machine, activities are listed even without a Viator key, so seeded ones show. A staging copy run with `APP_ENV=local` would also list them.
