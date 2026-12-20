<?php

declare(strict_types=1);

use App\Services\Navigation\SiteNavigation;
use Illuminate\Support\Facades\Route;

it('shows only navigation items whose route exists', function (): void {
    Route::get('/_test/beaches', fn () => 'x')->name('fake.beaches');
    Route::getRoutes()->refreshNameLookups();
    config()->set('lec.navigation.main', [['label' => 'Beaches', 'route' => 'fake.beaches'], ['label' => 'Events', 'route' => 'missing.route']]);

    expect(collect(app(SiteNavigation::class)->main())->pluck('label')->all())->toBe(['Beaches']);
});

it('marks the current item', function (): void {
    Route::get('/_test/beaches', fn () => collect(app(SiteNavigation::class)->tabs())
        ->map(fn ($item): string => $item->label.':'.($item->isCurrent ? 'yes' : 'no'))->implode(','))->name('fake.beaches');
    Route::get('/_test/events', fn () => 'x')->name('fake.events');
    Route::getRoutes()->refreshNameLookups();
    config()->set('lec.navigation.tabs', [['label' => 'Beaches', 'route' => 'fake.beaches'], ['label' => 'Events', 'route' => 'fake.events']]);

    $this->get('/_test/beaches')->assertOk()->assertContent('Beaches:yes,Events:no');
});

it('lists the planned sections in the config', function (): void {
    expect(collect(config('lec.navigation.main'))->pluck('route')->all())
        ->toBe(['beaches.index', 'events.index', 'places.eat', 'places.stay', 'activities.index', 'blog.index'])
        ->and(collect(config('lec.navigation.tabs'))->pluck('label')->all())
        ->toBe(['Today', 'Beaches', 'Events', 'Do', 'Saved']);
});
