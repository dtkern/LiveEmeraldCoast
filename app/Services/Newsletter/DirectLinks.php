<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Contracts\NewsletterLinks;

/**
 * Untracked links, for the owner's preview and test sends: targets as they
 * are, no open image, and no subscriber of their own to unsubscribe.
 */
final readonly class DirectLinks implements NewsletterLinks
{
    public function to(string $url, string $key, ?int $houseAdId = null): string
    {
        return $url;
    }

    public function openPixel(): ?string
    {
        return null;
    }

    public function unsubscribe(): string
    {
        return '#';
    }

    public function changeAreas(): string
    {
        return '#';
    }
}
