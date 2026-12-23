<?php

declare(strict_types=1);

use App\Services\Places\OsmTags;

/*
|--------------------------------------------------------------------------
| Places to eat, to stay and to visit
|--------------------------------------------------------------------------
|
| The OpenStreetMap import asks Overpass once a day for every place kind in
| the coast's box (Panama City to the Alabama line, reaching inland); a
| place farther than `town_radius_miles` from every town is skipped.
|
*/

/**
 * South, west, north, east. The west edge is the Florida–Alabama line where
 * it crosses Perdido Key: farther west, within reach of Perdido Key, lie
 * Orange Beach and Gulf Shores, Alabama.
 */
$bbox = '(29.9,-87.5186,31.0,-85.35)';
$query = "[out:json][timeout:120];\n(\n";

foreach (OsmTags::queriedValues() as $key => $values) {
    $query .= sprintf("  nwr[\"%s\"~\"^(%s)$\"]%s;\n", $key, implode('|', $values), $bbox);
}

return [

    'overpass_url' => env('LEC_OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),

    'query' => $query.");\nout center tags;",

    /** How far "nearby" sections look from a town or beach. */
    'nearby_miles' => 10,

    /** How far a place may lie from the town it is filed under. */
    'town_radius_miles' => 12,

    /**
     * A place this close to a town's center is in that town, whatever its
     * postal city says (30A businesses all give "Santa Rosa Beach").
     */
    'town_snap_miles' => 1,
    /** Google Places (New) for live hours and ratings on place pages; the owner's switch in Settings turns it on. */
    'google' => [
        'key' => env('LEC_GOOGLE_PLACES_KEY'),
    ],

];
