<?php

declare(strict_types=1);

use App\Support\Units;

it('converts Celsius to whole Fahrenheit', function (): void {
    expect(Units::fahrenheit(12.0))->toBe(54)
        ->and(Units::fahrenheit(-1.5))->toBe(29)
        ->and(Units::fahrenheit(null))->toBeNull();
});

it('converts km/h to whole mph', function (): void {
    expect(Units::mph(9.252))->toBe(6)
        ->and(Units::mph(0.0))->toBe(0)
        ->and(Units::mph(null))->toBeNull();
});

it('names the compass point of a direction', function (): void {
    expect(Units::compass(0.0))->toBe('N')
        ->and(Units::compass(90.0))->toBe('E')
        ->and(Units::compass(202.5))->toBe('SSW')
        ->and(Units::compass(350.0))->toBe('N')
        ->and(Units::compass(null))->toBeNull();
});
