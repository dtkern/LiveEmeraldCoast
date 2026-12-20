<?php

declare(strict_types=1);

use App\Enums\County;
use App\Models\Area;
use App\Models\Town;
use Database\Seeders\AreaSeeder;

it('seeds six areas and 35 towns with overlaps', function (): void {
    $this->seed(AreaSeeder::class);

    expect(Area::count())->toBe(6)->and(Town::count())->toBe(35)
        ->and(Town::where('slug', 'gulf-breeze')->first()->areas->pluck('slug')->sort()->values()->all())->toBe(['navarre', 'pensacola'])
        ->and(Town::where('slug', 'rosemary-beach')->first()->areas->pluck('slug')->sort()->values()->all())->toBe(['panama-city', 'santa-rosa-beach'])
        ->and(Town::where('slug', 'miramar-beach')->first()->areas->pluck('slug')->sort()->values()->all())->toBe(['destin', 'santa-rosa-beach'])
        ->and(Town::where('slug', 'okaloosa-island')->first()->areas->pluck('slug')->sort()->values()->all())->toBe(['destin', 'fort-walton-beach'])
        ->and(Area::orderBy('position')->pluck('slug')->all())->toBe(['panama-city', 'santa-rosa-beach', 'destin', 'fort-walton-beach', 'navarre', 'pensacola'])
        ->and(Area::where('slug', 'destin')->value('name'))->toBe('Miramar Beach / Destin');

    $navarre = Town::where('slug', 'navarre')->first();
    expect($navarre->county)->toBe(County::SantaRosa)
        ->and($navarre->county->label())->toBe('Santa Rosa County')
        ->and((float) $navarre->latitude)->toBe(30.4016)
        ->and($navarre->is_visible)->toBeTrue();
});

it('is idempotent and keeps owner edits', function (): void {
    $this->seed(AreaSeeder::class);
    Town::where('slug', 'destin')->update(['name' => 'Destin Harbor', 'latitude' => 30.4]);
    Town::where('slug', 'navarre')->update(['is_visible' => false]);
    Area::where('slug', 'navarre')->first()->towns()->detach(Town::where('slug', 'holley')->value('id'));

    $this->seed(AreaSeeder::class);

    expect(Town::count())->toBe(35)->and(Area::count())->toBe(6)
        ->and(Town::where('slug', 'destin')->value('name'))->toBe('Destin Harbor')
        ->and((float) Town::where('slug', 'destin')->value('latitude'))->toBe(30.4)
        ->and(Town::where('slug', 'navarre')->value('is_visible'))->toBeFalse();
});

it('adds a missing town without touching the others', function (): void {
    $this->seed(AreaSeeder::class);
    Town::where('slug', 'pace')->first()->areas()->detach();
    Town::where('slug', 'pace')->delete();

    $this->seed(AreaSeeder::class);

    expect(Town::where('slug', 'pace')->first()->areas->pluck('slug')->all())->toBe(['pensacola']);
});
