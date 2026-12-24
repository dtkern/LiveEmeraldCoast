<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A place on the site or in the newsletter where a sponsored card shows. Unsold slots rotate the
 * owner's own ads (HouseAd).
 */
enum AdSlot: string
{
    case HomeFeature = 'home_feature';
    case AreaSponsor = 'area_sponsor';
    case CategorySponsor = 'category_sponsor';
    case ConditionsSponsor = 'conditions_sponsor';
    case NewsletterHome = 'newsletter_home';
    case NewsletterExtra = 'newsletter_extra';

    public function label(): string
    {
        return match ($this) {
            self::HomeFeature => 'Home page feature',
            self::AreaSponsor => 'Area page sponsor',
            self::CategorySponsor => 'Category sponsor',
            self::ConditionsSponsor => 'Beach conditions sponsor',
            self::NewsletterHome => 'Newsletter home-area sponsor',
            self::NewsletterExtra => 'Newsletter extra-area sponsor',
        };
    }

    /**
     * @return array<string, string> value => label, in case order
     */
    public static function options(): array
    {
        return array_column(array_map(fn (self $slot): array => [$slot->value, $slot->label()], self::cases()), 1, 0);
    }
}
