<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Models\Event;
use App\Support\Distance;
use Illuminate\Support\Str;

/**
 * Whether two listings are the same event (spec 6.2: "The same event from
 * two sources is shown once"): the same coast date, the same place (town or
 * within a mile), titles of the same telling words, and, when both have a
 * time, starts at most an hour apart.
 */
final class EventMatcher
{
    public const float SAME_PLACE_MILES = 1.0;

    public const float MIN_SIMILARITY = 0.6;

    public const int MAX_START_GAP_MINUTES = 60;

    private const array STOPWORDS = [
        'the', 'a', 'an', 'and', 'at', 'of', 'in', 'on', 'with', 'for', 'by', 'to',
        'live', 'presents', 'featuring', 'feat', 'ft',
    ];

    /**
     * The telling words of a title: decoded, ASCII-folded, lowercased, split
     * on anything but letters and digits; without single characters, years
     * and stopwords; unique and sorted.
     *
     * @return list<string>
     */
    public static function tokens(string $title): array
    {
        $text = Str::lower(Str::ascii(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $words = preg_split('/[^a-z0-9]+/', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        $tokens = array_filter($words, fn (string $word): bool => strlen($word) > 1
            && preg_match('/^(19|20)\d{2}$/', $word) !== 1
            && ! in_array($word, self::STOPWORDS, true));

        $tokens = array_values(array_unique($tokens));
        sort($tokens);

        return $tokens;
    }

    public function isSameEvent(Event $a, Event $b): bool
    {
        return $this->sameDate($a, $b)
            && $this->samePlace($a, $b)
            && $this->sameTitle($a, $b)
            && $this->sameTime($a, $b);
    }

    /**
     * The coast date an event starts on, "2027-01-10".
     */
    public static function startDate(Event $event): string
    {
        return $event->starts_at->setTimezone((string) config('lec.display_timezone'))->format('Y-m-d');
    }

    private function sameDate(Event $a, Event $b): bool
    {
        return self::startDate($a) === self::startDate($b);
    }

    private function samePlace(Event $a, Event $b): bool
    {
        if ($a->town_id === $b->town_id) {
            return true;
        }

        return Distance::miles((float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude) <= self::SAME_PLACE_MILES;
    }

    private function sameTitle(Event $a, Event $b): bool
    {
        $tokensA = self::tokens($a->title);
        $tokensB = self::tokens($b->title);

        if ($tokensA === $tokensB) {
            return $tokensA !== [];
        }

        $shared = count(array_intersect($tokensA, $tokensB));
        $all = count(array_unique([...$tokensA, ...$tokensB]));

        if ($all > 0 && $shared / $all >= self::MIN_SIMILARITY) {
            return true;
        }

        $smaller = count($tokensA) <= count($tokensB) ? $tokensA : $tokensB;

        return count($smaller) >= 2 && $shared === count($smaller);
    }

    private function sameTime(Event $a, Event $b): bool
    {
        if ($a->is_all_day || $b->is_all_day) {
            return true;
        }

        return abs($a->starts_at->getTimestamp() - $b->starts_at->getTimestamp()) <= self::MAX_START_GAP_MINUTES * 60;
    }
}
