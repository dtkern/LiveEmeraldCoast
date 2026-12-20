<?php

declare(strict_types=1);

namespace App\Services\Location;

use App\Models\Town;
use App\Repositories\TownRepository;
use App\Services\Settings\Settings;

/**
 * The town the visitor is looking at: the visible town named by the
 * `lec_town` cookie, else the `site.default_town_slug` setting, else the
 * first visible town by name; null only when no town is visible. Resolved
 * once per request (scoped).
 */
final class CurrentTown
{
    public const string COOKIE = 'lec_town';

    public const int COOKIE_DAYS = 365;

    private bool $resolved = false;

    private ?Town $town = null;

    public function __construct(
        private readonly TownRepository $towns,
        private readonly Settings $settings,
    ) {}

    public function town(): ?Town
    {
        if ($this->resolved) {
            return $this->town;
        }

        $this->resolved = true;

        return $this->town = $this->fromCookie()
            ?? $this->towns->findVisibleBySlug((string) $this->settings->get('site.default_town_slug'))
            ?? $this->towns->firstVisible();
    }

    private function fromCookie(): ?Town
    {
        $slug = request()->cookie(self::COOKIE);

        return is_string($slug) && $slug !== '' ? $this->towns->findVisibleBySlug($slug) : null;
    }
}
