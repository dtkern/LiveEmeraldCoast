# Phase 2 (the newsletter): deferred minors and owner tasks

None of these blocks the phase. The final whole-branch review adds its leftovers under "From the review".

## Owner tasks before the first real issue

1. **Amazon SES.** Follow runbook section 9: the AWS account in us-east-1, the verified `news.liveemeraldcoast.com` domain (DKIM, MAIL FROM, DMARC), SMTP credentials and `LEC_NEWSLETTER_*` in `.env`, the SNS topic and the `lec-newsletter` configuration set, and production access.
2. **The postal address** in Settings → Newsletter. Every issue prints it, and `lec:launch:check` blocks without it while the newsletter is on.
3. **Own ads for both newsletter slots** in Ads → Own ads: "Newsletter home-area sponsor" and "Newsletter extra-area sponsor". Without them the issue just has no sponsored card.
4. **The privacy page.** New installs get this sentence under the newsletter part: "Our newsletter counts opens with a small image and counts clicks on its links, to learn what readers find useful. You can unsubscribe from any issue with one click." The installer never changes a page that already exists. If the privacy page is already installed, add the sentence by hand in Pages → Privacy policy.
5. **The outlook beach per area.** Each area's weekend outlook reads one beach, picked by default when the areas were set up. Check each in Areas and change it if another beach suits the area better.

## Found while building

1. **A sent issue's page still says "Built …"** under Build state, and still offers "Send me a test". Showing "Sent Thu 12:59 pm" would read better once the issue is over.
2. **Coverage gaps worth a test** (the total is 97.1 %): `SesReportController` lines 42–45 (82 %), `NewsletterClick` (75 %), and the `EditNewsletterIssue` actions at lines 132–135 and 152.
