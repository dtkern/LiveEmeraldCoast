<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| The weekly newsletter
|--------------------------------------------------------------------------
|
| Issues go out through their own mailer (Amazon SES over SMTP in
| production, `ses_smtp`); sign-up mail keeps the default mailer. The days
| and times the owner can change are site settings (`newsletter.*`).
|
*/

return [

    /** The mailer issues and test sends use: `log` until SES is set up. */
    'mailer' => env('LEC_NEWSLETTER_MAILER', 'log'),

    /** The sender, on the newsletter's own subdomain (news.…). */
    'from_address' => env('LEC_NEWSLETTER_FROM', 'news@example.com'),

    /** The SES configuration set whose events SNS posts to /newsletter/ses. */
    'configuration_set' => env('LEC_NEWSLETTER_SES_CONFIGURATION_SET'),

    /** The only SNS topic whose messages the site accepts. */
    'sns_topic_arn' => env('LEC_NEWSLETTER_SNS_TOPIC_ARN'),

    /** Emails handed to SES per second (a new SES account allows about 14). */
    'rate_per_second' => (int) env('LEC_NEWSLETTER_RATE', 10),

    /** Subscribers per queued send job. */
    'batch_size' => 50,

    /** A Thursday send missed at its time still goes out until then (Central). */
    'catch_up_until' => '12:00',

];
