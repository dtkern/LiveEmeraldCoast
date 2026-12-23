<?php

declare(strict_types=1);

use App\Enums\PlaceKind;
use App\Models\Media;
use App\Models\Page;
use App\Models\Place;
use App\Models\Town;
use Database\Seeders\AreaSeeder;
use Database\Seeders\HomePageSeeder;

it('preloads the home hero picture', function (): void {
    $this->seed([AreaSeeder::class, HomePageSeeder::class]);
    $media = Media::factory()->create();
    $home = Page::query()->where('kind', 'home')->firstOrFail();
    $sections = $home->sections;
    $sections[0]['data']['image_media_id'] = $media->id;
    $home->update(['sections' => $sections]);

    $html = (string) $this->get('/')->assertOk()->getContent();
    $head = substr($html, 0, (int) strpos($html, '</head>'));

    expect(substr_count($html, 'rel="preload" as="image"'))->toBe(1)
        ->and($head)->toMatch('#<link rel="preload" as="image" href="[^"]+" imagesrcset="[^"]+" imagesizes="100vw" fetchpriority="high">#');

    $preload = (int) strpos($head, 'rel="preload" as="image"');
    $stylesheet = strpos($head, 'rel="stylesheet"');

    expect($stylesheet === false || $preload < $stylesheet)->toBeTrue();
});

it('gives the Eat and Stay lists an h2 before their cards', function (string $path, PlaceKind $kind): void {
    $this->seed(AreaSeeder::class);
    $town = Town::query()->where('slug', 'destin')->firstOrFail();
    Place::factory()->kind($kind)->create(['town_id' => $town->id, 'latitude' => $town->latitude, 'longitude' => $town->longitude]);

    $html = mainOfPage((string) $this->get($path)->assertOk()->getContent());

    $h2 = strpos($html, '<h2');
    $h3 = strpos($html, '<h3');

    expect($h3)->toBeInt()
        ->and($h2)->toBeInt()
        ->and($h2)->toBeLessThan($h3);
})->with([
    'eat' => ['/eat', PlaceKind::Restaurant],
    'stay' => ['/stay', PlaceKind::Hotel],
]);

/**
 * The page's main content (header and footer left out).
 */
function mainOfPage(string $html): string
{
    preg_match('#<main id="main">(.*)</main>#s', $html, $match);

    return $match[1] ?? '';
}
