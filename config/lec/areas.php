<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Areas and towns (seed data)
|--------------------------------------------------------------------------
|
| AreaSeeder creates what is missing here and never changes what exists:
| the owner edits names, coordinates, visibility and memberships in the
| dashboard. Coordinates are approximate town centers. Areas overlap.
|
*/

return [

    'areas' => [
        ['slug' => 'panama-city', 'name' => 'Panama City', 'towns' => ['panama-city', 'panama-city-beach', 'lynn-haven', 'callaway', 'laguna-beach', 'mexico-beach', 'inlet-beach', 'rosemary-beach']],
        ['slug' => 'santa-rosa-beach', 'name' => 'Santa Rosa Beach', 'towns' => ['santa-rosa-beach', 'dune-allen-beach', 'blue-mountain-beach', 'grayton-beach', 'watercolor', 'seaside', 'seagrove-beach', 'alys-beach', 'rosemary-beach', 'inlet-beach', 'freeport', 'miramar-beach']],
        ['slug' => 'destin', 'name' => 'Miramar Beach / Destin', 'towns' => ['destin', 'miramar-beach', 'sandestin', 'niceville', 'okaloosa-island']],
        ['slug' => 'fort-walton-beach', 'name' => 'Fort Walton Beach', 'towns' => ['fort-walton-beach', 'okaloosa-island', 'mary-esther', 'shalimar', 'niceville', 'valparaiso']],
        ['slug' => 'navarre', 'name' => 'Navarre', 'towns' => ['navarre', 'navarre-beach', 'holley', 'gulf-breeze']],
        ['slug' => 'pensacola', 'name' => 'Pensacola', 'towns' => ['pensacola', 'pensacola-beach', 'gulf-breeze', 'perdido-key', 'milton', 'pace']],
    ],

    /** slug => [name, county, latitude, longitude] */
    'towns' => [
        'panama-city' => ['Panama City', 'bay', 30.1588, -85.6602],
        'panama-city-beach' => ['Panama City Beach', 'bay', 30.1766, -85.8055],
        'lynn-haven' => ['Lynn Haven', 'bay', 30.2455, -85.6483],
        'callaway' => ['Callaway', 'bay', 30.1527, -85.5699],
        'laguna-beach' => ['Laguna Beach', 'bay', 30.2394, -85.9241],
        'mexico-beach' => ['Mexico Beach', 'bay', 29.9480, -85.4199],
        'inlet-beach' => ['Inlet Beach', 'walton', 30.2766, -86.0006],
        'rosemary-beach' => ['Rosemary Beach', 'walton', 30.2794, -86.0155],
        'alys-beach' => ['Alys Beach', 'walton', 30.2847, -86.0386],
        'seagrove-beach' => ['Seagrove Beach', 'walton', 30.3171, -86.1213],
        'seaside' => ['Seaside', 'walton', 30.3210, -86.1406],
        'watercolor' => ['WaterColor', 'walton', 30.3249, -86.1530],
        'grayton-beach' => ['Grayton Beach', 'walton', 30.3302, -86.1636],
        'blue-mountain-beach' => ['Blue Mountain Beach', 'walton', 30.3466, -86.2010],
        'dune-allen-beach' => ['Dune Allen Beach', 'walton', 30.3686, -86.2595],
        'santa-rosa-beach' => ['Santa Rosa Beach', 'walton', 30.3960, -86.2288],
        'freeport' => ['Freeport', 'walton', 30.4983, -86.1360],
        'miramar-beach' => ['Miramar Beach', 'walton', 30.3744, -86.3586],
        'sandestin' => ['Sandestin', 'walton', 30.3880, -86.3330],
        'destin' => ['Destin', 'okaloosa', 30.3935, -86.4958],
        'okaloosa-island' => ['Okaloosa Island', 'okaloosa', 30.3960, -86.6000],
        'fort-walton-beach' => ['Fort Walton Beach', 'okaloosa', 30.4058, -86.6188],
        'mary-esther' => ['Mary Esther', 'okaloosa', 30.4099, -86.6652],
        'shalimar' => ['Shalimar', 'okaloosa', 30.4452, -86.5785],
        'niceville' => ['Niceville', 'okaloosa', 30.5169, -86.4822],
        'valparaiso' => ['Valparaiso', 'okaloosa', 30.5085, -86.5027],
        'navarre' => ['Navarre', 'santa_rosa', 30.4016, -86.8636],
        'navarre-beach' => ['Navarre Beach', 'santa_rosa', 30.3790, -86.8820],
        'holley' => ['Holley', 'santa_rosa', 30.4460, -86.9070],
        'gulf-breeze' => ['Gulf Breeze', 'santa_rosa', 30.3571, -87.1639],
        'milton' => ['Milton', 'santa_rosa', 30.6324, -87.0397],
        'pace' => ['Pace', 'santa_rosa', 30.5994, -87.1611],
        'pensacola' => ['Pensacola', 'escambia', 30.4213, -87.2169],
        'pensacola-beach' => ['Pensacola Beach', 'escambia', 30.3335, -87.1428],
        'perdido-key' => ['Perdido Key', 'escambia', 30.2930, -87.4705],
    ],

];
