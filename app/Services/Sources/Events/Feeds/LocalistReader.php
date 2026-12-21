<?php

declare(strict_types=1);

namespace App\Services\Sources\Events\Feeds;

use App\Contracts\EventFeedReader;
use App\Data\EventData;
use App\Data\FeedConfig;
use App\Data\FeedRead;
use App\Exceptions\SourceException;
use App\Support\EventTimes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * A Localist calendar's API (`/api/2/events`): one EventData per event
 * instance over the horizon, keeping only the audiences and event types the
 * feed asks for.
 */
final readonly class LocalistReader implements EventFeedReader
{
    public function __construct(private FeedFetcher $fetcher) {}

    public function read(FeedConfig $feed): FeedRead
    {
        $events = [];

        for ($page = 1; $page <= $feed->pageLimit; $page++) {
            if ($page > 1) {
                Sleep::for($feed->pageDelayMs)->milliseconds();
            }

            $body = $this->fetcher->get($feed->source, $feed->url, [
                'days' => (string) (int) config('lec.events.horizon_days'),
                'pp' => '100',
                'page' => (string) $page,
            ], 'application/json');
            $json = json_decode($body, true);

            if (! is_array($json) || ! is_array($json['events'] ?? null)) {
                throw SourceException::badResponse($feed->source, 'not a valid JSON answer');
            }

            array_push($events, ...self::parseLocalist($json, $feed));

            if ($page >= (int) data_get($json, 'page.total', 1)) {
                break;
            }
        }

        return new FeedRead($events);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<EventData>
     */
    public static function parseLocalist(array $body, FeedConfig $feed): array
    {
        $events = [];

        foreach ((array) $body['events'] as $wrapper) {
            $event = is_array($wrapper) ? ($wrapper['event'] ?? null) : null;

            if (! is_array($event) || ! self::wanted($event, $feed)) {
                continue;
            }

            foreach ((array) ($event['event_instances'] ?? []) as $instance) {
                $data = self::instance($event, is_array($instance) ? (array) ($instance['event_instance'] ?? []) : []);

                if ($data !== null) {
                    $events[] = $data;
                }
            }
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private static function wanted(array $event, FeedConfig $feed): bool
    {
        $names = fn (string $filter): array => array_values(array_filter(array_map(
            fn (mixed $item): ?string => is_array($item) && is_string($item['name'] ?? null) ? $item['name'] : null,
            (array) data_get($event, "filters.{$filter}", []),
        )));

        return ($feed->includeAudiences === [] || array_intersect($names('event_audience'), $feed->includeAudiences) !== [])
            && ($feed->includeTypes === [] || array_intersect($names('event_types'), $feed->includeTypes) !== []);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<mixed>  $instance
     */
    private static function instance(array $event, array $instance): ?EventData
    {
        $id = $instance['id'] ?? null;
        $title = self::string($event['title'] ?? null);

        if ((! is_int($id) && ! is_string($id)) || $title === null || ! is_string($instance['start'] ?? null)) {
            return null;
        }

        $isAllDay = ($instance['all_day'] ?? false) === true;

        try {
            $start = CarbonImmutable::parse($instance['start']);
            $end = is_string($instance['end'] ?? null) ? CarbonImmutable::parse($instance['end']) : null;
        } catch (Throwable) {
            return null;
        }

        if ($isAllDay) {
            $start = self::localMidnight($start);
            $end = $end === null ? null : self::localMidnight($end);
        }

        return new EventData(
            externalId: (string) $id,
            title: $title,
            description: self::string($event['description_text'] ?? null),
            startsAt: $start->utc(),
            endsAt: $end?->utc(),
            isAllDay: $isAllDay,
            venueName: self::string($event['location_name'] ?? null),
            address: self::string($event['address'] ?? null),
            city: self::string(data_get($event, 'geo.city')),
            latitude: is_numeric(data_get($event, 'geo.latitude')) ? (float) data_get($event, 'geo.latitude') : null,
            longitude: is_numeric(data_get($event, 'geo.longitude')) ? (float) data_get($event, 'geo.longitude') : null,
            url: self::string($event['localist_url'] ?? null),
            imageUrl: self::string($event['photo_url'] ?? null),
            priceText: self::string($event['ticket_cost'] ?? null),
        );
    }

    private static function localMidnight(CarbonImmutable $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time->setTimezone(EventTimes::zone())->format('Y-m-d'), EventTimes::zone())->startOfDay();
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
