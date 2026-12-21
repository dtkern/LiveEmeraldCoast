<?php

declare(strict_types=1);

use App\Models\Beach;
use Database\Seeders\AreaSeeder;
use Database\Seeders\BeachSeeder;

it('seeds 37 beaches once and keeps owner edits', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    Beach::where('slug', 'casino-beach')->update(['name' => 'Casino Beach']);
    $this->seed(BeachSeeder::class);

    expect(Beach::count())->toBe(37)
        ->and(Beach::where('slug', 'casino-beach')->value('name'))->toBe('Casino Beach')
        ->and(Beach::where('slug', 'mexico-beach')->first())
        ->tide_station->toBe('8728958')
        ->water_temp_station->toBe('8729210')
        ->uv_zip->toBe('32456');
});

it('links each seeded beach to its town and the nearest stations', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);

    $casino = Beach::where('slug', 'casino-beach')->with('town')->first();

    expect($casino->town->slug)->toBe('pensacola-beach')
        ->and($casino->tide_station)->toBe('8729807')
        ->and($casino->water_temp_station)->toBe('8729840')
        ->and($casino->uv_zip)->toBe('32561')
        ->and(Beach::where('slug', 'perdido-key-state-park')->value('assign_keywords'))->toBe(['Perdido Key State Park', 'Perido Key State Park']);
});

it('keeps a station the owner picked', function (): void {
    $this->seed([AreaSeeder::class, BeachSeeder::class]);
    Beach::where('slug', 'casino-beach')->update(['tide_station' => '8729678']);

    $this->seed(BeachSeeder::class);

    expect(Beach::where('slug', 'casino-beach')->value('tide_station'))->toBe('8729678');
});
