<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\PostCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class PostCategoryRepository
{
    public function __construct(private PostRepository $posts) {}

    /**
     * Categories with at least one live post.
     *
     * @return Collection<int, PostCategory>
     */
    public function withLivePosts(): Collection
    {
        $live = $this->posts->published()->whereNotNull('post_category_id')->select('post_category_id');

        return PostCategory::query()->whereIn('id', $live)->orderBy('name')->get();
    }

    public function findBySlug(string $slug): ?PostCategory
    {
        return PostCategory::query()->where('slug', $slug)->first();
    }

    /**
     * @return Collection<int, PostCategory>
     */
    public function ordered(): Collection
    {
        return PostCategory::query()->orderBy('name')->get();
    }

    public function slugIsTaken(string $slug, ?int $exceptId = null): bool
    {
        return PostCategory::query()->where('slug', $slug)->when($exceptId !== null, fn (Builder $query): Builder => $query->whereKeyNot($exceptId))->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PostCategory
    {
        return PostCategory::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(PostCategory $category, array $attributes): PostCategory
    {
        $category->update($attributes);

        return $category;
    }
}
