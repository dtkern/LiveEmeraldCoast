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
 * The REST API of WordPress' "The Events Calendar" plugin
 * (`/wp-json/tribe/events/v1/events`): published events from today to the
 * horizon, 50 a page, following `next_rest_url`. Events hidden from
 * listings, in an excluded category or (when the feed asks) in no category
 * at all are left out.
 */
final readonly class TribeReader implements EventFeedReader
{
    public function __construct(private FeedFetcher $fetcher) {}

    public function read(FeedConfig $feed): FeedRead
    {
        $zone = EventTimes::zone();
        $query = [
            'start_date' => CarbonImmutable::now($zone)->startOfDay()->format('Y-m-d H:i:s'),
            'end_date' => CarbonImmutable::now($zone)->addDays((int) config('lec.events.horizon_days'))->endOfDay()->format('Y-m-d H:i:s'),
            'per_page' => '50',
            'status' => 'publish',
        ];

        $events = [];
        $url = $feed->url;

        for ($page = 1; $page <= $feed->pageLimit; $page++) {
            if ($page > 1) {
                Sleep::for($feed->pageDelayMs)->milliseconds();
            }

            $body = self::decode($this->fetcher->get($feed->source, $url, $page === 1 ? $query : null, 'application/json'), $feed);
            array_push($events, ...self::parseTribe($body, $feed));

            $next = self::nextPage($body['next_rest_url'] ?? null, $feed->url);

            if ($next === null || ($body['events'] ?? []) === []) {
                break;
            }

            $url = $next;
        }

        return new FeedRead($events);
    }

    /**
     * The next page's address, resolved against the feed's, when it stays on
     * the feed's own host; null otherwise.
     */
    private static function nextPage(mixed $next, string $feedUrl): ?string
    {
        if (! is_string($next) || trim($next) === '') {
            return null;
        }

        $next = trim($next);
        $feedHost = (string) parse_url($feedUrl, PHP_URL_HOST);

        if (str_starts_with($next, '/') && ! str_starts_with($next, '//')) {
            $next = (string) parse_url($feedUrl, PHP_URL_SCHEME).'://'.$feedHost.$next;
        }

        $host = parse_url($next, PHP_URL_HOST);

        return is_string($host) && strcasecmp($host, $feedHost) === 0 && preg_match('#^https?://#i', $next) === 1 ? $next : null;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws SourceException
     */
    public static function decode(string $body, FeedConfig $feed): array
    {
        $json = json_decode($body, true);

        if (! is_array($json) || ! is_array($json['events'] ?? null)) {
            throw SourceException::badResponse($feed->source, 'not a valid JSON answer');
        }

        return $json;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<EventData>
     */
    public static function parseTribe(array $body, FeedConfig $feed): array
    {
        $excluded = array_map('mb_strtolower', $feed->excludeCategories);
        $events = [];

        foreach ((array) $body['events'] as $event) {
            if (! is_array($event) || ($event['hide_from_listings'] ?? false) === true) {
                continue;
            }

            $categories = array_values(array_filter(array_map(
                fn (mixed $category): ?string => is_array($category) && is_string($category['name'] ?? null) ? self::decoded($category['name']) : null,
                (array) ($event['categories'] ?? []),
            )));

            if (array_intersect(array_map('mb_strtolower', $categories), $excluded) !== [] || ($feed->requireCategory && $categories === [])) {
                continue;
            }

            $data = self::event($event, $categories, $feed);

            if ($data !== null) {
                $events[] = $data;
            }
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  list<string>  $categories
     */
    private static function event(array $event, array $categories, FeedConfig $feed): ?EventData
    {
        $id = $event['id'] ?? null;
        $title = is_string($event['title'] ?? null) ? self::decoded($event['title']) : null;

        if (! is_int($id) && ! is_string($id) || $title === null || $title === '') {
            return null;
        }

        $isAllDay = ($event['all_day'] ?? false) === true;
        $startsAt = self::time($event, 'start', $isAllDay, $feed);

        if ($startsAt === null) {
            return null;
        }

        $venue = is_array($event['venue'] ?? null) ? $event['venue'] : [];
        $image = is_array($event['image'] ?? null) ? ($event['image']['url'] ?? null) : null;

        return new EventData(
            externalId: (string) $id,
            title: $title,
            description: is_string($event['description'] ?? null) ? $event['description'] : null,
            startsAt: $startsAt,
            endsAt: self::time($event, 'end', $isAllDay, $feed),
            isAllDay: $isAllDay,
            venueName: self::string($venue['venue'] ?? null),
            address: self::string($venue['address'] ?? null),
            city: $feed->ignoreCity ? null : self::string($venue['city'] ?? null),
            latitude: is_numeric($venue['geo_lat'] ?? null) ? (float) $venue['geo_lat'] : null,
            longitude: is_numeric($venue['geo_lng'] ?? null) ? (float) $venue['geo_lng'] : null,
            url: self::string($event['url'] ?? null),
            imageUrl: self::string($image),
            priceText: self::string($event['cost'] ?? null),
            categories: $categories,
        );
    }

    /**
     * `{start|end}_date` as a wall-clock time in the feed's zone when it has
     * one, else `utc_{start|end}_date`; an all-day event's date at coast
     * midnight.
     *
     * @param  array<string, mixed>  $event
     */
    private static function time(array $event, string $which, bool $isAllDay, FeedConfig $feed): ?CarbonImmutable
    {
        $local = $event["{$which}_date"] ?? null;
        $utc = $event["utc_{$which}_date"] ?? null;

        try {
            if ($isAllDay && is_string($local)) {
                return CarbonImmutable::parse(substr($local, 0, 10), EventTimes::zone())->startOfDay()->utc();
            }

            if ($feed->wallClockZone !== null && is_string($local)) {
                return CarbonImmutable::parse($local, $feed->wallClockZone)->utc();
            }

            return is_string($utc) ? CarbonImmutable::parse($utc, 'UTC') : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function decoded(string $text): string
    {
        return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
