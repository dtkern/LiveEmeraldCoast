<?php

declare(strict_types=1);

namespace App\Services\Content;

use HTMLPurifier_AttrTransform;
use HTMLPurifier_Config;
use HTMLPurifier_Context;

/**
 * A link to another site (an absolute URL whose host is not the site's)
 * always carries `rel="noopener"`, plus `nofollow sponsored` in sponsored
 * content; links on the site keep no forced rel. Content that just stopped
 * being sponsored (`unsponsor`) loses `sponsored` from those links.
 */
final class ExternalLinkRel extends HTMLPurifier_AttrTransform
{
    public function __construct(
        private readonly string $siteHost,
        private readonly bool $sponsored,
        private readonly bool $unsponsor = false,
    ) {}

    /**
     * @param  array<string, string>  $attr
     * @param  HTMLPurifier_Config  $config
     * @param  HTMLPurifier_Context  $context
     * @return array<string, string>
     */
    public function transform($attr, $config, $context): array
    {
        $href = trim($attr['href'] ?? '');

        if (preg_match('#^(https?:)?//#i', $href) !== 1) {
            return $attr;
        }

        $host = parse_url(str_starts_with($href, '//') ? "https:{$href}" : $href, PHP_URL_HOST);

        if (is_string($host) && strcasecmp($host, $this->siteHost) === 0) {
            return $attr;
        }

        $forced = $this->sponsored ? ['noopener', 'nofollow', 'sponsored'] : ['noopener'];
        $rel = preg_split('/\s+/', trim($attr['rel'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($this->unsponsor) {
            $rel = array_filter($rel, fn (string $value): bool => strcasecmp($value, 'sponsored') !== 0);
        }
        $attr['rel'] = implode(' ', array_values(array_unique([...$forced, ...$rel])));

        return $attr;
    }
}
