# Launch checklist

What to do before LiveEmeraldCoast.com goes public, in order. Most items take a few minutes. The ones that wait on someone else are at the end.

`docker compose exec app php artisan lec:launch:check` on the server tells you what still blocks the launch (❌) and what is worth a look (⚠️).

## 1. The server

- [ ] **A VPS and the domain's DNS.** The runbook walks through both: `docs/runbook.md`, sections 1 and 2.
- [ ] **A mail service**, for example Resend over SMTP. Put its `MAIL_*` settings in the server's `.env` and add SPF, DKIM and DMARC to the domain (runbook section 7). Member sign-up mail and the newsletter confirmation need it.
- [ ] **`LEC_SOURCES_CONTACT`** in `.env`: an address the public data agencies can reach. The weather service asks clients for one.
- [ ] **Map tiles.** Take Stadia Maps' Starter plan ($20 a month, 1,000,000 tiles). Add the production domain, and any staging domain, under the property's authentication. `LEC_MAP_TILE_URL` can stay at its default.
- [ ] **The first deploy**, by hand: runbook section 3. It ends with `lec:launch:check`.

## 2. Accounts and keys

Each one turns on more of the site. After changing `.env`, press Deploy so the configuration is cached again.

- [ ] **Ticketmaster:** a free account on developer.ticketmaster.com, then `LEC_TICKETMASTER_KEY` in `.env`. Ticketmaster events arrive on the next scheduled run.
  - Their terms forbid "deriving revenues" from the API. Ask Ticketmaster (Contact Us, or their affiliate program on Impact) whether an ad-supported guide that links to their ticket pages is fine. Joining the affiliate program also earns commissions on those links.
- [ ] **Viator:** sign up as a Viator affiliate. In the partner account, go to Tools → Affiliate API, generate the API key, and set `LEC_VIATOR_KEY`. "Things to do" fills with tours the next morning. `LEC_VIATOR_CAMPAIGN` is optional.
- [ ] **Booking.com (through CJ) and Expedia (Travel Creator Program):** apply to each.
  - Once approved, copy a search link from the partner's link tool into Settings → Affiliate programs, with `{query}` where the search text goes, and switch it on. Booking links then show on Stay.
  - Expedia's program is aimed at creators. Ask whether a guide website qualifies.
- [ ] **GetYourGuide:** join the affiliate program and paste its search link pattern the same way. A tours link then shows on Things to do. Ask for Partner API access for later.
- [ ] **The newsletter through Amazon SES:** the AWS account, the verified `news.liveemeraldcoast.com` domain, SMTP credentials, the SNS topic for bounces and complaints, and production access (runbook section 9). Then set the postal address in Settings → Newsletter and switch the newsletter on.
- **Google Places stays off.** Turning it on needs a Google Cloud key with billing and a monthly cap.

## 3. In the dashboard

- [ ] **Review the three legal pages** (privacy, terms, affiliate disclosure). The starter text is a draft, not legal advice. Set **Settings → Site → Contact email**; until then the pages show the mail sender address.
- [ ] **The home page.** A home page made before 1C and 1E lacks two sections. Add "Events in this area" and "Sponsored card" in the page editor.
- [ ] **Own ads** in Ads → Own ads: one or more for each slot (home feature, area sponsor, category sponsor, beach conditions sponsor, and the two newsletter slots: newsletter home-area sponsor and newsletter extra-area sponsor), so no slot sits empty. A category sponsor ad can be limited to some category pages.
- [ ] **Stock pictures:** one per category in Settings → Category pictures (Unsplash or Pexels, with the photographer's credit filled in).
- [ ] **The default share image and your social profiles** in Settings → SEO defaults and Settings → Social profiles.
- [ ] **Turn off "Hide the whole site from search engines"** in Settings → SEO defaults.

## 4. Check

- [ ] Run `docker compose exec app php artisan lec:launch:check` on the server. Fix each ❌ and run it again until none is left. Read each ⚠️: a not-connected feed or an empty slot is fine for a while, but it should be a choice.

## 5. After launch

- [ ] Verify the domain in **Google Search Console** and **Bing Webmaster Tools**, and submit `https://liveemeraldcoast.com/sitemap.xml` to both.
- [ ] Send a test mail from the site (sign up as a member) to a deliverability checker, for example mail-tester.com.
- [ ] Watch **Settings → Data feeds** for 48 hours. Every connected feed should stay green.
- [ ] Do the **backup restore check** (runbook section 6).

## 6. Waiting on others

- **More event feeds.** These have no open feed, so a partner feed or an agreement is needed: Destin-Fort Walton Beach CVB, the City of Destin, Visit Pensacola and the Navarre Beach Area Chamber. Visit South Walton's terms forbid republishing; it can be added only with written permission.
- **Beach flags.** No county publishes a flag feed, so the site shows the rip current risk and "Check the posted flag at the beach". If South Walton Fire District gives written permission, a later plan can read its flag.
- **Water quality.** Florida Health publishes results only on pages that forbid automated access, so the site links to them. If FDOH offers a feed or permission, a later plan can show the numbers.
