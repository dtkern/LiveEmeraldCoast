<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Events
|--------------------------------------------------------------------------
|
| How far ahead imports look, how far from a town an event may be placed in
| it, the Ticketmaster search, and what members may submit in a day.
|
*/

return [

    'horizon_days' => 180,

    /** An event placed by its coordinates joins the nearest town within this many miles. */
    'town_max_miles' => 12,

    'ticketmaster' => [
        'key' => env('LEC_TICKETMASTER_KEY'),
        /** Destin; 75 miles reaches Mexico Beach (71) and Perdido Key (59). */
        'center' => [30.3935, -86.4958],
        'radius_miles' => 75,
        'page_size' => 200,
        'page_delay_ms' => env('APP_ENV') === 'testing' ? 0 : 600,
    ],

    'members' => [
        'daily_event_limit' => 10,
        'daily_photo_limit' => 30,
        'photos_per_upload' => 10,
    ],

];
