<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Outside data sources
|--------------------------------------------------------------------------
|
| One entry per App\Enums\ImportSource: its name in the dashboard, the
| credit shown with its data, when it runs (cron, in the coast's time), and
| after how many minutes without a successful run it counts as stale.
|
*/

return [

    /** Contact added to the User-Agent every source sees (NWS asks for one). */
    'contact' => env('LEC_SOURCES_CONTACT'),

    'nws_alerts' => [
        'label' => 'Weather alerts (NWS)',
        'credit' => 'National Weather Service',
        'schedule' => '*/10 * * * *',
        'stale_after_minutes' => 30,
        'enabled' => true,
    ],
    'nws_weather' => [
        'label' => 'Weather (NWS)',
        'credit' => 'National Weather Service',
        'schedule' => '5,35 * * * *',
        'stale_after_minutes' => 120,
        'enabled' => true,
    ],
    'nws_surf_zone' => [
        'label' => 'Surf zone forecast (NWS)',
        'credit' => 'National Weather Service',
        'schedule' => '15,45 * * * *',
        'stale_after_minutes' => 720,
        'enabled' => true,
    ],
    'noaa_tides' => [
        'label' => 'Tides (NOAA)',
        'credit' => 'NOAA Tides & Currents',
        'schedule' => '20 */6 * * *',
        'stale_after_minutes' => 1440,
        'enabled' => true,
    ],
    'noaa_water_temp' => [
        'label' => 'Water temperature (NOAA)',
        'credit' => 'NOAA Tides & Currents',
        'schedule' => '25,55 * * * *',
        'stale_after_minutes' => 180,
        'enabled' => true,
    ],
    'epa_uv' => [
        'label' => 'UV index (EPA)',
        'credit' => 'US EPA',
        'schedule' => '30 */3 * * *',
        'stale_after_minutes' => 1440,
        'enabled' => true,
    ],
    'fwc_red_tide' => [
        'label' => 'Red tide (FWC)',
        'credit' => 'FWC Fish and Wildlife Research Institute',
        'schedule' => '0 8,18 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'fdoh_sites' => [
        'label' => 'Water-quality sites (FL Health)',
        'credit' => 'Florida Department of Health',
        'schedule' => '0 4 * * 1',
        'stale_after_minutes' => 20160,
        'enabled' => true,
    ],
    'fdep_access' => [
        'label' => 'Beach accesses (Florida DEP)',
        'credit' => 'Florida DEP, Florida Coastal Management Program',
        'schedule' => '30 4 * * 1',
        'stale_after_minutes' => 20160,
        'enabled' => true,
    ],
    'walton_access' => [
        'label' => 'Beach accesses (Walton County)',
        'credit' => 'Walton County TDC',
        'schedule' => '45 4 * * 1',
        'stale_after_minutes' => 20160,
        'enabled' => true,
    ],
    'ticketmaster' => [
        'label' => 'Events (Ticketmaster)',
        'credit' => 'Ticketmaster',
        'schedule' => '10 5,17 * * *',
        'stale_after_minutes' => 1500,
        'enabled' => filled(env('LEC_TICKETMASTER_KEY')),
    ],

    /* Calendar feeds: see config/lec/event_feeds.php for where and how each is read. */
    'events_visit_pcb' => [
        'label' => 'Events (Visit Panama City Beach)',
        'credit' => 'Visit Panama City Beach',
        'schedule' => '40 5 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'events_seaside' => [
        'label' => 'Events (Seaside)',
        'credit' => 'Seaside, Florida',
        'schedule' => '50 5 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'events_mexico_beach' => [
        'label' => 'Events (Mexico Beach)',
        'credit' => 'Mexico Beach Community Development Council',
        'schedule' => '0 6 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'events_mattie_kelly' => [
        'label' => 'Events (Mattie Kelly Arts Center)',
        'credit' => 'Mattie Kelly Arts Center',
        'schedule' => '10 6 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'events_panama_city' => [
        'label' => 'Events (City of Panama City)',
        'credit' => 'City of Panama City',
        'schedule' => '20 6 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'events_uwf' => [
        'label' => 'Events (University of West Florida)',
        'credit' => 'University of West Florida',
        'schedule' => '30 6 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'osm_places' => [
        'label' => 'Places (OpenStreetMap)',
        'credit' => '© OpenStreetMap contributors',
        'schedule' => '20 4 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'wikimedia_pictures' => [
        'label' => 'Pictures (Wikimedia Commons)',
        'credit' => 'Wikimedia Commons',
        'schedule' => '0 5 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => true,
    ],
    'viator' => [
        'label' => 'Things to do (Viator)',
        'credit' => 'Viator',
        'schedule' => '40 4 * * *',
        'stale_after_minutes' => 2880,
        'enabled' => filled(env('LEC_VIATOR_KEY')),
    ],

];
