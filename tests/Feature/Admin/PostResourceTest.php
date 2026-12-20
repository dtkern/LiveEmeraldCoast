<?php

declare(strict_types=1);

use App\Enums\PublishStatus;
use App\Filament\Admin\Resources\PostCategories\Pages\CreatePostCategory;
use App\Filament\Admin\Resources\Posts\Pages\CreatePost;
use App\Filament\Admin\Resources\Posts\Pages\EditPost;
use App\Filament\Admin\Resources\Posts\Pages\ListPosts;
use App\Filament\Admin\Resources\Posts\PostResource;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\User;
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
        ->fillForm(['published_at' => $when->toDateTimeString()])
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
