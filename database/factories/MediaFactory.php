<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MediaSource;
use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A library picture record (no file is written; use MediaUploader for that).
 *
 * @extends Factory<Media>
 */
final class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uuid = Str::uuid()->toString();
        $path = "media/2026/12/{$uuid}.webp";

        return [
            'uuid' => $uuid,
            'path' => $path,
            'variants' => [
                480 => "media/2026/12/{$uuid}-480.webp",
                960 => "media/2026/12/{$uuid}-960.webp",
                1600 => "media/2026/12/{$uuid}-1600.webp",
            ],
            'width' => 2000,
            'height' => 1333,
            'alt' => fake()->sentence(4),
            'source' => MediaSource::OwnerUpload,
            'license' => null,
            'credit' => null,
            'credit_url' => null,
        ];
    }
}
