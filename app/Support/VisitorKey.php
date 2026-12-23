<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Who a visitor is, for counting their reports and limiting their posts:
 * an IPv4 address as it is, an IPv6 address by its /64 network (one
 * household or server gets a whole /64 and can pick any address in it).
 */
final class VisitorKey
{
    public static function of(?string $ip): string
    {
        $bytes = $ip === null ? false : @inet_pton($ip);

        if ($bytes === false) {
            return (string) $ip;
        }

        if (strlen($bytes) === 16) {
            return inet_ntop(substr($bytes, 0, 8).str_repeat("\0", 8)).'/64';
        }

        return (string) $ip;
    }
}
