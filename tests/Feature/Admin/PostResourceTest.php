<?php

declare(strict_types=1);

use App\Enums\PublishStatus;
use App\Filament\Admin\Resources\PostCategories\Pages\CreatePostCategory;
use App\Filament\Admin\Resources\PostCategories\Pages\EditPostCategory;
use App\Filament\Admin\Resources\PostCategories\Pages\ListPostCategories;
use App\Filament\Admin\Resources\PostCategories\PostCategoryResource;
use App\Filament\Admin\Resources\Posts\Pages\CreatePost;
use App\Filament\Admin\Resources\Posts\Pages\EditPost;
use App\Filament\Admin\Resources\Posts\Pages\ListPosts;
use App\Filament\Admin\Resources\Posts\PostResource;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\User;
use App\Repositories\PostRepository;
use App\Services\Content\PostPreviewUrl;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->owner()->create());
});

it('creates a post as a sanitized draft', function (): void {
    $category = PostCategory::factory()->create();

    Livewire::test(CreatePost::class)
        ->fillForm([
            'title' => 'Sea turtle season',
            'slug' => 'sea-turtle-season',
            'post_category_id' => $category->id,
            'excerpt' => 'Lights out.',
            'body_html' => '<p onclick="x">Nests from May.</p>',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::sole();

    expect($post->status)->toBe(PublishStatus::Draft)
        ->and($post->post_category_id)->toBe($category->id)
        ->and($post->body_html)->not->toContain('onclick');
});

it('generates the slug from the title', function (): void {
    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'Best Grouper Sandwich!'])
        ->callFormComponentAction('slug', 'generateSlug')
        ->assertSchemaStateSet(['slug' => 'best-grouper-sandwich']);
});

it('schedules a post for a future date', function (): void {
    $post = Post::factory()->draft()->create();
    $when = now()->addDays(3)->startOfMinute();

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['published_at' => $when->copy()->timezone('America/Chicago')->toDateTimeString()])
        ->callAction('publish')
        ->assertActionHidden('publish')
        ->assertActionVisible('unpublish');

    expect($post->refresh()->isScheduled())->toBeTrue()
        ->and($post->published_at->equalTo($when))->toBeTrue();

    Livewire::test(ListPosts::class)->assertTableColumnStateSet('status_label', 'Scheduled', $post);
});

it('unpublishes and previews', function (): void {
    $this->freezeTime();
    $post = Post::factory()->published()->create();

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertActionHasUrl('preview', PostPreviewUrl::for($post))
        ->callAction('unpublish');

    expect($post->refresh()->status)->toBe(PublishStatus::Draft);
});

it('filters the list by category', function (): void {
    $food = PostCategory::factory()->create();
    $inFood = Post::factory()->inCategory($food)->create();
    $other = Post::factory()->create();

    $this->get(PostResource::getUrl('index'))->assertOk();

    Livewire::test(ListPosts::class)
        ->filterTable('post_category_id', $food->id)
        ->assertCanSeeTableRecords([$inFood])
        ->assertCanNotSeeTableRecords([$other]);
});

it('deletes a post', function (): void {
    $post = Post::factory()->create();

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])->callAction('delete');

    expect(Post::count())->toBe(0);
});

it('creates a category', function (): void {
    Livewire::test(CreatePostCategory::class)
        ->fillForm(['name' => 'Food and drink', 'slug' => 'food-and-drink', 'description' => 'Where to eat.'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(PostCategory::sole()->name)->toBe('Food and drink');
});

it('shows a taken slug on the post form', function (): void {
    Post::factory()->create(['slug' => 'taken']);

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'Another', 'slug' => 'taken', 'body_html' => '<p>x</p>'])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    $post = Post::factory()->create(['slug' => 'mine']);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['slug' => 'taken'])
        ->call('save')
        ->assertHasFormErrors(['slug']);
});

it('lists, edits and checks categories', function (): void {
    $category = PostCategory::factory()->create(['name' => 'Food', 'slug' => 'food']);
    Post::factory()->count(2)->inCategory($category)->create();

    $this->get(PostCategoryResource::getUrl('index'))->assertOk();
    Livewire::test(ListPostCategories::class)->assertCanSeeTableRecords([$category])->assertTableColumnStateSet('posts_count', 2, $category);

    Livewire::test(EditPostCategory::class, ['record' => $category->getRouteKey()])
        ->fillForm(['name' => 'Food and drink'])
        ->callFormComponentAction('slug', 'generateSlug')
        ->assertSchemaStateSet(['slug' => 'food-and-drink'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($category->refresh()->slug)->toBe('food-and-drink')->and($category->posts()->count())->toBe(2);

    Livewire::test(CreatePostCategory::class)
        ->fillForm(['name' => 'Copy', 'slug' => 'food-and-drink'])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('returns the latest live posts', function (): void {
    $older = Post::factory()->published()->create(['published_at' => now()->subDays(2)]);
    $newer = Post::factory()->published()->create(['published_at' => now()->subDay()]);
    Post::factory()->draft()->create();

    expect(app(PostRepository::class)->latestPublished(5)->pluck('id')->all())->toBe([$newer->id, $older->id]);
});
