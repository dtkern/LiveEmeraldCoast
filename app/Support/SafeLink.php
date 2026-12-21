<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Links the owner types into button and card fields: only a site path, an
 * anchor, an http(s) address, mailto: or tel: is kept (an allow-list, so
 * `javascript:` and its disguises never reach a page). An outbound link
 * gets `noopener`, plus `nofollow sponsored` on sponsored content.
 */
final class SafeLink
{
    public const string PATTERN = '#^(/(?!/)|\#|https?://|mailto:|tel:)#i';

    public const string MESSAGE = 'Enter an address on this site starting with /, a full address starting with https://, or a mailto: or tel: link.';

    public static function href(mixed $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        return preg_match(self::PATTERN, $url) === 1 ? $url : null;
    }

    /**
     * An http(s) address with a host, or null: the only kind of link an
     * event (imported or a member's) may carry.
     */
    public static function web(mixed $url): ?string
    {
        $href = self::href($url);

        return $href !== null && preg_match('#^https?://[^\s/?\#.][^\s]*$#i', $href) === 1 ? $href : null;
    }

    public static function rel(?string $url, bool $sponsored): ?string
    {
        if ($url === null || preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $siteHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($host === $siteHost || $host === 'www.'.$siteHost) {
            return null;
        }

        return $sponsored ? 'noopener nofollow sponsored' : 'noopener';
    }
}
