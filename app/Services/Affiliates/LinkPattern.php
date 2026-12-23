<?php

declare(strict_types=1);

namespace App\Services\Affiliates;

use App\Enums\AffiliateProgram;

/**
 * An affiliate link with placeholders: `{query}` (the search text),
 * `{lat}` and `{lng}`. Every value is filled in percent-encoded, so a
 * place's name can never add or change a parameter of the link. A
 * network's deep link carries the shop's link already encoded inside one
 * of its own parameters, and each hop decodes it once: a placeholder sits
 * one level deeper for each encoded `=` (`%3D`, `%253D`, …) before it, and
 * is encoded once more per level.
 */
final class LinkPattern
{
    public static function fill(string $pattern, string $query, float $lat, float $lng): string
    {
        $values = ['query' => $query, 'lat' => (string) $lat, 'lng' => (string) $lng];

        return (string) preg_replace_callback('/\{(query|lat|lng)\}/', function (array $match) use ($pattern, $values): string {
            $before = substr($pattern, 0, $match[0][1]);
            $value = rawurlencode($values[$match[1][0]]);

            for ($equals = '%3D'; stripos($before, $equals) !== false; $equals = '%25'.substr($equals, 1)) {
                $value = rawurlencode($value);
            }

            return $value;
        }, $pattern, flags: PREG_OFFSET_CAPTURE);
    }

    /**
     * Why a pattern can't be saved for the program, or null when it can.
     */
    public static function problem(AffiliateProgram $program, string $pattern): ?string
    {
        if (! str_starts_with($pattern, 'https://')) {
            return 'The link must start with https://.';
        }

        $parts = parse_url(self::fill($pattern, 'q', 0.0, 0.0));
        $host = is_array($parts) && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port'])
            ? strtolower($parts['host'] ?? '')
            : '';

        if (! in_array($host, $program->allowedHosts(), true)) {
            return "Use a link from {$program->label()}'s own link tool (allowed: ".implode(', ', $program->allowedHosts()).').';
        }

        return null;
    }
}
