<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use Carbon\CarbonImmutable;

/**
 * A tide station's high and low tides for the next three days.
 */
final readonly class TidePredictions
{
    /**
     * @param  list<TideEvent>  $events
     */
    public function __construct(
        public string $station,
        public string $stationName,
        public array $events,
    ) {}

    /**
     * The next tides after now, soonest first.
     *
     * @return list<TideEvent>
     */
    public function upcoming(CarbonImmutable $now, int $limit = 4): array
    {
        $next = array_values(array_filter($this->events, fn (TideEvent $event): bool => $event->at->gt($now)));
        usort($next, fn (TideEvent $a, TideEvent $b): int => $a->at <=> $b->at);

        return array_slice($next, 0, $limit);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'station' => $this->station,
            'station_name' => $this->stationName,
            'events' => array_map(fn (TideEvent $event): array => $event->toArray(), $this->events),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $events = is_array($data['events'] ?? null) ? $data['events'] : [];

        return new self(
            station: (string) ($data['station'] ?? ''),
            stationName: (string) ($data['station_name'] ?? ''),
            events: array_values(array_map(fn (array $event): TideEvent => TideEvent::fromArray($event), $events)),
        );
    }
}
