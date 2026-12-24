<?php

declare(strict_types=1);

use App\Data\PageContext;
use App\Enums\MediaSource;
use App\Models\HouseAd;
use App\Models\Media;
use App\Models\Town;
use App\Services\Content\LiveSectionRegistry;
use App\Services\Content\SectionRegistry;
use App\Services\Content\SectionRenderer;
use Database\Seeders\AreaSeeder;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
});

it('lists the static types first, then the live ones', function (): void {
    expect(array_keys(app(SectionRegistry::class)->all()))
        ->toBe(['hero', 'rich_text', 'image_gallery', 'faq', 'cta_band', 'link_cards', 'towns_in_area', 'beach_conditions', 'beach_access_map', 'beaches_nearby', 'events_in_area', 'photo_gallery', 'things_to_do_nearby', 'places_to_eat_nearby', 'sponsored_card'])
        ->and(app(SectionRegistry::class)->get('towns_in_area')->isLive)->toBeTrue()
        ->and(app(SectionRegistry::class)->has('nope'))->toBeFalse()
        ->and(app(SectionRegistry::class)->resolveVariant('hero', 'nope'))->toBe('full_bleed')
        ->and(app(SectionRegistry::class)->resolveVariant('hero', 'split'))->toBe('split')
        ->and(array_keys(app(LiveSectionRegistry::class)->all()))->toBe(['towns_in_area', 'beach_conditions', 'beach_access_map', 'beaches_nearby', 'events_in_area', 'photo_gallery', 'things_to_do_nearby', 'places_to_eat_nearby', 'sponsored_card']);
});

it('renders every variant of every section type with sample data', function (): void {
    HouseAd::factory()->create();
    $registry = app(SectionRegistry::class);
    foreach ($registry->all() as $definition) {
        foreach ($definition->variants as $variant) {
            $html = app(SectionRenderer::class)->render([['type' => $definition->type, 'variant' => $variant, 'data' => $definition->sampleData]], new PageContext(null, null));
            expect(trim((string) $html))->not->toBeEmpty("{$definition->type}/{$variant} rendered nothing");
        }
    }
});

it('renders pictures of sections from the library', function (): void {
    $media = Media::factory()->create(['alt' => 'Pier at dawn']);
    $html = (string) app(SectionRenderer::class)->render([
        ['type' => 'hero', 'variant' => 'split', 'data' => ['headline' => 'Hi', 'image_media_id' => $media->id]],
        ['type' => 'image_gallery', 'variant' => 'grid', 'data' => ['media_ids' => [$media->id], 'caption' => 'Pier']],
        ['type' => 'link_cards', 'variant' => 'row', 'data' => ['heading' => 'More', 'items' => [['title' => 'A', 'url' => '/a', 'image_media_id' => $media->id]]]],
    ], new PageContext(null, null));

    expect(substr_count($html, 'alt="Pier at dawn"'))->toBe(3);
});

it('falls back to the first variant and skips unknown types', function (): void {
    $renderer = app(SectionRenderer::class);
    $context = new PageContext(null, null);
    $data = ['headline' => 'Same'];

    expect((string) $renderer->render([['type' => 'hero', 'variant' => 'nope', 'data' => $data]], $context))
        ->toBe((string) $renderer->render([['type' => 'hero', 'variant' => 'full_bleed', 'data' => $data]], $context))
        ->and((string) $renderer->render([['type' => 'nope', 'variant' => 'x', 'data' => []]], $context))->toBe('');
});

it('lists the towns of the context area with their distance', function (): void {
    $destin = Town::where('slug', 'destin')->first();
    $html = (string) app(SectionRenderer::class)->render(
        [['type' => 'towns_in_area', 'variant' => 'list', 'data' => ['area_id' => null]]],
        new PageContext($destin, $destin->areas->first()),
    );

    expect($html)->toContain('Sandestin')->toContain('Niceville')->toContain(' mi')->not->toContain('Pensacola Beach');
});

it('puts the full-bleed hero credit in its own corner, not in the headline row', function (): void {
    $media = Media::factory()->create(['source' => MediaSource::Wikimedia, 'credit' => 'Jane Doe, CC BY 4.0, via Wikimedia Commons', 'license' => 'CC BY 4.0']);

    $html = (string) app(SectionRenderer::class)->render([
        ['type' => 'hero', 'variant' => 'full_bleed', 'data' => ['headline' => 'Hi', 'image_media_id' => $media->id]],
    ], new PageContext(null, null));

    expect(substr_count($html, 'Jane Doe, CC BY 4.0'))->toBe(1)
        ->and($html)->toMatch('/<div data-hero-credit class="[^"]*absolute[^"]*">\s*<small[^>]*>\s*Photo:\s*Jane Doe/');
});
