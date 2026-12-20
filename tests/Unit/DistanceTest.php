<?php

declare(strict_types=1);

use App\Support\Distance;

it('measures miles', function (): void {
    expect(round(Distance::miles(30.3935, -86.4958, 30.4213, -87.2169)))->toBe(43.0);  // Destin → Pensacola
});

it('is zero for the same point', function (): void {
    expect(Distance::miles(30.3935, -86.4958, 30.3935, -86.4958))->toBe(0.0);
});
