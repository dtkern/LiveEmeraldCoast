<?php

declare(strict_types=1);

use App\Actions\Page\DeletePageAction;
use App\Actions\Page\PublishPageAction;
use App\Actions\Page\SavePageAction;
use App\Actions\Page\UnpublishPageAction;
use App\Enums\PageKind;
use App\Enums\PublishStatus;
use App\Models\Page;
use Illuminate\Validation\ValidationException;

it('refuses a reserved slug', function (string $slug): void {
    app(SavePageAction::class)->execute(null, ['kind' => 'custom', 'title' => 'X', 'slug' => $slug, 'sections' => []]);
})->with(['blog', 'towns', 'admin', 'sitemap.xml', 'beaches'])->throws(ValidationException::class, 'This address is used by the site. Choose another.');

it('refuses a malformed or taken slug', function (string $slug): void {
    Page::factory()->custom('taken')->create();

    app(SavePageAction::class)->execute(null, ['kind' => 'custom', 'title' => 'X', 'slug' => $slug, 'sections' => []]);
})->with(['Has Spaces', 'double--hyphen', 'taken', ''])->throws(ValidationException::class);

it('saves a custom page as a sanitized draft', function (): void {
    $page = app(SavePageAction::class)->execute(null, [
        'kind' => 'custom', 'title' => 'Navarre Beach', 'slug' => 'navarre-beach',
        'sections' => [['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p onclick="x">Sea turtles</p>']]],
        'seo_title' => 'Navarre Beach guide',
    ]);

    expect($page->kind)->toBe(PageKind::Custom)->and($page->status)->toBe(PublishStatus::Draft)
        ->and($page->sections[0]['data']['html'])->toBe('<p>Sea turtles</p>')
        ->and($page->seo_title)->toBe('Navarre Beach guide');
});

it('keeps its own slug on update and forces the home and intro slugs', function (): void {
    $page = Page::factory()->custom('our-beaches')->create();
    app(SavePageAction::class)->execute($page, ['title' => 'Our beaches', 'slug' => 'our-beaches']);

    $home = app(SavePageAction::class)->execute(null, ['kind' => 'home', 'title' => 'Home', 'slug' => 'ignored']);

    expect($page->refresh()->title)->toBe('Our beaches')->and($home->slug)->toBe('');
});

it('refuses a second home page', function (): void {
    Page::factory()->home()->create();

    app(SavePageAction::class)->execute(null, ['kind' => 'home', 'title' => 'Home again']);
})->throws(ValidationException::class);

it('publishes and unpublishes', function (): void {
    $page = Page::factory()->custom('x')->draft()->create();

    $published = app(PublishPageAction::class)->execute($page);
    expect($published->status)->toBe(PublishStatus::Published)->and($published->published_at)->not->toBeNull();

    $firstPublishedAt = $published->published_at;
    $this->travel(1)->day();
    expect(app(PublishPageAction::class)->execute($page)->published_at->equalTo($firstPublishedAt))->toBeTrue()
        ->and(app(UnpublishPageAction::class)->execute($page)->status)->toBe(PublishStatus::Draft);
});

it('refuses to delete the home page', function (): void {
    app(DeletePageAction::class)->execute(Page::factory()->home()->create());
})->throws(ValidationException::class);

it('deletes a custom page', function (): void {
    $page = Page::factory()->custom('gone')->create();
    app(DeletePageAction::class)->execute($page);

    expect(Page::count())->toBe(0);
});

it('drops the sponsored rel when a page stops being sponsored', function (): void {
    $sections = [['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p><a href="https://charters.example">Book</a></p>']]];
    $page = app(SavePageAction::class)->execute(null, ['kind' => 'custom', 'title' => 'Charters', 'slug' => 'charters', 'sponsored_by' => 'Destin Charters', 'sections' => $sections]);
    expect($page->sections[0]['data']['html'])->toContain('sponsored');

    $page = app(SavePageAction::class)->execute($page, ['title' => 'Charters', 'slug' => 'charters', 'sponsored_by' => null, 'sections' => $page->sections]);

    expect($page->sections[0]['data']['html'])->toContain('rel="noopener nofollow"')->not->toContain('sponsored');
});

it('re-checks the links when only the sponsor changes', function (): void {
    $sections = [['type' => 'rich_text', 'variant' => 'default', 'data' => ['html' => '<p><a href="https://charters.example">Book</a></p>']]];
    $page = app(SavePageAction::class)->execute(null, ['kind' => 'custom', 'title' => 'Charters', 'slug' => 'charters', 'sections' => $sections]);

    $page = app(SavePageAction::class)->execute($page, ['title' => 'Charters', 'slug' => 'charters', 'sponsored_by' => 'Destin Charters']);

    expect($page->sections[0]['data']['html'])->toContain('rel="noopener nofollow sponsored"');
});
