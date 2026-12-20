<?php

declare(strict_types=1);

namespace App\Services\Media;

/**
 * The EXIF Orientation (tag 0x0112 of IFD0, 1 to 8) of a JPEG, read from its
 * APP1 segment without the `exif` extension, so a phone photo can be turned
 * upright before its EXIF is dropped (WebpImageConverter). Anything missing,
 * malformed or out of range reads as 1 (upright); every offset is bounded.
 */
final class JpegOrientation
{
    public const int UPRIGHT = 1;

    private const int ORIENTATION_TAG = 0x0112;

    public static function of(string $jpeg): int
    {
        $tiff = self::exifTiff($jpeg);

        return $tiff === null ? self::UPRIGHT : self::orientationIn($tiff);
    }

    /**
     * The TIFF block of the first `Exif` APP1 segment before the image data.
     */
    private static function exifTiff(string $jpeg): ?string
    {
        $length = strlen($jpeg);
        $position = 2;

        while ($position + 4 <= $length && $jpeg[$position] === "\xFF") {
            $marker = ord($jpeg[$position + 1]);

            if ($marker === 0xDA || $marker === 0xD9) {
                return null;
            }

            $segmentLength = (int) unpack('n', $jpeg, $position + 2)[1];

            if ($segmentLength < 2 || $position + 2 + $segmentLength > $length) {
                return null;
            }

            if ($marker === 0xE1 && substr($jpeg, $position + 4, 6) === "Exif\0\0") {
                return substr($jpeg, $position + 10, $segmentLength - 8);
            }

            $position += 2 + $segmentLength;
        }

        return null;
    }

    private static function orientationIn(string $tiff): int
    {
        $length = strlen($tiff);

        if ($length < 8) {
            return self::UPRIGHT;
        }

        [$short, $long] = match (substr($tiff, 0, 2)) {
            'II' => ['v', 'V'],
            'MM' => ['n', 'N'],
            default => [null, null],
        };

        if ($short === null || (int) unpack($short, $tiff, 2)[1] !== 0x2A) {
            return self::UPRIGHT;
        }

        $ifd = (int) unpack($long, $tiff, 4)[1];

        if ($ifd + 2 > $length) {
            return self::UPRIGHT;
        }

        $entries = (int) unpack($short, $tiff, $ifd)[1];

        for ($index = 0; $index < $entries; $index++) {
            $entry = $ifd + 2 + $index * 12;

            if ($entry + 12 > $length) {
                break;
            }

            if ((int) unpack($short, $tiff, $entry)[1] === self::ORIENTATION_TAG) {
                $orientation = (int) unpack($short, $tiff, $entry + 8)[1];

                return $orientation >= 1 && $orientation <= 8 ? $orientation : self::UPRIGHT;
            }
        }

        return self::UPRIGHT;
    }
}
