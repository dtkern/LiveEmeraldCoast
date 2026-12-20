<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The form a site path is compared in: lowercase, one leading slash, no
 * trailing slash (except `/`), no query or fragment.
 */
final class SitePath
{
    public static function normalize(string $path): string
    {
        $path = (string) parse_url(trim($path), PHP_URL_PATH);
        $path = '/'.trim(strtolower(rawurldecode($path)), '/');

        return (string) preg_replace('#/{2,}#', '/', $path);
    }

    /**
     * The site path of a target: itself when it is a path, the path of an
     * absolute URL on APP_URL's host, otherwise null (another site).
     */
    public static function ofTarget(string $target): ?string
    {
        $target = trim($target);

        if (str_starts_with($target, '/') && ! str_starts_with($target, '//')) {
            return self::normalize($target);
        }

        $host = parse_url($target, PHP_URL_HOST);
        $siteHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (is_string($host) && is_string($siteHost) && strtolower(preg_replace('/^www\./i', '', $host) ?? $host) === strtolower($siteHost)) {
            return self::normalize((string) parse_url($target, PHP_URL_PATH));
        }

        return null;
    }
}
