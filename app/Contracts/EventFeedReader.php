<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\FeedConfig;
use App\Data\FeedRead;
use App\Exceptions\SourceException;

/**
 * Reads one format of public calendar feed (iCal, The Events Calendar,
 * Localist, RSS) into EventData.
 */
interface EventFeedReader
{
    /**
     * @throws SourceException when the feed cannot be fetched or parsed
     */
    public function read(FeedConfig $feed): FeedRead;
}
