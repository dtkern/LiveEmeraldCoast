# Deferred minors: Phase 1A final review

Found by the whole-branch review of plan 1A (commits f9be748..16bdc25) and
left for a later review. Each is small; none blocks Phase 1A. Pick them up
in a later plan or a polish pass, each with a failing test first.

1. ✅ **Done in the pre-launch polish.** **Stale sponsor rel.** `SavePageAction` uses `$validated['sponsored_by'] ?? $page->sponsored_by`, so clearing the sponsor falls back to the old one; `ExternalLinkRel` only adds rel values, so `nofollow sponsored` stays on links after a page or post stops being sponsored. (`SavePostAction` already uses `array_key_exists`.)
2. ✅ **Done in the pre-launch polish.** **Picture credits.** The post page prints the cover credit twice (`<x-site.picture>` and `site/blog/show.blade.php`); in `hero/full_bleed` the credit sits in the flex row beside the headline.
3. **Default town setting.** `site.default_town_slug` is free text validated as a string; a typo silently falls back to the first visible town. Make it a Select of visible towns with an `exists` rule.
4. **Previews.** An intro page preview renders as a standalone page (no automatic hero or sections, canonical `/`); previews show the last saved version, not unsaved edits.
5. **Repeated queries per page.** `AreaRepository::ordered()` runs for the footer, the picker and each `towns_in_area` section; `SectionRegistry::all()` is rebuilt on every `find()`; galleries and link cards load each picture separately.
6. **Layering exceptions.** Direct Eloquent calls in `BrowserSeedCommand`, `AreaResource` and `TownResource`.
7. **Rich text edge cases.** The purifier keeps `<img src>` from any host (hotlinked pictures skip the media library and its credits); `<h1>` is flattened to bare text.
8. **Anchor collisions.** A rich-text anchor `main` or `town-picker` duplicates the skip link's or the picker's id.
9. **Blog lists.** `/blog` links empty categories; `/blog?page=999` answers 200 "No posts yet" instead of 404.
10. **Changing a published page's slug** leaves the old address as a 404 with no redirect created or offered.
11. **`lec:browser:seed` refuses only production.** On a staging server it would create an owner with a known password and overwrite the home page. Restrict it to `local` and `testing`.
12. **Docblock.** `EditPage` says Publish and Unpublish both save first; only Publish does.
