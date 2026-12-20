<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\Pages\Pages\CreatePage;
use App\Models\Page;
use App\Models\User;
use App\Services\Content\PageSanitizer;
use Database\Seeders\AreaSeeder;
use Livewire\Livewire;

function linkSections(string $url): array
{
    return [
        ['type' => 'hero', 'variant' => 'split', 'data' => ['headline' => 'Hi', 'subheadline' => null, 'image_media_id' => null, 'cta_label' => 'Go', 'cta_url' => $url]],
        ['type' => 'cta_band', 'variant' => 'light', 'data' => ['headline' => 'Band', 'text' => null, 'cta_label' => 'Book', 'cta_url' => $url]],
        ['type' => 'link_cards', 'variant' => 'row', 'data' => ['heading' => 'Cards', 'items' => [['title' => 'Card', 'text' => null, 'url' => $url, 'image_media_id' => null]]]],
    ];
}

it('drops button and card links with an unsafe scheme', function (string $url): void {
    $sections = app(PageSanitizer::class)->sanitize(linkSections($url));

    expect($sections[0]['data']['cta_url'])->toBeNull()
        ->and($sections[1]['data']['cta_url'])->toBeNull()
        ->and($sections[2]['data']['items'][0]['url'])->toBeNull();
})->with(['javascript:alert(document.cookie)', ' JavaScript:alert(1)', 'data:text/html,x', 'vbscript:x', '//evil.example/x']);

it('keeps safe button and card links', function (string $url): void {
    $sections = app(PageSanitizer::class)->sanitize(linkSections($url));

    expect($sections[0]['data']['cta_url'])->toBe($url)->and($sections[2]['data']['items'][0]['url'])->toBe($url);
})->with(['/towns/destin', '#before-you-go', 'https://charters.example/book', 'mailto:hello@example.com', 'tel:+18505550100']);

it('refuses an unsafe button link in the page editor', function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => 'X', 'slug' => 'x', 'sections' => ['item-0' => ['type' => 'cta_band', 'data' => [
            'variant' => 'light', 'headline' => 'Band', 'text' => null, 'cta_label' => 'Book', 'cta_url' => 'javascript:alert(1)',
        ]]]])
        ->call('create')
        ->assertHasFormErrors(['sections.item-0.data.cta_url']);
});

it('marks outbound button and card links, sponsored on a sponsored page', function (): void {
    $this->seed(AreaSeeder::class);
    Page::factory()->custom('plain')->published()->create(['sections' => linkSections('https://charters.example/book')]);
    Page::factory()->custom('paid')->published()->create(['sponsored_by' => 'Destin Charters', 'sections' => linkSections('https://charters.example/book')]);
    Page::factory()->custom('inside')->published()->create(['sponsored_by' => 'Destin Charters', 'sections' => linkSections('/towns/destin')]);

    $plain = (string) $this->get('/plain')->getContent();
    $paid = (string) $this->get('/paid')->getContent();
    $inside = (string) $this->get('/inside')->getContent();

    expect(substr_count($plain, 'href="https://charters.example/book" rel="noopener"'))->toBe(3)
        ->and(substr_count($paid, 'href="https://charters.example/book" rel="noopener nofollow sponsored"'))->toBe(3)
        ->and(substr_count($inside, 'href="/towns/destin"'))->toBe(3)
        ->and($inside)->not->toContain('href="/towns/destin" rel=');
});
