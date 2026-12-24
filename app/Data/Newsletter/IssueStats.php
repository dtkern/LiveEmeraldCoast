<?php

declare(strict_types=1);

namespace App\Data\Newsletter;

/**
 * An issue's numbers: deliveries counted once each (opened and clicked are
 * unique per delivery), plus the most clicked links.
 */
final readonly class IssueStats
{
    /**
     * @param  list<array{key: string, url: string, clicks: int}>  $topLinks  at most 10, most clicked first
     */
    public function __construct(
        public int $sent,
        public int $delivered,
        public int $opened,
        public int $clicked,
        public int $unsubscribed,
        public int $bounced,
        public int $complained,
        public array $topLinks,
    ) {}
}
