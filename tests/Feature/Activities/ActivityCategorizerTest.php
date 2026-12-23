<?php

declare(strict_types=1);

use App\Enums\ActivityCategory;
use App\Services\Activities\ActivityCategorizer;

it('categorizes titles by the first matching rule', function (string $title, ActivityCategory $category): void {
    expect(ActivityCategorizer::for($title))->toBe($category);
})->with([
    ['Half-Day Deep Sea Fishing Charter', ActivityCategory::Fishing],
    ['Private Charter to Shell Island', ActivityCategory::Fishing],
    ['Sunset Dolphin Cruise', ActivityCategory::Dolphins],
    ['Guided Snorkel Tour', ActivityCategory::Snorkeling],
    ['Scuba Dive at the Wreck', ActivityCategory::Snorkeling],
    ['Clear Kayak Tour', ActivityCategory::Paddling],
    ['Stand-Up Paddleboard Rental', ActivityCategory::Paddling],
    ['Parasailing over the Gulf', ActivityCategory::WaterSports],
    ['Jet Ski Tour of the Bay', ActivityCategory::WaterSports],
    ['Banana Boat Ride', ActivityCategory::WaterSports],
    ['Crab Island Pontoon Adventure', ActivityCategory::Cruises],
    ['Pirate Cruise', ActivityCategory::Cruises],
    ['Food Tour of Seaside', ActivityCategory::FoodDrink],
    ['Brewery Tasting Walk', ActivityCategory::FoodDrink],
    ['Guided Segway Ride', ActivityCategory::Outdoors],
    ['Eco Nature Walk', ActivityCategory::Outdoors],
    ['Haunted History Walking Tour', ActivityCategory::Tours],
    ['Cookbook Signing', ActivityCategory::Tours],
    ['Ecology Lecture', ActivityCategory::Tours],
]);

it('labels every category', function (): void {
    expect(ActivityCategory::Fishing->label())->toBe('Fishing trips')
        ->and(ActivityCategory::WaterSports->label())->toBe('Water sports')
        ->and(ActivityCategory::FoodDrink->label())->toBe('Food and drink')
        ->and(ActivityCategory::Tours->label())->toBe('Tours');
});
