<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Things to do from booking partners
|--------------------------------------------------------------------------
|
| Viator: a bounded daily search of each coast destination (its top
| `per_destination` by traveler rating), each found activity filed under
| our town. The key comes from the Viator partner account (Tools →
| Affiliate API); the import is off without it.
|
*/

return [

    'viator' => [
        'key' => env('LEC_VIATOR_KEY'),
        'base_url' => env('LEC_VIATOR_BASE_URL', 'https://api.viator.com/partner'),
    ],

    /** Viator's campaign tag, carried into the booking links (≤ 200 characters). */
    'campaign' => env('LEC_VIATOR_CAMPAIGN', 'lec'),

    'per_destination' => 30,

    /** @var list<array{viator: string, town: string}> Viator destination name → our town slug */
    'areas' => [
        ['viator' => 'Panama City Beach', 'town' => 'panama-city-beach'],
        ['viator' => 'Santa Rosa Beach', 'town' => 'santa-rosa-beach'],
        ['viator' => 'Destin', 'town' => 'destin'],
        ['viator' => 'Fort Walton Beach', 'town' => 'fort-walton-beach'],
        ['viator' => 'Navarre', 'town' => 'navarre'],
        ['viator' => 'Pensacola', 'town' => 'pensacola'],
    ],

];
