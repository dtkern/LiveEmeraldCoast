<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

it('writes the tile settings and the attribution on the map element', function (): void {
    config()->set('lec.maps.tile_url', '');

    $html = Blade::render('<x-site.map label="Test" :lat="30.4" :lng="-86.5" list="x" />');

    expect($html)->toContain('data-tile-url=""')->toContain('aria-label="Test"')->toContain('Stadia Maps')
        ->toContain('role="region"')->toContain('data-zoom="15"')->toContain('data-max-zoom="20"')->toContain('data-list="x"');
});

it('uses the Stadia tiles by default', function (): void {
    expect(Blade::render('<x-site.map label="Test" :lat="30.4" :lng="-86.5" :zoom="13" list="x" />'))
        ->toContain('data-tile-url="https://tiles.stadiamaps.com/tiles/alidade_smooth/{z}/{x}/{y}{r}.png"')->toContain('data-zoom="13"');
});

it('names what its clusters hold, places by default', function (): void {
    expect(Blade::render('<x-site.map label="Test" :lat="30.4" :lng="-86.5" list="x" />'))->toContain('data-cluster-noun="places"');
    expect(Blade::render('<x-site.map label="Test" :lat="30.4" :lng="-86.5" list="x" cluster-noun="beaches" />'))->toContain('data-cluster-noun="beaches"');
});
