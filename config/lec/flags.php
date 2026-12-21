<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Beach warning flags
|--------------------------------------------------------------------------
|
| Who flies the flags in each county, the page where they post the current
| flag and the text alert for it. The site links to these and never reads
| them: the flag at the beach is what counts.
|
*/

return [

    'bay' => [
        'agency' => 'Panama City Beach Fire Rescue',
        'url' => 'https://pcbfl.gov/departments/fire-department/beach-safety/flag-warning',
        'text_alert' => 'Text PCBFLAGS to 888777',
    ],

    'walton' => [
        'agency' => 'South Walton Fire District',
        'url' => 'https://www.swfd.org/beach-safety/surf-conditions',
        'text_alert' => null,
    ],

    'okaloosa' => [
        'agency' => 'Okaloosa County Beach Safety',
        'url' => 'https://myokaloosa.gov/node/214',
        'text_alert' => 'Text BEACH to 44144',
    ],

    'santa_rosa' => [
        'agency' => 'Santa Rosa County',
        'url' => 'https://www.santarosa.fl.gov/318/Navarre-Beach-Pavilions',
        'text_alert' => null,
    ],

    'escambia' => [
        'agency' => 'Escambia County',
        'url' => null,
        'text_alert' => 'Text PBFLAGS to 888777',
    ],

];
