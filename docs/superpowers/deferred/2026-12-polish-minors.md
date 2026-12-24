# Pre-launch polish: deferred minors

These came from the final whole-branch review of the pre-launch polish (`polish-before-launch`). None blocks launch. Each item names the file, the problem and the fix.

## Maps

1. **A cluster opened from the keyboard can still move focus up to 3 s later.**
   - Where: `resources/js/map.js`, `keepFocusInMap()`. If none of the opened cluster's targets has its center inside the map after the zoom, the cluster stays "opened" for 3 s, and the next `moveend` or `animationend` moves focus (for example when a popup pans the map).
   - Fix: also clear `opened` on the first `moveend` after the zoom, whether or not a target was found.

## Imports

2. **Tribe paging stops silently on a host mismatch.**
   - Where: `TribeReader::nextPage()`. A feed configured as `example.com` whose WordPress answers with `www.example.com` in `next_rest_url` stops after page 1, and later pages' events get marked missing. Today's two feeds (Seaside, Mexico Beach) page on their own host.
   - Fix: add an `ImportResult` warning when a next page is refused; consider treating `www.` as the same host.
3. **Earlier Wikimedia imports keep a credit with no author.**
   - Where: `WikimediaPicturesImporter`. The new rule (skip CC BY files with no author) applies only to files not yet stored.
   - Fix: re-check stored CC BY pictures with an empty author on the next import, or list them on the dashboard.

## Events

4. **Saving a "Time TBA" event in the admin turns it into "All day".**
   - Where: `SaveEventAction` resets `time_tba` to false whenever the owner's form sends the time fields, which it always does. The next import restores it.
   - Fix: only reset `time_tba` when a time field actually changes, or give the owner a "Time TBA" toggle.
5. **The member daily limit's cache window is fixed, not rolling.**
   - Where: `SubmitEventAction`. `RateLimiter::hit` starts a 24-hour window at the first share and doesn't extend it. The count query keeps the rolling rule for events that still exist, so only withdrawn events fall back to the fixed window. Clearing the cache also resets it.
   - Fix: none needed unless members abuse withdraw-and-resubmit; then store submissions in a table.

## Code

6. **`ripTodayFor()` duplicates `ripToday()`.**
   - Where: `BeachConditionsService`. The plan said `ripToday()` should delegate to the batch method; the two paths can drift, and the batch path skips `used()`.
   - Fix: make `ripToday($beach)` return `ripTodayFor([$beach])[$beach->id]`.
7. **Copied docblocks.**
   - Where: `ListEvents::getTitle()` and `ListPhotos::getTitle()` say "My places". In `HouseAdResource`, the `categoriesLine()` docblock sits under the old `areasLine()` one, so `areasLine()` lost its doc.
   - Fix: correct the three docblocks.
8. **The settings action doesn't check the default town.**
   - Where: `SaveSettingsAction` accepts any string for `site.default_town_slug`; only the Select limits it to towns.
   - Fix: refuse a slug that is not a visible town (or the current value), once the settings tests seed towns.

## Tests

9. **LaunchCheckCommandTest fails now and then under `--parallel` with a QueryException.**
   - Seen 2 times in about 13 parallel runs during the polish; it passes alone and in every later run. The error text wasn't captured.
   - Fix: when it shows up again, keep the full output (`--parallel` log), then find the shared state.
