<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What a calendar feed reader got: the events, and what it noticed.
 */
final readonly class FeedRead
{
    /**
     * @param  list<EventData>  $events
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $events,
        public array $warnings = [],
    ) {}
}
