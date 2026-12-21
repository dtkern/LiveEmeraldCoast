<?php

declare(strict_types=1);

namespace App\Services\Sources\Events\Feeds;

use App\Contracts\EventFeedReader;
use App\Data\EventData;
use App\Data\FeedConfig;
use App\Data\FeedRead;
use App\Enums\EventStatus;
use App\Exceptions\SourceException;
use App\Support\EventTimes;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Throwable;

/**
 * An iCalendar (RFC 5545) feed: one EventData per VEVENT. Lines are
 * unfolded and text unescaped; a start is all-day (VALUE=DATE), UTC (a
 * trailing Z), in its TZID, or floating; a feed with a wall-clock zone has
 * its TZID labels ignored. A repeating event keeps its first date only.
 */
final readonly class IcalReader implements EventFeedReader
{
    public function __construct(private FeedFetcher $fetcher) {}

    public function read(FeedConfig $feed): FeedRead
    {
        return self::parseIcal($this->fetcher->get($feed->source, $feed->url, accept: 'text/calendar, */*'), $feed);
    }

    /**
     * @throws SourceException
     */
    public static function parseIcal(string $body, FeedConfig $feed): FeedRead
    {
        if (! str_contains($body, 'BEGIN:VCALENDAR')) {
            throw SourceException::badResponse($feed->source, 'not a valid iCal answer');
        }

        $lines = preg_split('/\r\n|\n|\r/', (string) preg_replace('/\r?\n[ \t]/', '', $body)) ?: [];
        $events = [];
        $warnings = [];
        $current = null;
        $depth = 0;

        foreach ($lines as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $current = [];
                $depth = 0;

                continue;
            }

            if ($current === null) {
                continue;
            }

            if (str_starts_with($line, 'BEGIN:')) {
                $depth++;
            } elseif (str_starts_with($line, 'END:') && $depth > 0) {
                $depth--;
            } elseif ($line === 'END:VEVENT') {
                $event = self::event($current, $feed, $warnings);

                if ($event !== null) {
                    $events[] = $event;
                }

                $current = null;
            } elseif ($depth === 0) {
                $property = self::property($line);

                $keep = $property !== null && ($property['name'] !== 'ATTACH' || str_starts_with(strtolower($property['params']['FMTTYPE'] ?? ''), 'image/'));

                if ($property !== null && $keep) {
                    $current[$property['name']] ??= $property;
                }
            }
        }

        return new FeedRead($events, $warnings);
    }

    /**
     * @param  array<string, array{name: string, params: array<string, string>, value: string}>  $props
     * @param  list<string>  $warnings
     */
    private static function event(array $props, FeedConfig $feed, array &$warnings): ?EventData
    {
        $uid = $props['UID']['value'] ?? null;
        $title = isset($props['SUMMARY']) ? trim(self::text($props['SUMMARY']['value'])) : null;
        $start = $props['DTSTART'] ?? null;

        if ($uid === null || $uid === '' || $title === null || $title === '' || $start === null) {
            return null;
        }

        $isAllDay = self::isDate($start);
        $startsAt = self::time($start, $feed);

        if ($startsAt === null) {
            return null;
        }

        $endsAt = isset($props['DTEND']) ? self::time($props['DTEND'], $feed) : null;

        if ($isAllDay) {
            $endsAt = $endsAt !== null && $endsAt->gt($startsAt) ? self::localMidnight($endsAt->setTimezone(EventTimes::zone())->subDay()) : $startsAt;
        }

        if (isset($props['RRULE'])) {
            $warnings[] = "{$title} repeats; only its first date is listed.";
        }

        $description = isset($props['DESCRIPTION']) ? self::text($props['DESCRIPTION']['value']) : null;
        [$venue, $address] = self::location(isset($props['LOCATION']) ? self::text($props['LOCATION']['value']) : null);
        $image = $props['ATTACH']['value'] ?? null;

        return new EventData(
            externalId: isset($props['RECURRENCE-ID']) ? "{$uid}@{$start['value']}" : $uid,
            title: $title,
            description: $description,
            startsAt: $startsAt,
            endsAt: $endsAt,
            isAllDay: $isAllDay,
            status: strtoupper($props['STATUS']['value'] ?? '') === 'CANCELLED' ? EventStatus::Canceled : EventStatus::Scheduled,
            venueName: $venue,
            address: $address,
            url: self::url($props['URL']['value'] ?? null, $description),
            imageUrl: $image,
            categories: isset($props['CATEGORIES'])
                ? array_values(array_filter(array_map('trim', explode(',', self::text($props['CATEGORIES']['value'])))))
                : [],
        );
    }

    /**
     * `NAME;PARAM=x;PARAM2=y:value`, the name and parameters uppercased.
     *
     * @return array{name: string, params: array<string, string>, value: string}|null
     */
    private static function property(string $line): ?array
    {
        if (preg_match('/^([A-Za-z0-9-]+)((?:;[^:;]+=(?:"[^"]*"|[^:;]*))*):(.*)$/s', $line, $match) !== 1) {
            return null;
        }

        $params = [];

        foreach (array_filter(explode(';', $match[2])) as $param) {
            [$key, $value] = array_pad(explode('=', $param, 2), 2, '');
            $params[strtoupper($key)] = trim($value, '"');
        }

        return ['name' => strtoupper($match[1]), 'params' => $params, 'value' => $match[3]];
    }

    /**
     * @param  array{name: string, params: array<string, string>, value: string}  $property
     */
    private static function isDate(array $property): bool
    {
        return strtoupper($property['params']['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $property['value']) === 1;
    }

    /**
     * The UTC instant of a DTSTART/DTEND; for a date, coast midnight.
     *
     * @param  array{name: string, params: array<string, string>, value: string}  $property
     */
    private static function time(array $property, FeedConfig $feed): ?CarbonImmutable
    {
        $value = trim($property['value']);

        try {
            if (self::isDate($property)) {
                return self::localMidnight(CarbonImmutable::createFromFormat('Ymd', substr($value, 0, 8), EventTimes::zone()) ?: null);
            }

            if (str_ends_with(strtoupper($value), 'Z')) {
                return CarbonImmutable::createFromFormat('Ymd\THis', substr($value, 0, 15), 'UTC') ?: null;
            }

            $zone = $feed->wallClockZone ?? self::zone($property['params']['TZID'] ?? null);

            return CarbonImmutable::createFromFormat('Ymd\THis', substr($value, 0, 15), $zone)?->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private static function zone(?string $tzid): string
    {
        if ($tzid !== null && in_array($tzid, DateTimeZone::listIdentifiers(), true)) {
            return $tzid;
        }

        return EventTimes::zone();
    }

    private static function localMidnight(?CarbonImmutable $date): ?CarbonImmutable
    {
        return $date === null ? null : CarbonImmutable::parse($date->format('Y-m-d'), EventTimes::zone())->startOfDay()->utc();
    }

    /**
     * Unescapes an iCal text value.
     */
    private static function text(string $value): string
    {
        return strtr($value, ['\\\\' => '\\', '\\,' => ',', '\\;' => ';', '\\n' => "\n", '\\N' => "\n"]);
    }

    /**
     * The venue (before the first " - " or ",") and the address (the rest).
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function location(?string $location): array
    {
        if ($location === null) {
            return [null, null];
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($location), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if ($text === '') {
            return [null, null];
        }

        $positions = array_filter([mb_strpos($text, ' - '), mb_strpos($text, ',')], fn (int|false $p): bool => $p !== false);

        if ($positions === []) {
            return [$text, null];
        }

        $at = min($positions);
        $separator = mb_substr($text, $at, 3) === ' - ' ? 3 : 1;
        $address = trim(mb_substr($text, $at + $separator));

        return [trim(mb_substr($text, 0, $at)), $address === '' ? null : $address];
    }

    private static function url(?string $url, ?string $description): ?string
    {
        if ($url !== null && preg_match('#^https?://#i', trim($url)) === 1) {
            return trim($url);
        }

        if ($description !== null && preg_match('#https?://[^\s<>"\']+#i', $description, $match) === 1) {
            return rtrim($match[0], '.,;)');
        }

        return null;
    }
}
