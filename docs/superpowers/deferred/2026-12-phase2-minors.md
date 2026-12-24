# Phase 2 (the newsletter): what is left

Every code item from the build and the final review was fixed on 2026-12-24 (see "Done" below). What is left needs Amazon SES or the owner.

## Waiting on Amazon SES

1. **The AWS and SES setup.** Follow runbook section 9:
   - the AWS account in us-east-1;
   - the verified `news.liveemeraldcoast.com` domain (DKIM, MAIL FROM, DMARC);
   - SMTP credentials and `LEC_NEWSLETTER_*` in `.env`;
   - the SNS topic and the `lec-newsletter` configuration set;
   - production access.
2. **The first real send, checked end to end:** the delivery and bounce reports arriving at `/newsletter/ses`, and `lec:launch:check` showing ✅ Newsletter an hour after it.

## Owner tasks

1. **The postal address** in Settings → Newsletter. Every issue prints it, and the launch check blocks without it while the newsletter is on.
2. **Own ads for both newsletter slots** in Ads → Own ads: "Newsletter home-area sponsor" and "Newsletter extra-area sponsor". Without them the issue just has no sponsored card.
3. **The privacy page.** New installs get this sentence under the newsletter part: "Our newsletter counts opens with a small image and counts clicks on its links, to learn what readers find useful. You can unsubscribe from any issue with one click." The installer never changes a page that already exists. If the privacy page is already installed on the server, add the sentence by hand in Pages → Privacy policy.
4. **The outlook beach per area.** Check each area's "Beach for the newsletter outlook" in Areas, and change it where another beach suits the area better.

## Done (2026-12-24)

- **Resuming:** a paused week can't be resumed after its send time; it stays skipped. An issue the mail server stopped part way can be resumed until Thursday noon, and goes on with the readers who haven't had it.
- **State changes are atomic.** Pause, Resume, Stop and Finish go through `transition()`. The build checks the issue's status on the locked row.
- **A stalled send** (no copy out for 30 minutes) is paused, and the owner is told.
- **The SNS check:**
  - a null Subject reads as missing;
  - only `/SimpleNotificationService-<hex>.pem` certificates are fetched;
  - a failed fetch isn't retried for 5 minutes.
- **Clicks:** the same link of a delivery counts once a minute.
- **Links inside owner notes** go through the click counter, and paths become absolute.
- **The launch check** names a missing `LEC_NEWSLETTER_SES_CONFIGURATION_SET`.
- **Soft bounces** are added in the database itself.
- **A delivery's home area** is a RESTRICT foreign key.
- **The stacked docblock** in `PlaceRepository` is fixed.
- **The issue page says where a sent, sending, stopped, skipped or halted issue stands.** "Send me a test" stays on every issue, so the owner can get a copy of what went out.
- **Coverage gaps** in the SES report controller, the click model and the tick are covered.
