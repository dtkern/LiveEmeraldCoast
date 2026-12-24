<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;

/**
 * Pictures for email: Outlook on Windows shows no WebP, so each library
 * picture gets a JPEG copy per email size, cropped to that size's shape,
 * made with GD once and kept on the public disk
 * (`newsletter/{uuid}-{width}.jpg`). Outside pictures are used as given
 * when they are https.
 */
final class EmailImages
{
    public const int THUMB = 128;

    public const int CARD = 360;

    public const int WIDE = 600;

    /** Width => height of each email size. */
    private const array SIZES = [self::THUMB => 104, self::CARD => 240, self::WIDE => 338];

    private const int QUALITY = 80;

    /**
     * The absolute URL of the picture's JPEG copy at an email size; null
     * when its file cannot be read.
     */
    public function forMedia(Media $media, int $width): ?string
    {
        $disk = Storage::disk(Media::DISK);
        $path = "newsletter/{$media->uuid}-{$width}.jpg";

        if (! $disk->exists($path)) {
            $jpeg = $this->convert($media, $width, self::SIZES[$width] ?? (int) round($width * 2 / 3));

            if ($jpeg === null) {
                return null;
            }

            $disk->put($path, $jpeg);
        }

        return url($disk->url($path));
    }

    public function forUrl(?string $url): ?string
    {
        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    private function convert(Media $media, int $width, int $height): ?string
    {
        $disk = Storage::disk(Media::DISK);
        $source = $media->path;
        $widths = array_keys($media->variants);
        sort($widths);

        foreach ($widths as $variantWidth) {
            if ($variantWidth >= $width && $disk->exists($media->variants[$variantWidth])) {
                $source = $media->variants[$variantWidth];

                break;
            }
        }

        $bytes = $disk->exists($source) ? $disk->get($source) : null;
        $image = is_string($bytes) && $bytes !== '' ? @imagecreatefromstring($bytes) : false;

        if ($image === false) {
            return null;
        }

        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);
        $scale = max($width / $sourceWidth, $height / $sourceHeight);
        $cropWidth = (int) round($width / $scale);
        $cropHeight = (int) round($height / $scale);
        $canvas = imagecreatetruecolor($width, $height);
        imagecopyresampled($canvas, $image, 0, 0, intdiv($sourceWidth - $cropWidth, 2), intdiv($sourceHeight - $cropHeight, 2), $width, $height, $cropWidth, $cropHeight);
        ob_start();
        imagejpeg($canvas, null, self::QUALITY);

        return (string) ob_get_clean();
    }
}
