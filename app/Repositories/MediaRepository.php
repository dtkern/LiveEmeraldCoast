<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Media;

/**
 * Reads and writes of library pictures.
 */
final class MediaRepository
{
    public function find(?int $id): ?Media
    {
        return $id === null ? null : Media::query()->find($id);
    }

    public function findByAlt(string $alt): ?Media
    {
        return Media::query()->where('alt', $alt)->orderBy('id')->first();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, Media> by id
     */
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Media::query()->whereKey($ids)->get()->keyBy('id')->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Media
    {
        return Media::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Media $media, array $attributes): Media
    {
        $media->fill($attributes)->save();

        return $media;
    }
}
