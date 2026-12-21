<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Conditions stations
|--------------------------------------------------------------------------
|
| The tide and water temperature stations (NOAA CO-OPS) and the UV forecast
| ZIP codes (EPA) a beach can read from. A beach without a pick uses the
| nearest one. Station keys are strings: NOAA ids and ZIPs are not numbers.
|
*/

return [

    'tide' => [
        '8728958' => ['name' => 'St. Joseph Point', 'latitude' => 29.8733, 'longitude' => -85.3900],
        '8729210' => ['name' => 'Panama City Beach', 'latitude' => 30.2138, 'longitude' => -85.8786],
        '8729547' => ['name' => 'Okaloosa Island', 'latitude' => 30.3914, 'longitude' => -86.5932],
        '8729678' => ['name' => 'Navarre Beach', 'latitude' => 30.3767, 'longitude' => -86.8650],
        '8729807' => ['name' => 'Pensacola Beach Pier', 'latitude' => 30.3275, 'longitude' => -87.1419],
        '8730667' => ['name' => 'Alabama Point', 'latitude' => 30.2786, 'longitude' => -87.5550],
    ],

    /*
     * Only three stations on this coast report water temperature; Panama
     * City (8729108) measures bay water and is left out.
     */
    'water_temp' => [
        '8729210' => ['name' => 'Panama City Beach pier', 'latitude' => 30.2138, 'longitude' => -85.8786],
        '8729840' => ['name' => 'Pensacola Bay', 'latitude' => 30.4044, 'longitude' => -87.2112],
    ],

    'uv_zips' => [
        '32456' => ['name' => 'Mexico Beach', 'latitude' => 29.9480, 'longitude' => -85.4199],
        '32413' => ['name' => 'Panama City Beach', 'latitude' => 30.1766, 'longitude' => -85.8055],
        '32461' => ['name' => 'Rosemary Beach', 'latitude' => 30.2794, 'longitude' => -86.0155],
        '32459' => ['name' => 'Santa Rosa Beach', 'latitude' => 30.3960, 'longitude' => -86.2288],
        '32550' => ['name' => 'Miramar Beach', 'latitude' => 30.3744, 'longitude' => -86.3586],
        '32541' => ['name' => 'Destin', 'latitude' => 30.3935, 'longitude' => -86.4958],
        '32548' => ['name' => 'Fort Walton Beach', 'latitude' => 30.4058, 'longitude' => -86.6188],
        '32566' => ['name' => 'Navarre', 'latitude' => 30.4016, 'longitude' => -86.8636],
        '32561' => ['name' => 'Gulf Breeze', 'latitude' => 30.3335, 'longitude' => -87.1428],
        '32507' => ['name' => 'Perdido Key', 'latitude' => 30.2930, 'longitude' => -87.4705],
    ],

];
