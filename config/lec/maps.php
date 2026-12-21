<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Maps
|--------------------------------------------------------------------------
|
| Leaflet draws the maps on Stadia Maps tiles. Stadia authenticates by the
| site's domain, so the page carries no key (localhost works without an
| account). An empty tile URL draws the markers on a plain background.
|
*/

return [
    'tile_url' => env('LEC_MAP_TILE_URL', 'https://tiles.stadiamaps.com/tiles/alidade_smooth/{z}/{x}/{y}{r}.png'),

    'attribution' => '&copy; <a href="https://stadiamaps.com/" target="_blank" rel="noopener">Stadia Maps</a>, &copy; <a href="https://openmaptiles.org/" target="_blank" rel="noopener">OpenMapTiles</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',

    'max_zoom' => 20,
];
