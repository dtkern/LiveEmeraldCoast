<?php

declare(strict_types=1);

namespace App\Services\Content;

use Illuminate\Support\Str;

/**
 * `Str::slug()` of the text, at most MAX_LENGTH (or a shorter given limit)
 * characters suffix included; a taken slug gets `-2`, `-3`… The caller says
 * what is taken (its repository, excluding the record being saved).
 */
final class SlugGenerator
{
    public const int MAX_LENGTH = 140;

    private const string FALLBACK = 'page';

    /**
     * @param  callable(string): bool  $isTaken
     * @param  int  $maxLength  the column's limit when shorter than MAX_LENGTH
     */
    public static function unique(string $text, callable $isTaken, int $maxLength = self::MAX_LENGTH): string
    {
        $base = Str::slug($text);
        $base = $base === '' ? self::FALLBACK : $base;
        $slug = self::cut($base, $maxLength);

        for ($suffix = 2; $isTaken($slug); $suffix++) {
            $slug = self::cut($base, $maxLength - strlen("-{$suffix}"))."-{$suffix}";
        }

        return $slug;
    }

    private static function cut(string $slug, int $length): string
    {
        return rtrim(substr($slug, 0, $length), '-');
    }
}
