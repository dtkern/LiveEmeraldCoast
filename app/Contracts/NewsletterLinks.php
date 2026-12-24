<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * The links one rendering of an issue uses: tracked for a subscriber's
 * email (clicks, opens, their own unsubscribe), direct for the owner's
 * preview and test sends.
 */
interface NewsletterLinks
{
    /**
     * The link to put in the email for a target; `$key` names it in the
     * numbers (`event:12`, `ad:3`, `see-all`, …).
     */
    public function to(string $url, string $key, ?int $houseAdId = null): string;

    /**
     * The open-counting image's URL, or null for none.
     */
    public function openPixel(): ?string;

    public function unsubscribe(): string;

    public function changeAreas(): string;
}
