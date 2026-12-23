<?php

declare(strict_types=1);

use App\Actions\Page\InstallLegalPagesAction;
use App\Enums\PublishStatus;
use App\Filament\Admin\Resources\Pages\PageResource;
use App\Filament\Admin\Resources\Pages\Pages\CreatePage;
use App\Filament\Admin\Resources\Pages\Pages\EditPage;
use App\Filament\Admin\Resources\Pages\Pages\ListPages;
use App\Models\Media;
use App\Models\Page;
use App\Models\Town;
use App\Models\User;
use App\Services\Content\PagePreviewUrl;
use App\Services\Navigation\SiteNavigation;
use Database\Seeders\AreaSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(AreaSeeder::class);
    $this->actingAs(User::factory()->owner()->create());
});

/**
 * Builder state with stable keys: one item per section.
 *
 * @param  list<array{type: string, data: array<string, mixed>}>  $items
 * @return array<string, array{type: string, data: array<string, mixed>}>
 */
function builderItems(array $items): array
{
    $keyed = [];

    foreach ($items as $index => $item) {
        $keyed["item-{$index}"] = $item;
    }

    return $keyed;
}

it('lists pages without intro pages', function (): void {
    $custom = Page::factory()->custom('our-beaches')->create(['title' => 'Our beaches']);
    $intro = Page::factory()->intro(Town::where('slug', 'destin')->first())->create(['title' => 'Destin intro']);

    $this->get(PageResource::getUrl('index'))->assertOk();
    Livewire::test(ListPages::class)->assertCanSeeTableRecords([$custom])->assertCanNotSeeTableRecords([$intro]);
});

it('creates a custom page with a hero and a towns_in_area block, stored sanitized', function (): void {
    Livewire::test(CreatePage::class)
        ->fillForm([
            'title' => 'Navarre Beach',
            'slug' => 'navarre-beach',
            'sections' => builderItems([
                ['type' => 'hero', 'data' => ['variant' => 'split', 'headline' => 'Navarre Beach', 'subheadline' => 'Quiet sand']],
                ['type' => 'rich_text', 'data' => ['variant' => 'default', 'html' => '<p onclick="x()">Turtles</p>']],
                ['type' => 'towns_in_area', 'data' => ['variant' => 'chips', 'area_id' => null]],
            ]),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = Page::where('slug', 'navarre-beach')->sole();
    expect($page->status)->toBe(PublishStatus::Draft)
        ->and(array_column($page->sections, 'type'))->toBe(['hero', 'rich_text', 'towns_in_area'])
        ->and($page->sections[0]['variant'])->toBe('split')
        ->and($page->sections[1]['data']['html'])->toBe('<p>Turtles</p>');
});

it('shows the reserved address message on the slug', function (): void {
    Livewire::test(CreatePage::class)
        ->fillForm(['title' => 'Blog', 'slug' => 'blog'])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    expect(Page::count())->toBe(0);
});

it('publishes a page and makes it reachable at its address', function (): void {
    $page = Page::factory()->custom('our-beaches')->draft()->create(['title' => 'Our beaches']);
    $this->get('/our-beaches')->assertNotFound();

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertActionVisible('publish')
        ->assertActionHidden('unpublish')
        ->callAction('publish');

    expect($page->refresh()->status)->toBe(PublishStatus::Published);
    $this->get('/our-beaches')->assertOk();

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])->callAction('unpublish');
    expect($page->refresh()->status)->toBe(PublishStatus::Draft);
});

it('edits a page and keeps its sections', function (): void {
    $page = Page::factory()->custom('our-beaches')->withRichText('<p>Old</p>')->create();

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['title' => 'New title', 'seo_title' => 'Beaches guide'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($page->refresh()->title)->toBe('New title')
        ->and($page->seo_title)->toBe('Beaches guide')
        ->and($page->sections[0]['data']['html'])->toBe('<p>Old</p>');
});

it('has no delete action on the home page', function (): void {
    $home = Page::factory()->home()->create();
    $custom = Page::factory()->custom('gone')->create();

    Livewire::test(EditPage::class, ['record' => $home->getRouteKey()])->assertActionHidden('delete');
    Livewire::test(EditPage::class, ['record' => $custom->getRouteKey()])->assertActionVisible('delete')->callAction('delete');

    expect(Page::whereKey($custom->id)->exists())->toBeFalse();
});

it('offers a signed preview', function (): void {
    $this->freezeTime();
    $page = Page::factory()->custom('draft-page')->create();
    $url = PagePreviewUrl::for($page);

    expect($url)->toContain('/preview/pages/'.$page->id)->toContain('signature=');

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertActionVisible('preview')
        ->assertActionHasUrl('preview', $url)
        ->assertActionShouldOpenUrlInNewTab('preview');
});

it('previews the share card with the page title when the share title is empty', function (): void {
    $page = Page::factory()->custom('share')->create(['title' => 'Grayton Beach guide']);

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertSee('Grayton Beach guide')
        ->fillForm(['og_title' => 'Grayton at sunset'])
        ->assertSee('Grayton at sunset');
});

it('puts a published page with show_in_nav in the menu after the config items', function (): void {
    Page::factory()->custom('about')->published()->create(['title' => 'About us', 'show_in_nav' => true, 'nav_label' => 'About', 'nav_position' => 2]);
    Page::factory()->custom('parking')->published()->create(['title' => 'Parking', 'show_in_nav' => true, 'nav_position' => 1]);
    Page::factory()->custom('hidden')->draft()->create(['title' => 'Draft', 'show_in_nav' => true]);

    $labels = collect(app(SiteNavigation::class)->main())->pluck('label')->all();

    expect(array_slice($labels, -2))->toBe(['Parking', 'About'])
        ->and($labels)->not->toContain('Draft');
});

it('generates a free page slug from the title', function (): void {
    Page::factory()->custom('navarre-beach')->create();

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => 'Navarre Beach'])
        ->callFormComponentAction('slug', 'generateSlug')
        ->assertSchemaStateSet(['slug' => 'navarre-beach-2']);

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => 'Blog'])
        ->callFormComponentAction('slug', 'generateSlug')
        ->assertSchemaStateSet(['slug' => 'blog-2']);
});

it('shows save errors on the page editor and loads its pictures', function (): void {
    $media = Media::factory()->create(['alt' => 'Pier at dawn']);
    $page = Page::factory()->custom('mine')->create(['og_image_media_id' => $media->id]);

    $component = Livewire::test(EditPage::class, ['record' => $page->getRouteKey()]);
    $files = $component->instance()->callSchemaComponentMethod('form.og_image_media_id', 'getUploadedFiles');

    expect(array_values($files))->toBe([['name' => 'Pier at dawn', 'size' => 0, 'type' => 'image/webp', 'url' => $media->url(480)]]);

    $component->fillForm(['slug' => 'admin'])->call('save')->assertHasFormErrors(['slug']);
});

it('lets the owner change a word inside a list on a legal page and save it', function (): void {
    app(InstallLegalPagesAction::class)->execute();
    $privacy = Page::where('slug', 'privacy')->firstOrFail();
    $component = Livewire::test(EditPage::class, ['record' => $privacy->getRouteKey()]);
    $key = array_key_first($component->get('data.sections'));
    $lists = array_keys(array_filter(
        $component->get("data.sections.{$key}.data.html.content"),
        fn (array $node): bool => $node['type'] === 'bulletList',
    ));
    $path = "data.sections.{$key}.data.html.content.{$lists[0]}.content.0.content.1.text";

    $component->set($path, ' your chosen display name.')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($privacy->refresh()->sections[0]['data']['html'])->toContain('your chosen display name.');
});
