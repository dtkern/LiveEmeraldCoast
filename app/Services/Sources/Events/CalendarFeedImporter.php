<?php

declare(strict_types=1);

namespace App\Services\Sources\Events;

use App\Contracts\EventFeedReader;
use App\Contracts\Importer;
use App\Data\FeedConfig;
use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Services\Events\EventSync;

/**
 * One public calendar feed (config/lec/event_feeds.php) brought in through
 * EventSync, with the feed's default town.
 */
final readonly class CalendarFeedImporter implements Importer
{
    public function __construct(
        private ImportSource $source,
        private EventFeedReader $reader,
        private EventSync $sync,
    ) {}

    public function source(): ImportSource
    {
        return $this->source;
    }

    public function import(): ImportResult
    {
        $feed = FeedConfig::for($this->source);
        $read = $this->reader->read($feed);

        return $this->sync->sync($this->source, $read->events, $feed->defaultTown, $read->warnings);
    }
}
