<?php

declare(strict_types=1);

namespace App\Services\Media;

use GdImage;

/**
 * The narrower WebP copies of a stored picture: `{name}-{width}.webp` next to
 * `{name}.webp`, one per width smaller than the picture (never upscaled), with
 * the aspect ratio kept.
 */
final class ImageVariants
{
    /** @var list<int> */
    public const array WIDTHS = [480, 960, 1600];

    private const int QUALITY = 80;

    public static function pathFor(string $path, int $width): string
    {
        return (string) preg_replace('/\.webp$/', "-{$width}.webp", $path);
    }

    /**
     * @return array<int, string> width => WebP bytes; empty when the image does not decode
     */
    public function generate(string $webp): array
    {
        set_error_handler(static fn (): bool => true);

        try {
            $image = imagecreatefromstring($webp);
        } finally {
            restore_error_handler();
        }

        if (! $image instanceof GdImage) {
            return [];
        }

        $variants = [];

        foreach (self::WIDTHS as $width) {
            if (imagesx($image) <= $width) {
                continue;
            }

            $scaled = imagescale($image, $width);

            if (! $scaled instanceof GdImage) {
                continue;
            }

            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);

            ob_start();
            $written = imagewebp($scaled, null, self::QUALITY);
            $bytes = (string) ob_get_clean();

            if ($written && $bytes !== '') {
                $variants[$width] = $bytes;
            }
        }

        return $variants;
    }
}
