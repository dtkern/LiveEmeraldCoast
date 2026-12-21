# LiveEmeraldCoast.com — Design

Date: 2026-12-18
Status: approved by the owner on 2026-12-19

## 1. Intent

LiveEmeraldCoast.com is a local guide to Florida's Emerald Coast, Panama City to Pensacola: events, beach conditions and weather, beach access, restaurants, places to stay and things to do. It ships as a website and as an Android/iPhone app.

It is a business in its own right. It earns money from advertising (site, app, newsletter), affiliate commissions on bookings, and referrals. The owner is a real estate agent and will add a real estate section later to bring traffic to that business, but the guide must never read as a real estate site. People should come because it is the most useful thing to open before a beach day or a weekend out.

The owner wants it to run with as little of their own work as possible. Content comes in automatically from outside data sources; the owner writes the community and beach pages, approves submissions and ads, and sets prices.

## 2. Who it serves

- **Visitors** planning a trip or already here: what's on this weekend, which beach, where to eat, what to book.
- **Locals**: daily conditions, weekend plans, new places.
- **Local businesses**: advertise, get featured, submit their events.
- **The owner** (the only admin, "SuperAdmin"): runs the content, newsletter and ads from one dashboard; is also the main advertiser.

## 3. Goals, non-goals, anti-goals

**Goals**
- Fresh, automatically updated content for the whole coast, organized by area and town.
- Every page indexable, with owner-controlled SEO and social sharing previews.
- A weekly newsletter personalized by area.
- A self-serve ad marketplace for site, app and newsletter.
- Apps in both stores built from the same site.
- Revenue from day one through affiliate links and the owner's own ads in every slot.

**Non-goals (for now)**
- The real estate section (added later as ordinary pages and menu items; the structure must allow it, nothing more).
- Other admins or editors beyond the owner.
- User reviews, comments, forums.
- Programmatic ad networks (AdSense etc.).
- Languages other than US English.

**Anti-goals (failure even if it technically works)**
- It needs daily manual work from the owner to stay alive.
- It looks or feels like a real estate site, or pushes the agent business on readers.
- Stale data: past events still listed, closed places shown as open.
- Ads that are not clearly labeled, or affiliate links without disclosure.
- Breaking a data provider's terms (storing Google Places content, scraping sites that forbid it).
- A newsletter that damages the domain's email reputation (spam complaints, no easy unsubscribe).

## 4. Constraints

- **Same stack as PrettyLeads** (owner's decision): PHP 8.4, Laravel 13, Filament 5, Blade + Tailwind CSS 4 (Vite) + Alpine, Livewire where interactive, MySQL 8.4, `database` queue/cache/sessions, Docker Compose (custom, not Sail), Caddy for TLS, deployed to a VPS. External calls through `Illuminate\Http\Client`, no vendor SDKs. `intervention/image` for images, `mews/purifier` for HTML. Pest 4, Playwright, Pint, Larastan.
- **Independent project** (owner's decision): its own repository, database and deployment. It shares no code with PrettyLeads at runtime; the two will evolve separately.
- **One site, no multi-tenancy.** PrettyLeads is multi-brand; this is a single site. Do not carry the brand/tenant model over.
- **One departure from PrettyLeads**: PrettyLeads forbids a public JSON API. This project needs a small one for the app (device registration for push, saved items, nearby lookup). Keep it minimal; the site itself stays server-rendered.
- **Region**: Panama City to Pensacola (Bay, Walton, Okaloosa, Santa Rosa and Escambia counties).
- **Legal**: FTC rules on labeling sponsored content and disclosing affiliate links; CAN-SPAM plus Gmail/Yahoo bulk-sender rules (SPF, DKIM, DMARC, one-click unsubscribe); each data provider's terms (Section 6.2).

## 5. Approaches considered

How this project relates to PrettyLeads' code:

- **A. New standalone project, same stack, reusing PrettyLeads pieces by copying and adapting them.** Clean fit for a single-site guide; shared pieces end up duplicated. **Chosen by the owner**, because the two products are independent and will grow in different directions.
- **B. Build it inside PrettyLeads as another site.** Less code up front, but PrettyLeads is built around brands, seller leads, offers and service areas; everything would be bent around a model that doesn't fit, and an outage in one takes down the other. Rejected.
- **C. Extract the shared parts (page builder, SEO) into a common package.** No duplication, but heavy untangling work before this product has any users. Rejected for now.

**Worth copying from PrettyLeads and adapting** (paths relative to its repository): the section-based page builder (`app/Services/Content/SectionRegistry.php`, `SectionRenderer.php`, `PageSanitizer.php`, `app/Filament/App/Resources/Pages/Schemas/SectionBlocks.php`, `resources/views/site/sections/`); SEO (`app/Data/SeoMeta.php`, `app/Services/Seo/SeoMetaBuilder.php`, `RedirectResolver.php`, `app/Http/Middleware/CanonicalizeUrl.php`, `resources/views/site/seo/`); sitemap and robots; the image pipeline (`app/Services/Media`); the Stripe client (`app/Services/Stripe`); the budget guard for paid APIs (`app/Services/Budget`); Docker, Caddy and deploy setup (`docker/`, `compose*.yml`); test tooling and conventions (`AGENTS.md`, `tests/`). Strip the brand/tenant scoping when porting.

## 6. The product

### 6.1 Areas and towns

Six areas, each a town plus the towns around it:

1. Panama City
2. Santa Rosa Beach
3. Miramar Beach / Destin
4. Fort Walton Beach
5. Navarre
6. Pensacola

A town can belong to more than one area (example: Gulf Breeze in both Navarre and Pensacola). The owner manages areas and town membership in the dashboard. Every place, beach, event and activity has a location (lat/lng) and a town; its areas follow from the town.

The site has a town picker ("📍 Destin ▾") that sets the visitor's current area; distances ("12 mi") are measured from the picked town (or from the device location in the app).

**Beaches vs. access points** (my call). A **Beach** is its own record: a named beach visitors recognize (Henderson Beach State Park, Grayton Beach, Navarre Beach...), seeded from the access datasets and parks, curated by the owner (rename, merge, hide, add). Each beach groups its access points and carries the links to its conditions data (surf-zone forecast area, county flag source, tide station, water-quality sampling site). The Beaches tab, "beaches near you" and beach conditions work on Beaches. Access points have no pages of their own: every beach page shows its access points on one map, centered on that beach, each marker opening a small card with its details (parking, restrooms, walkover, ADA) and directions. The same map component serves every beach page.

**Town and beach pages** (my call). Each town and each beach has an automatic page built from a template (conditions, events, places, activities, map). The owner can add page-builder content to that page (an intro, photos, guides) that sits above or between the automatic sections; it is the same page, not a separate one. Fully custom pages (guides, the future real estate section) are ordinary page-builder pages.

### 6.2 Content sources

Everything is pulled automatically, refreshed on a schedule, and stored so each item has its own page, except where a provider forbids storage.

| Content | Source | Notes |
|---|---|---|
| Weather, alerts | National Weather Service API | Free. Hourly. |
| Rip current risk, surf | NWS Surf Zone Forecast | Free. Daily or more often. |
| Beach flag colors | County beach-safety sources where available | Flags are set locally by each county, not by NWS. Where no feed exists, show the NWS rip current risk only. Always show "Check the posted flag at the beach". |
| Tides, water temperature | NOAA CO-OPS (Tides & Currents) | Free. |
| UV index | EPA UV Index | Free. |
| Red tide, water quality | FWC red tide reports; Florida Dept. of Health Healthy Beaches advisories | Free. Also drives push alerts. |
| Beach access points | Florida DEP public beach access dataset; Walton County's beach access layer; other county GIS layers | Imported into the database; shown on their beach's map (no page per access point). |
| Events | Ticketmaster Discovery API; city and tourism-board calendar feeds (iCal/RSS) where they exist; user submissions (6.5) | Eventbrite no longer offers public search. No scraping where terms forbid it. |
| Restaurants, attractions | OpenStreetMap (stored base: name, address, cuisine, phone, website, often opening hours) + business-claimed listings (see Pictures) | OSM data needs attribution (ODbL). **Google Places is off at launch** (small budget, owner's decision); the code keeps a switch to turn it on later as live, visitor-only enrichment under a monthly cap (Google's terms allow storing only the place ID, require Google attribution, and forbid showing its data on a non-Google map). |
| Things to do (fishing trips, dolphin cruises, etc.) | Viator affiliate API (main); GetYourGuide partner API (second) | Each activity has a page with a "Book" button through the affiliate link. Commission per booking. |
| Places to stay | Hotels from OSM/Google as above; booking links through Expedia and Booking.com affiliate programs | Vacation rentals have no open data source. |

**Maps** (my call): Leaflet (as in PrettyLeads) on a paid map-tile service, about $25–50/month. OpenStreetMap's free tile servers don't allow a site's regular traffic.

**Pictures** (my call, since Google photos are off), in this order of preference:
1. The owner's own photos, uploaded in the dashboard.
2. Photos members submit to town and beach pages, once the owner approves them (6.5).
3. Photos that come with the source: Viator and GetYourGuide activities, Ticketmaster events, Expedia/Booking hotels (as their affiliate terms allow).
4. **Claimed listings**: any business can claim its place page for free with a member account, then upload photos and correct hours, phone and website (the owner approves the claim). This also keeps hours and open/closed status current, and is the natural upsell to a paid featured listing.
5. Wikimedia Commons, for beaches, parks, landmarks and towns (often linked from OSM through Wikidata). Free, with attribution and the license shown.
6. A free stock photo per category (Unsplash or Pexels, following their attribution and hotlinking rules) when nothing else exists.

Every stored image records its source, license and credit line, and the credit is shown where the license requires it.

**Reporting problems**: every place page has a "Report a problem" link (closed, wrong hours, wrong location). Reports go to the owner's queue; three reports of "closed" hide the place until the owner reviews it (my call). This covers the "closed places shown as open" risk without Google.

**Provider accounts**: the owner has none yet (Viator, GetYourGuide, Expedia, Booking.com, Ticketmaster). Build every integration against settings with placeholder keys and recorded test responses, as PrettyLeads does. A section whose source isn't connected still works: "Things to do" and "Stay" show OSM attractions and hotels without booking buttons, and the buttons appear once the owner is approved. The launch does not wait on affiliate approval. Before launch the owner creates the Ticketmaster key (free and instant), needed for events. The builder tells the owner when each other account is needed. NWS, NOAA, EPA, FWC, FL DOH, FDEP and OSM need no accounts.

Rules for every import:
- An import never overwrites what the owner edited by hand. The owner can enrich or override any imported item (photos, text, hide it).
- Past events drop off listings automatically; items a source stops returning are hidden, not deleted.
- The dashboard shows each source's last successful run and errors, so a broken feed is visible.
- The same event from two sources is shown once (matching method left to the builder).

### 6.3 Public site

**Look (owner's decision, from mockups in `mockups/`: `visual-style.html` shows the three directions, option C was picked; `visual-style-v2.html` is the approved result).** Palette from the approved mockup: navy `#0c2d3a` (text, buttons), teal `#13a89e` (accents, links), seafoam `#3cc3b5` / `#a8ece3` (hero gradient), deep teal `#0a6f73` / `#0c4f5c`, light band `#eef7f6`, muted text `#6b8790`, divider `#e6efef`. Typeface: a bold, clean sans-serif (web font left to the builder). The colors and type of "Modern Local" (seafoam/teal on white with deep navy, bold clean sans-serif, live conditions first) with the wide, open layout of "Golden Hour": a full-width hero with the menu over it, conditions as one strip across the bottom of the hero, edge-to-edge sections separated by space and thin lines rather than bordered boxes, and sponsored items as full-width bands. The mobile layout uses bottom tabs (Today, Beaches, Events, Do, Saved), which the app reuses.

**Main sections:** Home (conditions, this weekend, beaches near you, sponsored), Beaches, Events, Eat, Stay, Things to do, area and town pages, the blog, and owner-built pages.

**Every item has its own page**: each beach, event, place and activity (beach access points are shown on their beach's map instead), plus a "This weekend in [town]" page per town that updates itself. This is the main source of search traffic.

### 6.4 Page builder (CMS) and SEO

- The owner builds pages by stacking sections, each with a few layout styles, like PrettyLeads' page builder. There is a preview link, then Publish.
- **Live sections** (my proposal, owner agreed): "Events in this area", "Beach conditions", "Things to do nearby", "Beach access map", "Places to eat nearby". A community or beach page is the owner's writing plus content that updates itself.
- **A blog** with categories.
- **SEO on every page, including item pages**: title, description, canonical address, hide-from-search toggle, social share image, title and description (Open Graph, which Facebook, Instagram, LinkedIn and Pinterest read, plus X/Twitter card tags), and a preview of the share card in the editor. Sensible defaults are generated so the owner only overrides what they want.
- **Structured data** per page type: Event, Beach / TouristAttraction, Restaurant / LocalBusiness, LodgingBusiness, Article/BlogPosting, BreadcrumbList.
- Sitemap, robots file and a redirect manager, as in PrettyLeads.
- Site-wide settings: default share image, title suffix, links to the site's social profiles.

### 6.5 Accounts and event submissions

- **Members**: one free account type for people who submit events and for businesses that advertise. Newsletter subscribers and app users do not need an account.
- **Event submission**: a member fills in a form (title, date and time, venue/town, description, photo, link). It goes to the owner's approval queue; approved events go live. Members the owner marks as **trusted** skip the queue.
- **Photo submissions**: a member can upload their own photos to a town or beach page (one or several at a time, with an optional caption). Before uploading they confirm the photo is theirs and allow the site to show it; the credit line is their display name. Photos go to the owner's approval queue (trusted members skip it, as with events); approved photos join that page's gallery, and the owner can promote one to the page's main photo or remove it later. A rejection can carry a short note to the member.
- Submitting is free. A paid **boost** (pinned in listings, included in the newsletter) comes with the ad marketplace (Phase 3).

### 6.6 Weekly newsletter

- Sent weekly, **Thursday morning** (time configurable), so people can plan the weekend.
- Subscribers pick a **home area** and any extra areas. Signup needs a confirmation by email. Every issue has one-click unsubscribe and a link to change areas.
- **One combined email per subscriber**: events grouped by day (Friday, Saturday, Sunday, Next week) across all their areas, each tagged with its town and shown once even when the town is in two of their areas; then new places, a featured activity or two, and the beach and weather outlook.
- **Ad slots**: the top sponsor slot belongs to the subscriber's home area; one more slot for each extra area further down. Unsold slots show the owner's own ads.
- **Issues assemble themselves** (my proposal): the issue is built Wednesday, the owner gets a preview, and it sends on Thursday unless the owner pauses it. No action is needed for it to go out.
- **Sending** through a bulk email service (my proposal: Amazon SES; PrettyLeads' Resend setup is for transactional mail). Bounces and complaints automatically remove or suppress addresses.
- Signup forms collect subscribers from Phase 1, before the first issue goes out.

### 6.7 Ad marketplace

Self-serve (owner's decision): businesses buy without talking to the owner. The owner's only jobs are approving ads and setting prices.

**What can be bought** (owner sets the price of each, per area, per week):
- Website and app: home page feature, area page sponsor, category sponsor (for example "Fishing trips"), sponsored "Beach conditions" section, banners in the app.
- Newsletter: home-area sponsor slot, extra-area slot.
- Featured listing: a highlighted card in a category, as a **monthly subscription**, for local businesses not on Viator or Expedia.

**How a sale works:** pick a slot and area → see open weeks on a calendar → pay by card (Stripe, paid up front) → upload the ad → automatic checks → owner's approval queue → on approval it goes live on its start date; on rejection the payment is refunded automatically with the owner's note.

**Ad format: "sponsored cards"** rather than designed banners. The advertiser supplies one photo, a headline, a line of text, a link and a button label; the system lays it out to match the site, the app and the email. Every ad is labeled "Sponsored".

**Each slot has one advertiser per area per week** (my call, simplest to sell and explain). Unsold slots rotate the owner's own ads; the owner can create as many as they like at no cost.

**Advertiser dashboard:** views, clicks, upcoming dates, and "run again" in one click. Automatic emails: "goes live tomorrow", "ends in 3 days, renew?", weekly results. Clicks are counted through a redirect link; newsletter views are approximate (email open tracking).

### 6.8 Phone apps

- A **wrapper app built with Capacitor**, published to the Apple App Store and Google Play, showing the mobile site.
- To pass Apple's "minimum functionality" review it adds real phone features:
  - **Push alerts**: rip current or flag changes, storms, red tide or water-quality warnings, new events in the areas the user follows.
  - **"Near me"**: beaches and things to do around the device's location.
  - **Saved items that work offline**.
  - Native bottom tabs.
- **No ad buying or payment inside the app**; that stays on the website, so Apple's in-app purchase rules don't apply. Affiliate bookings open the provider's site and are allowed.
- Most changes ship through the website without an app update.
- Owner costs: Apple Developer account about $99/year, Google Play one-time $25.

### 6.9 Owner dashboard

One Filament admin for the owner:
- Pages, blog posts, menus, redirects, SEO defaults.
- Beaches, places, events and activities: browse, enrich, hide, override imported data.
- Approval queues: submitted events, ads.
- Areas and towns.
- Newsletter: subscribers, upcoming issue preview, pause, past issues and their numbers.
- Ads: price list, calendar of sold and open slots, house ads, revenue and results.
- Members: list, trusted flag.
- Data feeds: health and last run of each source; API keys and budget caps.

Members (event submitters, advertisers) use a separate, simpler area. How to split this (second Filament panel or plain pages) is left to the builder.

### 6.10 Revenue streams

1. Ads on site and app (6.7).
2. Newsletter sponsor slots (6.6).
3. Affiliate commissions: Viator, GetYourGuide, Expedia, Booking.com.
4. Monthly featured-listing subscriptions.
5. Paid event boosts.
6. Sponsored live sections ("Beach flags today, brought to you by…").
7. Sponsored guides ("Best brunch in Destin, presented by…"), built as ordinary pages with a "Sponsored" label.
8. Later: referral partnerships (property managers, insurance, movers, builders) alongside the real estate section.

The owner also advertises their own business in unsold slots at no cost.

### 6.11 Growth features

- Automatic item and town pages for search traffic (6.3).
- Beach health alerts as the daily reason to open the app (6.8).
- **Automatic social posts**: "This weekend on the Emerald Coast" posted every Thursday to the site's social accounts (my proposal; built in Phase 2 alongside the newsletter, which assembles the same content; provider left to the builder).

## 7. Phases

Each phase is planned and built separately, in this order.

1. **The guide.** Areas and towns; all data sources in 6.2; public site and look (6.3); page builder, blog and SEO (6.4); member accounts, event and photo submissions, and claimed listings (6.5, 6.2); picture sources and "Report a problem" (6.2); the owner's own ads shown in every ad slot; newsletter signup collecting subscribers; affiliate links wired in, switched on per program as the owner is approved. Done when the site is live with fresh data across all six areas and the owner can publish a beach page with live sections.
2. **The newsletter.** Weekly issue assembly, preview and pause, sending, unsubscribe and area changes, bounce handling (6.6).
3. **The ad marketplace.** Self-serve buying, approval, refunds, advertiser dashboard and emails, featured-listing subscriptions, event boosts (6.7).
4. **The phone apps.** Capacitor wrapper, push alerts, near me, offline saved items, store submission (6.8).

## 8. Decisions

**Made by the owner**
- Same stack as PrettyLeads; independent project (approach A).
- The guide is a business in its own right; real estate section later; owner is the main advertiser.
- Content pulled from outside sources, plus user-submitted events approved before going live.
- Activities from booking platforms that pay a commission.
- Weekly newsletter; six overlapping areas instead of a radius.
- Self-serve ad marketplace.
- Website wrapper for the apps.
- Small budget at the start: no Google Places at launch; pictures from other sources.
- No provider accounts yet: build with placeholders; the launch doesn't wait on affiliate approval.
- Look: Modern Local colors with Golden Hour's wide layout.

**My calls, accepted in conversation or open to correction**
- Source choices in 6.2 (OSM as the stored base with Google as live enrichment; Viator first).
- One combined newsletter per subscriber, home area plus extras, sent Thursday, assembled automatically with a pause option; Amazon SES.
- Sponsored-card ad format; payment up front with automatic refund on rejection; one advertiser per slot per area per week.
- Members as one account type; trusted submitters skip the queue.
- No ad buying inside the app.
- Live sections in the page builder.
- Revenue and growth items in 6.10 and 6.11.
- Beaches as curated named records grouping access points; town and beach pages that build themselves, with owner content added on top (6.1).
- Leaflet on a paid tile service; the picture sources and free claimed listings; "Report a problem" with automatic hiding after three "closed" reports (6.2).

## 9. Left to the builder

- Data model, naming, and the internal layout of the code (following PrettyLeads' layering and testing conventions).
- Verifying each data provider's current terms, rate limits, costs and affiliate approval before building its import; picking the county flag sources.
- Matching duplicate events across sources.
- Refresh schedules per source.
- How the members' area is built.
- Default ad prices (the owner sets the real ones).
- Hosting: its own Docker stack; same VPS or a new one.
- Social posting provider.
