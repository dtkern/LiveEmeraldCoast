<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Text from an outside source made safe to show as plain text: tags gone
 * (scripts and styles with their content), entities decoded, block ends as
 * line breaks, spaces collapsed, at most one blank line in a row, and cut
 * at a word when too long.
 */
final class PlainText
{
    private const string ELLIPSIS = '…';

    public static function fromHtml(?string $html, int $max = 5000): ?string
    {
        if ($html === null) {
            return null;
        }

        $text = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $text = (string) preg_replace('#<!--.*?-->#s', '', $text);
        $text = (string) preg_replace('#<br\s*/?>|</(p|li|div|h[1-6])\s*>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);

        $lines = array_map(fn (string $line): string => trim((string) preg_replace('/[ \t\f\v]+/u', ' ', $line)), explode("\n", $text));
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));

        return $text === '' ? null : self::cut($text, $max);
    }

    /**
     * The same on one line, for titles and venue names.
     */
    public static function line(?string $text, int $max): ?string
    {
        $plain = self::fromHtml($text, PHP_INT_MAX);

        if ($plain === null) {
            return null;
        }

        return self::cut(trim((string) preg_replace('/\s+/u', ' ', $plain)), $max);
    }

    private static function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, $max - 1);
        $endsAtWord = preg_match('/\s/u', mb_substr($text, $max - 1, 1)) === 1;
        $space = mb_strrpos($cut, ' ');

        if (! $endsAtWord && $space !== false && $space > 0) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, " \n.,;:-").self::ELLIPSIS;
    }
}
