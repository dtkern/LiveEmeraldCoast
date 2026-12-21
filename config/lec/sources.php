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

];
