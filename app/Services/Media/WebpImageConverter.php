<?php

declare(strict_types=1);

namespace App\Services\Media;

use finfo;
use GdImage;

/**
 * Raster photos without a library (GD only): the type is
 * read from the bytes (JPEG, PNG or WebP, never SVG), the image must decode
 * as that type, it is scaled down first (a quarter turn keeps the longest
 * side, and turning the small copy avoids a second full-size bitmap), a JPEG
 * is turned upright from its EXIF Orientation (JpegOrientation; GD ignores
 * it), and it is re-encoded as WebP, which drops EXIF and any trailing
 * payload. The longest side is scaled down to the given size;
 * images above MAX_PIXELS are refused before decoding (decompression bombs).
 */
final readonly class WebpImageConverter
{
    /**
     * Content MIME types accepted as input.
     *
     * @var list<string>
     */
    public const array SOURCE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const int MAX_PIXELS = 50_000_000;

    private const int QUALITY = 82;

    /**
     * The WebP bytes; null when the content is not an accepted raster image.
     */
    public function convert(string $content, int $maxSide): ?string
    {
        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->buffer($content);

        if (! in_array($mimeType, self::SOURCE_TYPES, true)) {
            return null;
        }

        $size = $this->quietly(fn (): array|false => getimagesizefromstring($content));

        if ($size === false || $size['mime'] !== $mimeType || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        $image = $this->quietly(fn (): GdImage|false => imagecreatefromstring($content));

        if (! $image instanceof GdImage) {
            return null;
        }

        $image = $this->scaledDown($image, $maxSide);

        if ($mimeType === 'image/jpeg') {
            $image = $this->upright($image, JpegOrientation::of($content));
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $written = imagewebp($image, null, self::QUALITY);
        $webp = (string) ob_get_clean();

        return $written && $webp !== '' ? $webp : null;
    }

    /**
     * Runs a GD/getimagesize call with its warnings swallowed: a broken file
     * ("truncated data") is a refusal, not an error to report.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function quietly(callable $call): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * EXIF orientations: 2 and 4 are mirrors, 3/6/8 rotations (imagerotate
     * turns counter-clockwise), 5 and 7 a mirror plus a quarter turn.
     */
    private function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        if (in_array($orientation, [4, 5], true)) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 6, 7 => 270,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function scaledDown(GdImage $image, int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest <= $maxSide) {
            return $image;
        }

        $scaled = imagescale(
            $image,
            max(1, (int) round($width * $maxSide / $longest)),
            max(1, (int) round($height * $maxSide / $longest)),
        );

        return $scaled instanceof GdImage ? $scaled : $image;
    }
}
