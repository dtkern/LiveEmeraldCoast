<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;

/**
 * The SEO columns every public record carries (spec 6.4): search title and
 * description, canonical address, hide from search, and the share card.
 * Empty columns fall back to generated defaults (SeoMetaBuilder).
 */
final class SeoColumns
{
    public const array FIELDS = ['seo_title', 'seo_description', 'canonical_url', 'noindex', 'og_title', 'og_description', 'og_image_media_id'];

    public static function add(Blueprint $table): void
    {
        $table->string('seo_title', 70)->nullable();
        $table->string('seo_description', 170)->nullable();
        $table->string('canonical_url', 255)->nullable();
        $table->boolean('noindex')->default(false);
        $table->string('og_title', 95)->nullable();
        $table->string('og_description', 200)->nullable();
        $table->foreignId('og_image_media_id')->nullable()->constrained('media')->nullOnDelete();
    }

    /**
     * Validation rules of the SEO fields, for the Actions that save them.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'noindex' => ['sometimes', 'boolean'],
            'og_title' => ['nullable', 'string', 'max:95'],
            'og_description' => ['nullable', 'string', 'max:200'],
            'og_image_media_id' => ['nullable', 'integer', 'exists:media,id'],
        ];
    }
}
