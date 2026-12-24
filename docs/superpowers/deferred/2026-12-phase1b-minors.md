# Deferred minors: Phase 1B final review

Found by the whole-branch review of plan 1B (commits 747acac..53b3d4c) and
left for later. Each is small; none blocks Phase 1B. Pick them up in a later
plan or a polish pass, each with a failing test first.

(Phase 1A's item 11, `lec:browser:seed` refusing only production, was done in
Phase 1B: it now runs only in `local` and `testing`.)

1. ✅ **Done in the pre-launch polish (the rip risk per beach and the duplicate column; `forBeach()` twice is still open).** **Repeated queries per page.**
   - `/beaches` runs one surf-zone query per beach through `BeachConditionsService::ripToday()`. Batch the zones with `ConditionsReadingRepository::findMany()`.
   - Beach and town pages compute `forBeach()` twice, once for the strip and once for the conditions section. Compute it once per request.
   - The access point table's Attention column lazy-loads `duplicateOf` on every row. Eager-load it.
2. **Owner placeholders reach visitors.** An owner page with no beach chosen, seen by a visitor with no town, shows "No beach is chosen for this map." and "No beaches to show here." Show these only in previews (`$context->isPreview`), or fall back to a default beach.
3. **"Updated" time counts unshown data.** `BeachConditionsService::surfZone()` and `tides()` record `fetched_at` even when nothing from the reading is shown. The panel's "Updated" time can then belong to a source that shows nothing. Record it only when the reading is used.
4. **Test gaps.**
   - The Review Focus 5 test (`BeachPageTest`, "renders a beach with nothing linked") doesn't assert the flag notice or that the map is centered on the beach.
   - `TidesImporterTest` and `UvImporterTest` never run at `2026-12-22 05:30 UTC`. Add a tide test asserting `begin_date=20261222`.
5. ✅ **Done in the pre-launch polish.** **Credits next to NWS data.** The rip current chips on `/beaches`, in `beaches_nearby` and in the conditions strip show NWS data without a credit line. The plan's rule is that credits appear wherever the data is shown.
6. **SEO default copy reads badly.** `SeoMetaBuilder::forBeach` gives:
   - "Navarre Beach beach conditions and access"
   - "…at Navarre Beach in Navarre Beach, Florida."
   - For Alys Beach, which has no public access, it promises "every public beach access with parking and restrooms".

   It is the plan's exact wording, so the new wording is the owner's call.
7. ✅ **Done in the pre-launch polish (earlier, in 1E-a: `retry_after` 660 s).** **Queue time limits during an outage.**
   - The limits don't fit together: `RunImportJob::$timeout` is 600, `DB_QUEUE_RETRY_AFTER` defaults to 90, and the worker runs with `--timeout=120`.
   - During a long NWS outage a weather run can be killed. That leaves an import run stuck at "running" and the source locked for 15 minutes.
   - Fix: raise `retry_after` to at least 660 s, and give multi-call importers a time budget or stop them after a few consecutive failures.
8. **An offshore beach looks unlinked.** The admin shows "NWS zone: Not linked yet" for a beach that is linked but offshore. The offshore warning appears only in the run that linked it.
9. **Browser suite on the dev database.** The beaches spec accepts any rip current risk, and markers equal to the listed cards (at least six), because the scheduler refreshes the seeded readings while the suite runs. Running `lec:browser:seed` and the suite with the worker and scheduler stopped, or on a separate database, would let it assert the seeded values exactly.
10. ✅ **Done in the pre-launch polish.** **Blank water-quality link.** A Florida Health site with an empty `Link` is stored with an empty `results_url`, so its beach shows an empty "see the latest results" link. Hide the link when it is empty.

## Before launch (owner, not code)

- **Stadia Maps:** take the Starter plan ($20 a month, 1,000,000 tiles) and add the production domain, and any staging domain, under the property's authentication.
- **`LEC_SOURCES_CONTACT`:** set it in the server's `.env` to an address the agencies can reach (NWS asks clients for one).
- **Beach flags:** no county publishes a flag feed, so the site shows the risk and "Check the posted flag at the beach". If South Walton Fire District gives written permission, a later plan can read its flag.
- **Water quality:** Florida Health publishes results only on pages that forbid automated access, so the site links to them. If FDOH offers a feed or permission, a later plan can show the numbers.
