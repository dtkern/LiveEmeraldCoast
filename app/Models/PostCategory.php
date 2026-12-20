<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasSeoFields;
use Carbon\CarbonImmutable;
use Database\Factories\PostCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A blog category, with its own page at /blog/category/{slug}.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $canonical_url
 * @property bool $noindex
 * @property string|null $og_title
 * @property string|null $og_description
 * @property int|null $og_image_media_id
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'slug', 'name', 'description',
    'seo_title', 'seo_description', 'canonical_url', 'noindex', 'og_title', 'og_description', 'og_image_media_id',
])]
final class PostCategory extends Model implements HasSeoFields
{
    /** @use HasFactory<PostCategoryFactory> */
    use HasFactory;

    public function seoField(string $name): mixed
    {
        return $this->getAttribute($name);
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'noindex' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
