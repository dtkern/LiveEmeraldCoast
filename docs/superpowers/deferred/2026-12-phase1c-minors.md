# Deferred minors: Phase 1C final review

These were found while building plan 1C (commits 213a8bd..dc23a68) and in its whole-branch
review, and left for later. Each is small and none blocks Phase 1C. Pick them up in a later
plan or a polish pass, each with a failing test first.

The review's two Important findings were fixed before merge:

- Member uploads now refuse a file path typed into the upload state.
- An owner's edited times are locked as one group.

## Members and uploads

1. **Orphaned member pictures.** Several cases leave the uploaded picture in the media library:
   - withdrawing a pending event;
   - replacing an event's photo;
   - declining or removing a gallery photo.

   Every event photo upload (up to 12 MB) stays on the public disk for good. Clean up member media that nothing uses any more.
2. ✅ **Done in the pre-launch polish.** **The daily event limit can be dodged.** Withdrawing deletes the event, so `submittedSinceCount` no longer counts it. A member who submits and then withdraws can go past 10 a day. Count withdrawals too, or soft-delete.
3. **Changing an email needs no verification.** A member can change their address on the profile page without verifying it again (Filament's default). Consider `emailChangeVerification()` once mail is set up.
4. **Profile edits skip the Action layer.** They save through Filament's own profile page, not an Action. This is consistent with Filament's sign-in and reset pages, but it departs from "writes go through an Action".

## Events

5. **Long recurring classes.** CivicPlus (City of Panama City) publishes some recurring classes as one timed event spanning months, for example "Line Dancing", Jan 8 1 PM – Jun 11 2 PM. They show in every "This weekend" until June. One possible rule: treat a timed event longer than 7 days as its first day only. The rule is the owner's call.
6. ✅ **Done in the pre-launch polish.** **The weekend empty text.** When only this weekend has nothing, the weekend section says "No upcoming events are listed for this area yet." "Nothing is listed for this weekend yet." would be truer.
7. **RSS all-day dates.** `RssReader` converts `pubDate` to Chicago time before taking the date. Taking the date exactly as the feed writes it is safer if a feed's offset is ever wrong.
8. **Duplicate matching.**
   - `EventMatcher` ignores the venue.
   - It also compares listings from the same feed. This is on purpose: Ticketmaster lists one show more than once, and the tests fold such copies.

   As a result, two different events with the same title in one town, within an hour of each other, can fold into one. Possible guards, both for the owner to decide:
   - don't match when both venues are set and differ;
   - match same-feed listings only when their venues agree.
9. **Duplicate loops.** `SaveEventAction` stops an event from being its own duplicate. It does not stop A → B together with B → A, which makes an endless 301 loop. Only the owner can cause it.
10. ✅ **Done in the pre-launch polish (Ticketmaster `timeTBA`; `noSpecificTime` stays "All day").** **"Time TBA" reads "All day".** Ticketmaster events with `timeTBA` or `noSpecificTime` are labeled "All day". "Time TBA" would be truer.
11. ✅ **Done in the pre-launch polish.** **Hidden towns.** Events already filed in a town the owner later hides stay on `/events?area=all` and in the sitemap. Sections and imports already skip hidden towns.
12. ✅ **Done in the pre-launch polish.** **Weekend pages in the sitemap.** `TownSitemapSource` lists `/towns/{town}/this-weekend` even when the town's page is noindex. Follow the same rule as the town page.
13. ✅ **Done in the pre-launch polish.** **Tribe feed paging.** `TribeReader` follows `next_rest_url` from the response to any host. Keep it on the feed's own host.
14. ✅ **Done in the pre-launch polish.** **Queries per event card.** `EventRepository::listedInTowns` eager-loads only `town`, but the card reads `image`. That is up to 200 extra queries on a weekend page. Add `image` to the eager load.

## Tests

15. **Test gaps against the review focus.**
    - Rejected, removed and postponed events are checked only through the shared listing rule. Nothing checks them on `/events`, "This weekend", the sections or the sitemap.
    - No test submits a `data:` link.
    - The 404 when removing another member's photo is tested only at the Action level.
16. **Sign-in limit in browser reruns.** Running the Playwright suite several times within a minute trips the admin sign-in limit (5 a minute): each run signs the owner in twice. Wait a minute between runs.

## Before launch (owner, not code)

- **Ticketmaster key.**
  - Create a free account on developer.ticketmaster.com and set `LEC_TICKETMASTER_KEY` in the server's `.env`.
  - Ticketmaster events then arrive on the next scheduled run, and Data feeds turns green.
  - The terms forbid "deriving revenues from the use or provision of the Ticketmaster API". Ask Ticketmaster (Contact Us, or through their affiliate program on Impact) whether an ad-supported guide that links to their ticket pages is fine. Joining the affiliate program also earns commissions on those links.
- **Mail for members.**
  - Sign-up sends a verification email. Before members can join, configure a transactional mail service (the `MAIL_*` settings; PrettyLeads uses Resend) and SPF/DKIM for the domain.
  - In development, mails go to the log.
- **More event feeds.** These have no open feed, so a partner feed or an agreement is needed:
  - Destin-Fort Walton Beach CVB, the City of Destin, Visit Pensacola and the Navarre Beach Area Chamber.
  - Visit South Walton's terms forbid republishing. It can be added only with written permission.
- **Privacy policy.** Ticketmaster's terms require one that discloses data collection, third-party ads and cookies. It is planned in 1E.
- **The home page's "This weekend" section.** The existing home page predates the seeder's new section. Add "Events in this area" to it in the page editor.
