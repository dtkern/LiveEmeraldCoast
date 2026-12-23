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
use SimpleXMLElement;
use Throwable;

/**
 * An RSS event feed whose items carry the event's date as `pubDate`: one
 * all-day event per item on that coast date. Its pictures are 150 px
 * thumbnails, so none is taken.
 */
final readonly class RssReader implements EventFeedReader
{
    public function __construct(private FeedFetcher $fetcher) {}

    public function read(FeedConfig $feed): FeedRead
    {
        return self::parseRss($this->fetcher->get($feed->source, $feed->url, accept: 'application/rss+xml, application/xml, */*'), $feed);
    }

    /**
     * @throws SourceException
     */
    public static function parseRss(string $body, FeedConfig $feed): FeedRead
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, options: LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $xml instanceof SimpleXMLElement || ! isset($xml->channel)) {
            throw SourceException::badResponse($feed->source, 'not a valid RSS answer');
        }

        $events = [];

        foreach ($xml->channel->item as $item) {
            $event = self::item($item);

            if ($event !== null) {
                $events[] = $event;
            }
        }

        return new FeedRead($events);
    }

    private static function item(SimpleXMLElement $item): ?EventData
    {
        $guid = trim((string) $item->guid);
        $title = trim((string) $item->title);

        if ($guid === '' || $title === '') {
            return null;
        }

        try {
            $date = CarbonImmutable::parse(trim((string) $item->pubDate))->setTimezone(EventTimes::zone());
        } catch (Throwable) {
            return null;
        }

        $categories = [];

        foreach ($item->category as $category) {
            $name = trim(html_entity_decode((string) $category, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($name !== '') {
                $categories[] = $name;
            }
        }

        $link = trim((string) $item->link);
        $description = trim((string) $item->description);

        return new EventData(
            externalId: $guid,
            title: $title,
            description: $description === '' ? null : $description,
            startsAt: CarbonImmutable::parse($date->format('Y-m-d'), EventTimes::zone())->startOfDay()->utc(),
            endsAt: null,
            isAllDay: true,
            url: $link === '' ? null : $link,
            categories: $categories,
        );
    }
}
