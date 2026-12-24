<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| LiveEmeraldCoast
|--------------------------------------------------------------------------
|
| Settings of the guide that are not secrets. Each later section of this
| file is introduced by the task that needs it.
|
*/

return [

    /** Dates are stored in UTC and shown in this zone (all five counties are Central). */
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'America/Chicago'),

    /*
    | Addresses the site uses itself (now or in a later plan): an owner page
    | may not take them as its slug (SavePageAction).
    */
    'reserved_slugs' => [
        'admin', 'api', 'areas', 'account', 'advertise', 'beaches', 'blog', 'build', 'css', 'eat', 'events', 'filament', 'fonts', 'js',
        'livewire', 'login', 'members', 'newsletter', 'places', 'preview', 'register', 'robots.txt', 'saved',
        'sitemap.xml', 'stay', 'storage', 'things-to-do', 'town', 'towns', 'up',
    ],

    /*
    | Defaults of the site settings the owner edits in the dashboard
    | (Settings::get('site.name')). A saved value wins; these apply otherwise.
    */
    'settings' => [
        'site' => [
            'name' => 'LiveEmeraldCoast',
            'default_town_slug' => 'destin',
            'contact_email' => null,
        ],
        'seo' => [
            'title_suffix' => ' | LiveEmeraldCoast',
            'default_og_media_id' => null,
            'noindex_all' => false,
        ],
        /** Full profile URLs; empty profiles are not shown. */
        'social' => [
            'facebook' => null,
            'instagram' => null,
            'x' => null,
            'tiktok' => null,
            'youtube' => null,
            'pinterest' => null,
            'linkedin' => null,
        ],
        /** Booking links: a pattern from each program's link tool, and its switch. */
        'affiliates' => [
            'booking' => ['pattern' => null, 'on' => false],
            'expedia' => ['pattern' => null, 'on' => false],
            'getyourguide' => ['pattern' => null, 'on' => false],
        ],
        /** Google's live hours and rating on place pages: off until the owner switches it on, with a monthly call cap. */
        'google_places' => [
            'on' => false,
            'monthly_cap' => 0,
        ],
        /** The weekly newsletter: off until SES is approved; build Wednesday, send Thursday (Central, HH:MM). */
        'newsletter' => [
            'on' => false,
            'build_time' => '12:00',
            'send_time' => '06:00',
            'postal_address' => null,
        ],
        /** The stock picture (media id) per place category and per activity category. */
        'pictures' => [
            'category' => [
                'eat' => null, 'stay' => null, 'do' => null,
                'fishing' => null, 'dolphins' => null, 'snorkeling' => null, 'paddling' => null, 'water_sports' => null,
                'cruises' => null, 'food_drink' => null, 'outdoors' => null, 'tours' => null,
            ],
        ],
    ],

];
