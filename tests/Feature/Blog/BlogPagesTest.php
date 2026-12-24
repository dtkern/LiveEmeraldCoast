<?php

declare(strict_types=1);

use App\Enums\MediaSource;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\Content\PostPreviewUrl;
use App\Services\Navigation\SiteNavigation;
use App\Services\Seo\JsonLdValidator;

it('hides drafts and future-dated posts everywhere', function (): void {
    $future = Post::factory()->published()->create(['slug' => 'soon', 'published_at' => now()->addDay()]);
    $draft = Post::factory()->draft()->create(['slug' => 'draft-post']);

    $this->get('/blog/soon')->assertNotFound();
    $this->get('/blog/draft-post')->assertNotFound();
    $this->get('/blog')->assertOk()->assertDontSee($future->title)->assertDontSee($draft->title);

    $this->travelTo(now()->addDays(2));
    $this->get('/blog/soon')->assertOk()->assertSee($future->title);
});

it('lists published posts newest first, twelve to a page', function (): void {
    $older = Post::factory()->published()->create(['title' => 'Older sunset walk', 'published_at' => now()->subDays(3)]);
    $newer = Post::factory()->published()->create(['title' => 'Newer turtle season', 'published_at' => now()->subDay()]);
    Post::factory()->published()->count(11)->create(['published_at' => now()->subHours(2)]);

    $this->get('/blog')->assertOk()->assertSee('Newer turtle season')->assertDontSee('Older sunset walk');
    $this->get('/blog?page=2')->assertOk()->assertSee('Older sunset walk');
    $this->get('/blog')->assertSee('href="'.route('blog.show', $newer->slug).'"', false);
});

it('lists the posts of a category, and a 404 for an unknown category', function (): void {
    $food = PostCategory::factory()->create(['slug' => 'food', 'name' => 'Food and drink']);
    Post::factory()->published()->inCategory($food)->create(['title' => 'Best grouper sandwich']);
    Post::factory()->published()->create(['title' => 'Kayaking the bayou']);

    $this->get('/blog/category/food')
        ->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('Food and drink')
        ->assertSee('Best grouper sandwich')
        ->assertDontSee('Kayaking the bayou')
        ->assertSee('<title>Food and drink', false);

    $this->get('/blog/category/nope')->assertNotFound();
});

it('labels sponsored posts and marks their links', function (): void {
    $post = Post::factory()->published()->sponsored('Destin Charters')->create([
        'body_html' => '<p><a href="https://charters.example/book" rel="noopener nofollow sponsored">Book a trip</a></p>',
    ]);

    $this->get('/blog/'.$post->slug)
        ->assertOk()
        ->assertSee('Sponsored by Destin Charters')
        ->assertSee('rel="noopener nofollow sponsored"', false);
});

it('writes BlogPosting JSON-LD and og:type article', function (): void {
    $category = PostCategory::factory()->create(['slug' => 'beaches', 'name' => 'Beaches']);
    $cover = Media::factory()->create(['alt' => 'Sand and surf']);
    $post = Post::factory()->published()->inCategory($category)->create([
        'title' => 'Ten quiet beaches',
        'cover_media_id' => $cover->id,
    ]);

    $html = $this->get('/blog/'.$post->slug)->assertOk()
        ->assertSee('<meta property="og:type" content="article">', false)
        ->assertSee('"BlogPosting"', false)
        ->assertSee('"headline":"Ten quiet beaches"', false)
        ->assertSee('"datePublished"', false)
        ->assertSeeInOrder(['"Home"', '"Blog"', '"Beaches"', '"Ten quiet beaches"'], false)
        ->assertSee($cover->url(1600), false)
        ->getContent();

    expect(app(JsonLdValidator::class)->validateHtml((string) $html))->toBe([]);
});

it('previews a draft post through a signed address only', function (): void {
    $post = Post::factory()->draft()->create(['title' => 'Work in progress']);

    $this->get(PostPreviewUrl::for($post))->assertOk()->assertSee('Work in progress')->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/preview/posts/'.$post->id)->assertForbidden();
});

it('adds Blog to the site menu', function (): void {
    $labels = array_map(fn ($item): string => $item->label, app(SiteNavigation::class)->main());

    expect($labels)->toContain('Blog');
});

it('gives each page of the list its own canonical address', function (): void {
    Post::factory()->published()->count(13)->create();
    $food = PostCategory::factory()->create(['slug' => 'food']);
    Post::factory()->published()->inCategory($food)->count(13)->create();

    $this->get('/blog')->assertSee('<link rel="canonical" href="'.url('/blog').'"', false);
    $this->get('/blog?page=2')->assertSee('<link rel="canonical" href="'.url('/blog').'?page=2"', false);
    $this->get('/blog/category/food?page=2')->assertSee('<link rel="canonical" href="'.url('/blog/category/food').'?page=2"', false);
});

it('shows a post cover credit once', function (): void {
    $cover = Media::factory()->create(['source' => MediaSource::Wikimedia, 'credit' => 'Jane Doe, CC BY 4.0, via Wikimedia Commons', 'license' => 'CC BY 4.0']);
    $post = Post::factory()->published()->create(['cover_media_id' => $cover->id]);

    $html = (string) $this->get('/blog/'.$post->slug)->assertOk()->getContent();

    expect(substr_count($html, 'Jane Doe, CC BY 4.0, via Wikimedia Commons'))->toBe(1);
});

it('lists only blog categories that have a published post', function (): void {
    $food = PostCategory::factory()->create(['slug' => 'food', 'name' => 'Food']);
    PostCategory::factory()->create(['slug' => 'empty-category', 'name' => 'Empty category']);
    Post::factory()->published()->inCategory($food)->create();

    $this->get('/blog')->assertOk()
        ->assertSee('href="'.url('/blog/category/food').'"', false)
        ->assertDontSee('/blog/category/empty-category', false);
});

it('answers 404 past the last blog page', function (): void {
    Post::factory()->published()->create();

    $this->get('/blog?page=1')->assertOk();
    $this->get('/blog?page=999')->assertNotFound();
});

it('answers 404 past the last page of a category', function (): void {
    $food = PostCategory::factory()->create(['slug' => 'food']);
    Post::factory()->published()->inCategory($food)->create();

    $this->get('/blog/category/food?page=999')->assertNotFound();
});
