<?php

declare(strict_types=1);

use App\Support\VisitorKey;

it('keeps an IPv4 address and folds an IPv6 address to its /64 network', function (?string $ip, string $key): void {
    expect(VisitorKey::of($ip))->toBe($key);
})->with([
    'IPv4' => ['203.0.113.7', '203.0.113.7'],
    'IPv6' => ['2001:db8:1:2:abcd::5', '2001:db8:1:2::/64'],
    'IPv6 neighbour' => ['2001:db8:1:2::ffff', '2001:db8:1:2::/64'],
    'none' => [null, ''],
    'not an address' => ['unknown', 'unknown'],
]);
