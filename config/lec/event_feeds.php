<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Calendar feeds
|--------------------------------------------------------------------------
|
| One entry per events_* App\Enums\ImportSource: where its public calendar
| lives, its format (ical, tribe, localist, rss), the town an event goes to
| when nothing else places it, and filters. Each was checked to be public,
| with no terms against reuse, and fetched only where its robots.txt
| allows (2026-12-21).
|
| `wall_clock_zone`: some feeds label Central wall-clock times with the
| wrong zone (CivicPlus says America/New_York, Seaside says UTC+0, Mexico
| Beach a fixed UTC-5). For those, times are read as wall-clock times in
| this zone and the label is ignored.
|
*/

$delay = env('APP_ENV') === 'testing' ? 0 : 1000;

return [

    'events_visit_pcb' => [
        'url' => 'https://www.visitpanamacitybeach.com/event/rss/',
        'format' => 'rss',
        'default_town' => 'panama-city-beach',
        'wall_clock_zone' => null,
        'page_delay_ms' => $delay,
    ],
    'events_seaside' => [
        'url' => 'https://seasidefl.com/wp-json/tribe/events/v1/events',
        'format' => 'tribe',
        'default_town' => 'seaside',
        'wall_clock_zone' => 'America/Chicago',
        /*
         * Resort programs, not events: the fitness classes (once "Fitness &
         * Wellness"/"group fitness", uncategorized since Dec 2026) and the
         * daily tennis and pickleball clinics ("Tennis"). Every real event
         * has a category. The feed's city is the postal city, Santa Rosa
         * Beach, for every event in Seaside.
         */
        'exclude_categories' => ['Fitness & Wellness', 'group fitness', 'Tennis'],
        'require_category' => true,
        'ignore_city' => true,
        'page_delay_ms' => $delay,
    ],
    'events_mexico_beach' => [
        'url' => 'https://mexicobeach.com/wp-json/tribe/events/v1/events',
        'format' => 'tribe',
        'default_town' => 'mexico-beach',
        'wall_clock_zone' => 'America/Chicago',
        'page_delay_ms' => $delay,
    ],
    'events_mattie_kelly' => [
        'url' => 'https://mattiekellyartscenter.org/events/list/?ical=1',
        'format' => 'ical',
        'default_town' => 'niceville',
        'wall_clock_zone' => null,
        'page_delay_ms' => $delay,
    ],
    'events_panama_city' => [
        'url' => 'https://www.panamacity.gov/common/modules/iCalendar/iCalendar.aspx?catID=23&feed=calendar',
        'format' => 'ical',
        'default_town' => 'panama-city',
        'wall_clock_zone' => 'America/Chicago',
        'page_delay_ms' => $delay,
    ],
    'events_uwf' => [
        'url' => 'https://events.uwf.edu/api/2/events',
        'format' => 'localist',
        'default_town' => 'pensacola',
        'wall_clock_zone' => null,
        'include_audiences' => ['General Public'],
        'include_types' => ['Athletics', 'Performance', 'Special Event'],
        'page_delay_ms' => $delay,
    ],

];
