<?php

declare(strict_types=1);

use App\Support\Geohash;

it('encodes geohashes', fn () => expect(Geohash::encode(57.64911, 10.40744, 11))->toBe('u4pruydqqvj')
    ->and(Geohash::encode(30.3935, -86.4958))->toBe('dj6kzszwv')
    ->and(Geohash::encode(-33.8688, 151.2093, 5))->toBe('r3gx2'));
