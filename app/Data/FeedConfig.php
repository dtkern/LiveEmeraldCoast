<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ImportSource;
use InvalidArgumentException;

/**
 * Where and how one calendar feed is read (config/lec/event_feeds.php).
 */
final readonly class FeedConfig
{
    /**
     * @param  string  $format  ical, tribe, localist or rss
     * @param  string|null  $wallClockZone  read times as wall-clock times here, ignoring the feed's own zone label
     * @param  list<string>  $excludeCategories  events in one of these categories are left out
     * @param  list<string>  $includeAudiences  when set, an event needs one of these audiences
     * @param  list<string>  $includeTypes  when set, an event needs one of these types
     * @param  bool  $requireCategory  events with no category at all are left out
     * @param  bool  $ignoreCity  the feed's city is a postal city, not the town: events are placed by venue, address, coordinates and the default town
     */
    public function __construct(
        public ImportSource $source,
        public string $url,
        public string $format,
        public ?string $defaultTown,
        public ?string $wallClockZone,
        public array $excludeCategories,
        public array $includeAudiences,
        public array $includeTypes,
        public int $pageLimit = 20,
        public int $pageDelayMs = 1000,
        public bool $requireCategory = false,
        public bool $ignoreCity = false,
    ) {}

    public static function for(ImportSource $source): self
    {
        $feed = config("lec.event_feeds.{$source->value}");

        if (! is_array($feed)) {
            throw new InvalidArgumentException("{$source->value} is not a calendar feed.");
        }

        return new self(
            source: $source,
            url: (string) $feed['url'],
            format: (string) $feed['format'],
            defaultTown: isset($feed['default_town']) ? (string) $feed['default_town'] : null,
            wallClockZone: isset($feed['wall_clock_zone']) ? (string) $feed['wall_clock_zone'] : null,
            excludeCategories: array_values(array_map('strval', (array) ($feed['exclude_categories'] ?? []))),
            includeAudiences: array_values(array_map('strval', (array) ($feed['include_audiences'] ?? []))),
            includeTypes: array_values(array_map('strval', (array) ($feed['include_types'] ?? []))),
            pageLimit: (int) ($feed['page_limit'] ?? 20),
            pageDelayMs: (int) ($feed['page_delay_ms'] ?? 1000),
            requireCategory: (bool) ($feed['require_category'] ?? false),
            ignoreCity: (bool) ($feed['ignore_city'] ?? false),
        );
    }
}
