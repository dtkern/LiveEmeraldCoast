<?php

declare(strict_types=1);

namespace App\Services\Affiliates;

use App\Enums\AffiliateProgram;

/**
 * An affiliate link with placeholders: `{query}` (the search text),
 * `{lat}` and `{lng}`. Every value is filled in percent-encoded, so a
 * place's name can never add or change a parameter of the link.
 */
final class LinkPattern
{
    public static function fill(string $pattern, string $query, float $lat, float $lng): string
    {
        return strtr($pattern, [
            '{query}' => rawurlencode($query),
            '{lat}' => rawurlencode((string) $lat),
            '{lng}' => rawurlencode((string) $lng),
        ]);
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
