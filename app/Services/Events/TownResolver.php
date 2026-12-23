<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Data\EventData;
use App\Models\Town;
use App\Repositories\TownRepository;
use App\Support\Distance;
use Illuminate\Database\Eloquent\Collection;

/**
 * The town an imported event belongs to (spec 6.1: every event has a
 * town). In order: a town named in the venue (longest names first, so
 * "Panama City Beach" beats "Panama City"), the city, a town named in the
 * address, the nearest town within `town_max_miles`, the feed's default
 * town. Only visible towns count; none found means the event is not on the
 * coast.
 */
final class TownResolver
{
    /** @var Collection<int, Town>|null */
    private ?Collection $towns = null;

    public function __construct(private readonly TownRepository $repository) {}

    public function resolve(EventData $event, ?string $defaultTownSlug): ?Town
    {
        $towns = $this->towns();

        return $this->named($event->venueName, $towns)
            ?? $this->city($event->city, $towns)
            ?? $this->named($event->address, $towns)
            ?? $this->nearby($event)
            ?? ($defaultTownSlug !== null ? $towns->firstWhere('slug', $defaultTownSlug) : null);
    }

    /**
     * @return Collection<int, Town> longest names first
     */
    private function towns(): Collection
    {
        return $this->towns ??= $this->repository->allVisible()
            ->sortByDesc(fn (Town $town): int => mb_strlen($town->name))
            ->values();
    }

    /**
     * @param  Collection<int, Town>  $towns
     */
    private function named(?string $text, Collection $towns): ?Town
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        return $towns->first(fn (Town $town): bool => preg_match('/\b'.preg_quote($town->name, '/').'\b/iu', $text) === 1);
    }

    /**
     * @param  Collection<int, Town>  $towns
     */
    private function city(?string $city, Collection $towns): ?Town
    {
        if ($city === null) {
            return null;
        }

        $city = mb_strtolower(trim($city));

        return $towns->first(fn (Town $town): bool => mb_strtolower($town->name) === $city);
    }

    private function nearby(EventData $event): ?Town
    {
        if ($event->latitude === null || $event->longitude === null) {
            return null;
        }

        $town = $this->repository->nearest($event->latitude, $event->longitude);

        if ($town === null) {
            return null;
        }

        $miles = Distance::miles($event->latitude, $event->longitude, (float) $town->latitude, (float) $town->longitude);

        return $miles <= (float) config('lec.events.town_max_miles') ? $town : null;
    }
}
