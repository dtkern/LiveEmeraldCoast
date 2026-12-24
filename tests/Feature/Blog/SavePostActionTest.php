<?php

declare(strict_types=1);

use App\Actions\Post\PublishPostAction;
use App\Actions\Post\SavePostAction;
use App\Actions\Post\UnpublishPostAction;
use App\Actions\PostCategory\SavePostCategoryAction;
use App\Enums\PublishStatus;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Validation\ValidationException;

it('saves a post as a sanitized draft', function (): void {
    $post = app(SavePostAction::class)->execute(null, [
        'title' => 'Sea turtle season',
        'slug' => 'sea-turtle-season',
        'excerpt' => 'Lights out on the beach.',
        'body_html' => '<p onclick="x">Nests from May.</p><script>alert(1)</script><p><a href="https://turtles.example">Read more</a></p>',
    ]);

    expect($post->status)->toBe(PublishStatus::Draft)
        ->and($post->published_at)->toBeNull()
        ->and($post->body_html)->toContain('Nests from May.')->not->toContain('onclick')->not->toContain('<script')
        ->and($post->body_html)->toContain('rel="noopener"')->not->toContain('sponsored');
});

it('marks outbound links sponsored on a sponsored post', function (): void {
    $post = app(SavePostAction::class)->execute(null, [
        'title' => 'Fishing charters', 'slug' => 'fishing-charters', 'sponsored_by' => 'Destin Charters',
        'body_html' => '<p><a href="https://charters.example">Book</a></p>',
    ]);

    expect($post->body_html)->toContain('rel="noopener nofollow sponsored"');
});

it('refuses a malformed or taken slug', function (string $slug): void {
    Post::factory()->create(['slug' => 'taken']);

    app(SavePostAction::class)->execute(null, ['title' => 'X', 'slug' => $slug, 'body_html' => '<p>x</p>']);
})->with(['Has Spaces', 'double--hyphen', 'taken', ''])->throws(ValidationException::class);

it('keeps its own slug on update', function (): void {
    $post = Post::factory()->create(['slug' => 'mine']);

    expect(app(SavePostAction::class)->execute($post, ['slug' => 'mine', 'title' => 'Renamed'])->title)->toBe('Renamed');
});

it('publishes now, or on the chosen future date', function (): void {
    $this->freezeSecond();
    $now = app(PublishPostAction::class)->execute(Post::factory()->draft()->create());
    $later = app(PublishPostAction::class)->execute(Post::factory()->draft()->create(['published_at' => now()->addWeek()]));

    expect($now->status)->toBe(PublishStatus::Published)
        ->and($now->published_at->equalTo(now()))->toBeTrue()
        ->and($now->isLive())->toBeTrue()
        ->and($later->isScheduled())->toBeTrue()
        ->and($later->isLive())->toBeFalse()
        ->and(app(UnpublishPostAction::class)->execute($now)->status)->toBe(PublishStatus::Draft);
});

it('saves a category with a unique slug', function (): void {
    $category = app(SavePostCategoryAction::class)->execute(null, ['name' => 'Food and drink', 'slug' => 'food']);

    expect($category)->toBeInstanceOf(PostCategory::class)->and($category->slug)->toBe('food');

    app(SavePostCategoryAction::class)->execute(null, ['name' => 'Food', 'slug' => 'food']);
})->throws(ValidationException::class, 'Another category already uses this address.');

it('drops the sponsored rel when a post stops being sponsored', function (): void {
    $post = app(SavePostAction::class)->execute(null, [
        'title' => 'Fishing charters', 'slug' => 'fishing-charters', 'sponsored_by' => 'Destin Charters',
        'body_html' => '<p><a href="https://charters.example">Book</a></p>',
    ]);

    $post = app(SavePostAction::class)->execute($post, ['sponsored_by' => null, 'body_html' => $post->body_html]);

    expect($post->body_html)->toContain('rel="noopener nofollow"')->not->toContain('sponsored');
});

it('keeps a sponsored rel the owner typed on a post that was never sponsored', function (): void {
    $post = app(SavePostAction::class)->execute(null, [
        'title' => 'Our picks', 'slug' => 'our-picks',
        'body_html' => '<p><a href="https://partner.example" rel="sponsored">Partner</a></p>',
    ]);

    $post = app(SavePostAction::class)->execute($post, ['sponsored_by' => null, 'body_html' => $post->body_html]);

    expect($post->body_html)->toContain('sponsored');
});
