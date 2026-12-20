<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaSource;
use App\Models\Media;
use App\Repositories\MediaRepository;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Adds a picture to the library. The content must be at most 12 MB and a
 * JPEG, PNG or WebP by its bytes (never by the name: no HEIC, GIF or SVG); it
 * is turned upright, scaled to ORIGINAL_MAX_SIDE on its longest side and
 * re-encoded as WebP without EXIF (WebpImageConverter), stored on the
 * `public` disk at `media/{Y}/{m}/{uuid}.webp`, with its narrower variants
 * (ImageVariants) written next to it right away.
 */
final readonly class MediaUploader
{
    public const int ORIGINAL_MAX_SIDE = 2400;

    public const int MAX_MEGABYTES = 12;

    public const string TYPE_MESSAGE = 'The image must be a JPG, PNG or WebP file.';

    public const string SIZE_MESSAGE = 'The image may not be larger than 12 MB.';

    public function __construct(
        private WebpImageConverter $converter,
        private ImageVariants $imageVariants,
        private MediaRepository $mediaRepository,
    ) {}

    /**
     * @throws ValidationException under `$field`
     */
    public function store(
        string $content,
        MediaSource $source,
        ?string $alt = null,
        ?string $credit = null,
        ?string $license = null,
        ?string $creditUrl = null,
        string $field = 'image',
    ): Media {
        if (strlen($content) > self::MAX_MEGABYTES * 1024 * 1024) {
            throw ValidationException::withMessages([$field => self::SIZE_MESSAGE]);
        }

        $webp = $this->converter->convert($content, self::ORIGINAL_MAX_SIDE);
        $size = $webp === null ? false : getimagesizefromstring($webp);

        if ($webp === null || $size === false) {
            throw ValidationException::withMessages([$field => self::TYPE_MESSAGE]);
        }

        $uuid = Str::uuid()->toString();
        $path = sprintf('media/%s/%s.webp', now()->format('Y/m'), $uuid);
        $disk = Storage::disk(Media::DISK);
        $variants = [];

        $disk->put($path, $webp);

        foreach ($this->imageVariants->generate($webp) as $width => $bytes) {
            $variants[$width] = ImageVariants::pathFor($path, $width);
            $disk->put($variants[$width], $bytes);
        }

        try {
            return $this->mediaRepository->create([
                'uuid' => $uuid,
                'path' => $path,
                'variants' => $variants,
                'width' => $size[0],
                'height' => $size[1],
                'alt' => $alt,
                'source' => $source,
                'license' => $license,
                'credit' => $credit,
                'credit_url' => $creditUrl,
            ]);
        } catch (Throwable $exception) {
            $disk->delete([$path, ...array_values($variants)]);

            throw $exception;
        }
    }
}
