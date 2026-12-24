<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

/**
 * One event of an issue, under the first day of the window it is on.
 * `withThumb` rows show a picture (or the date tile when `imageUrl` is null);
 * the others are one line.
 */
final readonly class EventRow
{
    public function __construct(
        public int $id,
        public string $title,
        public string $url,
        public string $day,
        public string $timeLabel,
        public string $townName,
        public ?string $imageUrl,
        public bool $withThumb,
        public string $tileWeekday,
        public string $tileDay,
    ) {}
}
