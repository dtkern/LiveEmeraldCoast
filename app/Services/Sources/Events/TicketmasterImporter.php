<?php

declare(strict_types=1);

namespace App\Services\Sources\Events;

use App\Contracts\Importer;
use App\Data\EventData;
use App\Data\ImportResult;
use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Services\Events\EventSync;
use App\Support\EventTimes;
use Carbon\CarbonImmutable;

/**
 * The coast's Ticketmaster events, from now to the import horizon. Event
 * content may be stored only "for reasonable periods": an event is kept
 * until it ends and refreshed twice a day; its picture is linked, never
 * copied.
 */
final readonly class TicketmasterImporter implements Importer
{
    public function __construct(
        private TicketmasterClient $client,
        private EventSync $sync,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::Ticketmaster;
    }

    public function import(): ImportResult
    {
        $from = CarbonImmutable::now();
        $to = $from->addDays((int) config('lec.events.horizon_days'));
        $events = [];
        $warnings = [];

        foreach ($this->client->events($from, $to) as $event) {
            $data = self::map($event);

            if ($data === null) {
                $warnings[] = sprintf('Skipped %s: no date yet.', is_string($event['name'] ?? null) ? $event['name'] : 'an event');

                continue;
            }

            $events[] = $data;
        }

        return $this->sync->sync(ImportSource::Ticketmaster, $events, warnings: $warnings);
    }

    /**
     * One Discovery API event, or null when it has no date yet.
     *
     * @param  array<string, mixed>  $event
     */
    public static function map(array $event): ?EventData
    {
        $id = $event['id'] ?? null;
        $name = $event['name'] ?? null;

        if (! is_string($id) || ! is_string($name)) {
            return null;
        }

        $start = (array) data_get($event, 'dates.start', []);
        $startDateTime = $start['dateTime'] ?? null;
        $startDate = $start['localDate'] ?? null;
        $isTimed = is_string($startDateTime) && ($start['timeTBA'] ?? false) !== true && ($start['noSpecificTime'] ?? false) !== true;

        if ($isTimed) {
            $startsAt = CarbonImmutable::parse($startDateTime)->utc();
        } elseif (is_string($startDate)) {
            $startsAt = self::localMidnight($startDate);
        } else {
            return null;
        }

        /** @var array<string, mixed> $venue */
        $venue = (array) data_get($event, '_embedded.venues.0', []);

        return new EventData(
            externalId: $id,
            title: $name,
            description: self::string($event['info'] ?? null) ?? self::string($event['pleaseNote'] ?? null),
            startsAt: $startsAt,
            endsAt: self::end((array) data_get($event, 'dates.end', []), $isTimed),
            isAllDay: ! $isTimed,
            timeTba: ($start['timeTBA'] ?? false) === true,
            status: match (data_get($event, 'dates.status.code')) {
                'canceled', 'cancelled' => EventStatus::Canceled,
                'postponed' => EventStatus::Postponed,
                default => EventStatus::Scheduled,
            },
            venueName: self::string($venue['name'] ?? null),
            address: self::string(data_get($venue, 'address.line1')),
            city: self::string(data_get($venue, 'city.name')),
            latitude: self::coordinate(data_get($venue, 'location.latitude')),
            longitude: self::coordinate(data_get($venue, 'location.longitude')),
            url: self::string($event['url'] ?? null),
            imageUrl: self::image((array) ($event['images'] ?? [])),
            priceText: self::price((array) data_get($event, 'priceRanges.0', [])),
            categories: self::categories((array) ($event['classifications'] ?? [])),
        );
    }

    /**
     * @param  array<string, mixed>  $end
     */
    private static function end(array $end, bool $isTimed): ?CarbonImmutable
    {
        $dateTime = $end['dateTime'] ?? null;

        if ($isTimed && is_string($dateTime)) {
            return CarbonImmutable::parse($dateTime)->utc();
        }

        $date = $end['localDate'] ?? null;

        return is_string($date) ? self::localMidnight($date) : null;
    }

    private static function localMidnight(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, EventTimes::zone())->startOfDay()->utc();
    }

    /**
     * The widest landscape (16:9, at least 640 wide) that is not a
     * placeholder, else the widest.
     *
     * @param  array<mixed>  $images
     */
    private static function image(array $images): ?string
    {
        $images = array_values(array_filter($images, fn (mixed $image): bool => is_array($image) && is_string($image['url'] ?? null)));
        usort($images, fn (array $a, array $b): int => (int) ($b['width'] ?? 0) <=> (int) ($a['width'] ?? 0));

        foreach ($images as $image) {
            if (($image['ratio'] ?? null) === '16_9' && (int) ($image['width'] ?? 0) >= 640 && ($image['fallback'] ?? false) === false) {
                return $image['url'];
            }
        }

        return $images[0]['url'] ?? null;
    }

    /**
     * "$45–$125", or "$45" when both ends are the same; dollars only.
     *
     * @param  array<string, mixed>  $range
     */
    private static function price(array $range): ?string
    {
        if (($range['currency'] ?? null) !== 'USD' || ! is_numeric($range['min'] ?? null)) {
            return null;
        }

        $min = (int) round((float) $range['min']);
        $max = is_numeric($range['max'] ?? null) ? (int) round((float) $range['max']) : $min;

        return $min === $max ? "\${$min}" : "\${$min}–\${$max}";
    }

    /**
     * @param  array<mixed>  $classifications
     * @return list<string>
     */
    private static function categories(array $classifications): array
    {
        $names = [];

        foreach ($classifications as $classification) {
            foreach (['segment', 'genre'] as $level) {
                $name = data_get($classification, "{$level}.name");

                if (is_string($name) && $name !== 'Undefined') {
                    $names[] = $name;
                }
            }
        }

        return array_values(array_unique($names));
    }

    private static function coordinate(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
