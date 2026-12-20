<?php

declare(strict_types=1);

use App\Models\Town;
use App\Repositories\AreaRepository;
use App\Repositories\TownRepository;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
});

it('finds the nearest visible town', function (): void {
    expect(app(TownRepository::class)->nearest(30.3940, -86.4950)->slug)->toBe('destin');

    Town::where('slug', 'destin')->update(['is_visible' => false]);

    expect(app(TownRepository::class)->nearest(30.3940, -86.4950)->slug)->not->toBe('destin');
});

it('finds visible towns and areas by slug', function (): void {
    expect(app(TownRepository::class)->findVisibleBySlug('seaside')->name)->toBe('Seaside')
        ->and(app(TownRepository::class)->findVisibleBySlug('nowhere'))->toBeNull()
        ->and(app(AreaRepository::class)->findBySlug('navarre')->name)->toBe('Navarre')
        ->and(app(AreaRepository::class)->findBySlug('nowhere'))->toBeNull();

    Town::where('slug', 'seaside')->update(['is_visible' => false]);

    expect(app(TownRepository::class)->findVisibleBySlug('seaside'))->toBeNull();
});

it('lists areas in order with their visible towns', function (): void {
    Town::where('slug', 'holley')->update(['is_visible' => false]);

    $areas = app(AreaRepository::class)->ordered();

    expect($areas->pluck('slug')->first())->toBe('panama-city')
        ->and($areas->firstWhere('slug', 'navarre')->towns->pluck('slug')->all())->not->toContain('holley')
        ->and($areas->firstWhere('slug', 'navarre')->towns->pluck('slug')->all())->toContain('gulf-breeze');
});

it('returns no nearest town when none is visible', function (): void {
    Town::query()->update(['is_visible' => false]);

    expect(app(TownRepository::class)->nearest(30.3940, -86.4950))->toBeNull();
});
