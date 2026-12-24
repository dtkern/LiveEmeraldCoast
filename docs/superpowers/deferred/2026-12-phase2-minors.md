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

## From the review

1. **Resume after the send time.** `ResumeIssueAction` doesn't check the time. The spec says a paused issue can be resumed until its send time and stays skipped after that. Here, resuming between the send time and noon sends at once (catch-up), while the notice says "It goes out at the send time." Either refuse after `sendAt`, or reword the notice.
2. **State changes aren't atomic.** Pause, Resume, Stop, Finish and Build use a plain `update()` instead of `NewsletterIssueRepository::transition()`. A Stop racing the last batch's Finish can end as Sent. A Rebuild racing the 06:00 start can put a Sending issue back to Ready. The unique delivery key still prevents double mail. Move them to `transition()`.
3. **An issue can still stay Sending forever** if a batch dies for a reason other than the mail server, for example a timeout. Add a tick or launch-check warning for an issue that has been Sending for over an hour.
4. **The SNS verifier:**
   - `"Subject": null` is rejected where AWS treats null as absent;
   - failed certificate fetches aren't cached, so forged posts with random `sns.*.amazonaws.com` hosts can each hold a worker for up to 10 s.
   
   Treat null as missing, require the path to match `/SimpleNotificationService-[a-f0-9]+\.pem`, and cache failures briefly.
5. **No throttle on clicks.** Replaying one valid `/newsletter/c/…` link adds a row on every hit. Add a modest throttle, or count a delivery, link and minute once.
6. **Links inside owner notes aren't counted.** `partials/note.blade.php` prints them as written, and a relative link from the editor would break in mail. Send them through `$links->to()`.
7. **The launch check doesn't name a missing `LEC_NEWSLETTER_SES_CONFIGURATION_SET`.** Without it SES publishes no events. "No SES reports yet" catches it only an hour after the first send.
8. **Two docblocks are stacked** above `PlaceRepository::searchListedInTowns` (`PlaceRepository.php:173`).
9. **Areas can't be deleted after the first issue anyway.** Every issue has a row per area with a RESTRICT key, so leaving `newsletter_deliveries.home_area_id` without a foreign key buys nothing. The site has no area delete, so this changes nothing today.
10. **The soft-bounce count isn't an atomic increment.** Two reports for one reader handled at the same moment can count once.
