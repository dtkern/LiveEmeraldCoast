<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ActivityCategory;

/**
 * The category pages a category sponsor ad can be shown on: Eat, Stay,
 * every Things to do chip ("do"), and each activity category's chip.
 */
final class AdCategories
{
    /**
     * @return array<string, string> key => label
     */
    public static function options(): array
    {
        $options = ['eat' => 'Eat', 'stay' => 'Stay', 'do' => 'Things to do'];

        foreach (ActivityCategory::cases() as $category) {
            $options[$category->value] = 'Things to do: '.$category->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::options());
    }
}
