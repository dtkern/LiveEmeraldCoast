<?php

declare(strict_types=1);

namespace App\Services\Activities;

use App\Enums\ActivityCategory;

/**
 * An activity's category from its title: the first rule with a keyword in
 * the title, as a whole word and in any case, else "Tours".
 */
final class ActivityCategorizer
{
    /** @var array<string, list<string>> category value => keywords, in order */
    private const array RULES = [
        'fishing' => ['fishing', 'charter'],
        'dolphins' => ['dolphin'],
        'snorkeling' => ['snorkel', 'snorkeling', 'scuba', 'dive'],
        'paddling' => ['kayak', 'paddleboard', 'paddle'],
        'water_sports' => ['parasail', 'parasailing', 'jet ski', 'waverunner', 'banana boat', 'tube', 'tubing'],
        'cruises' => ['cruise', 'boat', 'sail', 'sailing', 'pontoon', 'crab island'],
        'food_drink' => ['food', 'wine', 'brewery', 'beer', 'tasting', 'cooking'],
        'outdoors' => ['bike', 'segway', 'hike', 'nature', 'eco', 'horseback'],
    ];

    public static function for(string $title): ActivityCategory
    {
        foreach (self::RULES as $category => $keywords) {
            $words = implode('|', array_map(fn (string $keyword): string => str_replace(' ', '[\s-]+', preg_quote($keyword, '/')), $keywords));

            if (preg_match("/\\b(?:{$words})\\b/iu", $title) === 1) {
                return ActivityCategory::from($category);
            }
        }

        return ActivityCategory::Tours;
    }
}
