<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\PublishStatus;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Posts. "Published" means status published and a publish date that has come.
 */
final class PostRepository
{
    /**
     * @return LengthAwarePaginator<int, Post>
     */
    public function publishedPaginated(?PostCategory $category, int $perPage = 12): LengthAwarePaginator
    {
        return $this->published()
            ->with(['cover', 'category'])
            ->when($category !== null, fn (Builder $query): Builder => $query->where('post_category_id', $category?->id))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function findPublishedBySlug(string $slug): ?Post
    {
        return $this->published()->with(['cover', 'category'])->where('slug', $slug)->first();
    }

    /**
     * @return Collection<int, Post>
     */
    public function latestPublished(int $limit): Collection
    {
        return $this->published()->with(['cover', 'category'])->orderByDesc('published_at')->orderByDesc('id')->limit($limit)->get();
    }

    /**
     * Every live post, newest first.
     *
     * @return Collection<int, Post>
     */
    public function allLive(): Collection
    {
        return $this->published()->orderByDesc('published_at')->orderByDesc('id')->get();
    }

    public function slugIsTaken(string $slug, ?int $exceptId = null): bool
    {
        return Post::query()->where('slug', $slug)->when($exceptId !== null, fn (Builder $query): Builder => $query->whereKeyNot($exceptId))->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Post
    {
        return Post::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Post $post, array $attributes): Post
    {
        $post->update($attributes);

        return $post;
    }

    public function delete(Post $post): void
    {
        $post->delete();
    }

    /**
     * Status published and a publish date that has come.
     *
     * @return Builder<Post>
     */
    public function published(): Builder
    {
        return Post::query()
            ->where('status', PublishStatus::Published)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }
}
