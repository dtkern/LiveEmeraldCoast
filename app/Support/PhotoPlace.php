<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\PhotoSubject;
use App\Models\Beach;
use App\Models\GalleryPhoto;
use App\Models\Town;

/**
 * The place a gallery photo shows: its name, its page and the upload
 * form's `town:{id}` / `beach:{id}` value.
 */
final class PhotoPlace
{
    public static function name(GalleryPhoto $photo): string
    {
        $subject = $photo->subject;

        return $subject instanceof Town || $subject instanceof Beach ? $subject->name : 'a removed place';
    }

    public static function url(GalleryPhoto $photo): ?string
    {
        $subject = $photo->subject;

        return match (true) {
            $subject instanceof Town => route('towns.show', $subject->slug),
            $subject instanceof Beach => route('beaches.show', $subject->slug),
            default => null,
        };
    }

    public static function key(PhotoSubject $subject, int $id): string
    {
        return "{$subject->value}:{$id}";
    }

    /**
     * @return array{0: PhotoSubject, 1: int}|null
     */
    public static function parse(mixed $key): ?array
    {
        if (! is_string($key) || preg_match('/^(town|beach):(\d+)$/', $key, $matches) !== 1) {
            return null;
        }

        return [PhotoSubject::from($matches[1]), (int) $matches[2]];
    }
}
