<?php

declare(strict_types=1);

use App\Enums\ActivityCategory;
use App\Enums\PlaceKind;
use App\Models\Activity;
use App\Models\Place;
use App\Models\Town;
use App\Repositories\ActivityRepository;
use App\Services\Seo\SeoMetaBuilder;
use Database\Seeders\AreaSeeder;

beforeEach(fn () => $this->seed(AreaSeeder::class));

function activityIn(string $townSlug, array $attributes = []): Activity
{
    $town = Town::where('slug', $townSlug)->first();

    return Activity::factory()->create(['town_id' => $town->id, 'latitude' => $town->latitude, 'longitude' => $town->longitude, ...$attributes]);
}

function attractionIn(string $townSlug, string $name, PlaceKind $kind = PlaceKind::Attraction): Place
{
    $town = Town::where('slug', $townSlug)->first();

    return Place::factory()->kind($kind)->create(['name' => $name, 'town_id' => $town->id, 'latitude' => $town->latitude, 'longitude' => $town->longitude]);
}

it('lists activities and attractions with chips, the affiliate note and both credits', function (): void {
    activityIn('destin', ['title' => 'Sunset Dolphin Cruise', 'rating' => 4.9, 'review_count' => 812, 'price_from' => 39, 'duration_minutes' => 90]);
    activityIn('destin', ['title' => 'Deep Sea Fishing Charter', 'category' => ActivityCategory::Fishing, 'rating' => 4.7]);
    activityIn('pensacola', ['title' => 'Pensacola Ghost Walk', 'category' => ActivityCategory::Tours]);
    attractionIn('destin', 'Big Kahuna\'s Water Park', PlaceKind::WaterPark);
    attractionIn('destin', 'Destin History Museum', PlaceKind::Museum);
    attractionIn('destin', 'Harbor Grill', PlaceKind::Restaurant);
    $this->get('/things-to-do?area=destin')->assertOk()
        ->assertSee('Things to do in Miramar Beach / Destin', false)
        ->assertSee('Tours and activities')->assertSee('Attractions and places to go')
        ->assertSeeInOrder(['Sunset Dolphin Cruise', 'Deep Sea Fishing Charter'])->assertDontSee('Pensacola Ghost Walk')
        ->assertSee('(812 reviews)')->assertSee('From $39')->assertSee('1 h 30 min')
        ->assertSee('Big Kahuna&#039;s Water Park', false)->assertSee('Destin History Museum')->assertDontSee('Harbor Grill')
        ->assertSee('Dolphin cruises')->assertSee('Fishing trips')->assertSee('Attractions')->assertSee('Museums')->assertDontSee('Marinas')
        ->assertSee('We may earn a commission when you book through these links.')
        ->assertSee('href="'.route('pages.show', 'affiliate-disclosure').'"', false)
        ->assertSee('Viator')->assertSee('© OpenStreetMap contributors');
    $this->get('/things-to-do?area=destin&category=fishing')->assertSee('Deep Sea Fishing Charter')->assertDontSee('Sunset Dolphin Cruise')
        ->assertDontSee('Destin History Museum');
    $this->get('/things-to-do?area=destin&category=museums')->assertSee('Destin History Museum')->assertDontSee('Big Kahuna')
        ->assertDontSee('Deep Sea Fishing Charter');
});

it('shows only attractions and no booking words when Viator is not connected', function (): void {
    config(['lec.sources.viator.enabled' => false]);
    activityIn('destin', ['title' => 'Sunset Dolphin Cruise']);
    attractionIn('destin', 'Gulf Coast Museum', PlaceKind::Museum);
    $this->get('/things-to-do?area=all')->assertOk()->assertSee('Gulf Coast Museum')
        ->assertDontSee('Sunset Dolphin Cruise')->assertDontSee('Tours and activities')
        ->assertDontSee('Book on Viator')->assertDontSee('We may earn a commission');
});

it('shows an activity with its booking link, note and structured data', function (): void {
    $a = activityIn('destin', ['title' => 'Sunset Dolphin Cruise', 'rating' => 4.9, 'review_count' => 812, 'price_from' => 39,
        'image_url' => 'https://media-cdn.tripadvisor.com/media/x.jpg',
        'booking_url' => 'https://www.viator.com/tours/x?pid=P1&mcid=42383&medium=api&campaign=lec']);
    $more = activityIn('destin', ['title' => 'Crab Island Pontoon Adventure', 'category' => ActivityCategory::Cruises]);
    $html = $this->get("/things-to-do/{$a->slug}")->assertOk()
        ->assertSee('href="'.e($a->booking_url).'"', false)->assertSee('rel="nofollow sponsored noopener"', false)
        ->assertSee('Book on Viator')->assertSee('We may earn a commission')->assertSee('Photo: Viator')
        ->assertSeeText('In Destin')->assertSee('More things to do in Destin')->assertSee($more->title)
        ->getContent();
    $blocks = jsonLdBlocks($html);
    expect($blocks->pluck('@type'))->toContain('TouristTrip')->toContain('BreadcrumbList')
        ->and($blocks->firstWhere('@type', 'TouristTrip'))
        ->offers->toMatchArray(['price' => '39.00', 'priceCurrency' => 'USD', 'url' => $a->booking_url])
        ->aggregateRating->toMatchArray(['ratingValue' => '4.9', 'reviewCount' => 812]);
});

it('leaves the town out of the title when the title names it', function (): void {
    $named = activityIn('destin', ['title' => 'Sunset Dolphin Cruise in Destin Harbor']);
    $plain = activityIn('destin', ['title' => 'Parasailing over the Gulf']);
    $this->get("/things-to-do/{$named->slug}")->assertSee('<title>Sunset Dolphin Cruise in Destin Harbor |', false);
    $this->get("/things-to-do/{$plain->slug}")->assertSee('<title>Parasailing over the Gulf in Destin |', false);
});

it('answers 404 for a missing or hidden activity, or one whose partner is off', function (array $state, bool $connected): void {
    config(['lec.sources.viator.enabled' => $connected]);
    $a = activityIn('destin', $state);
    $this->get("/things-to-do/{$a->slug}")->assertNotFound();
})->with([
    'missing' => [['missing_since' => now()], true],
    'hidden' => [['is_visible' => false], true],
    'not connected' => [[], false],
]);

it('pages the attractions with a canonical and lists the activities in the sitemap', function (): void {
    foreach (range(1, 25) as $i) {
        attractionIn('destin', sprintf('Attraction %02d', $i));
    }
    $a = activityIn('destin');
    $html = $this->get('/things-to-do?area=destin&page=2')->assertSee('Attraction 25')->assertDontSee('Attraction 01')->getContent();
    expect($html)->toContain('<link rel="canonical" href="'.SeoMetaBuilder::canonicalFor('/things-to-do').'?area=destin&amp;page=2">');
    $this->get('/sitemap.xml')->assertSee(SeoMetaBuilder::canonicalFor('/things-to-do/'.$a->slug), false)
        ->assertSee(SeoMetaBuilder::canonicalFor('/things-to-do'), false);
});

it('turns on Things to do in the menu', function (): void {
    $this->get('/')->assertSee('href="'.route('activities.index').'"', false);
});

it('lists activities without a partner key on a local machine only, so seeded ones show in development', function (string $environment, int $listed): void {
    activityIn('destin', ['title' => 'Seeded Dolphin Cruise']);
    config(['lec.sources.viator.enabled' => false]);
    app()->detectEnvironment(fn (): string => $environment);

    expect(app(ActivityRepository::class)->listed()->count())->toBe($listed);
})->with([
    'local' => ['local', 1],
    'testing' => ['testing', 0],
    'production' => ['production', 0],
]);
