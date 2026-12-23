<?php

declare(strict_types=1);

use App\Data\EventData;
use App\Models\Town;
use App\Services\Events\TownResolver;
use Database\Seeders\AreaSeeder;

beforeEach(fn () => $this->seed(AreaSeeder::class));

function resolvedSlug(EventData $event, ?string $default = null): ?string
{
    return app(TownResolver::class)->resolve($event, $default)?->slug;
}

it('resolves towns by venue name before coordinates', function (): void {
    $uwf = new EventData('x', 'Game', null, now()->toImmutable(), null, false, city: 'Pensacola', latitude: 30.545338, longitude: -87.22093);
    expect(resolvedSlug($uwf))->toBe('pensacola');   // Pace is nearer, the city says Pensacola
});

it('prefers the longest town name in the venue', function (): void {
    $event = new EventData('x', 'Show', null, now()->toImmutable(), null, false, venueName: 'Panama City Beach Amphitheater', city: 'Destin');
    expect(resolvedSlug($event))->toBe('panama-city-beach');
});

it('matches whole words only', function (): void {
    $event = new EventData('x', 'Show', null, now()->toImmutable(), null, false, venueName: 'Pacetown Hall', city: 'Niceville');
    expect(resolvedSlug($event))->toBe('niceville');
});

it('falls back from city to address, coordinates, the default town, then nothing', function (): void {
    $now = now()->toImmutable();
    expect(resolvedSlug(new EventData('x', 'A', null, $now, null, false, address: '100 Main St, Milton, FL')))->toBe('milton')
        ->and(resolvedSlug(new EventData('x', 'B', null, $now, null, false, latitude: 30.396, longitude: -86.49)))->toBe('destin')
        ->and(resolvedSlug(new EventData('x', 'C', null, $now, null, false, latitude: 25.76, longitude: -80.19), 'niceville'))->toBe('niceville')
        ->and(resolvedSlug(new EventData('x', 'D', null, $now, null, false, latitude: 25.76, longitude: -80.19)))->toBeNull();
});

it('never resolves to a hidden town', function (): void {
    Town::where('slug', 'milton')->update(['is_visible' => false]);
    $event = new EventData('x', 'A', null, now()->toImmutable(), null, false, venueName: 'Milton Library', city: 'Milton');
    expect(resolvedSlug($event))->toBeNull()
        ->and(resolvedSlug($event, 'milton'))->toBeNull();
});
