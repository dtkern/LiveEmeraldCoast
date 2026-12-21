<?php

declare(strict_types=1);

namespace App\Support;

use App\Repositories\EventRepository;
use App\Services\Content\SlugGenerator;
use Carbon\CarbonImmutable;

/**
 * An event's address: its title and its coast start date
 * (`sunset-concert-2027-01-15`), numbered when taken. Set once at creation
 * and never changed.
 */
final class EventSlug
{
    public const int MAX_LENGTH = 220;

    public static function for(string $title, CarbonImmutable $startsAt): string
    {
        $date = $startsAt->setTimezone((string) config('lec.display_timezone'))->format('Y-m-d');
        $events = app(EventRepository::class);

        return SlugGenerator::unique("{$title} {$date}", fn (string $slug): bool => $events->slugIsTaken($slug), self::MAX_LENGTH);
    }
}
