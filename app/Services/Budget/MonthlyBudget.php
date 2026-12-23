<?php

declare(strict_types=1);

namespace App\Services\Budget;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * A monthly allowance of paid calls, counted in the cache per calendar
 * month in the coast's time (kept 40 days): take() answers whether one
 * more call fits under the cap and counts it.
 */
final readonly class MonthlyBudget
{
    private const int LIFETIME_DAYS = 40;

    public function __construct(private Cache $cache) {}

    public function take(string $key, int $cap): bool
    {
        $counter = self::counter($key);

        if ($cap <= 0 || $this->used($key) >= $cap) {
            return false;
        }

        $this->cache->add($counter, 0, now()->addDays(self::LIFETIME_DAYS));

        return (int) $this->cache->increment($counter) <= $cap;
    }

    /** The calls counted this month. */
    public function used(string $key): int
    {
        $used = $this->cache->get(self::counter($key), 0);

        return is_numeric($used) ? (int) $used : 0;
    }

    private static function counter(string $key): string
    {
        return "budget:{$key}:".now()->setTimezone((string) config('lec.display_timezone'))->format('Y-m');
    }
}
