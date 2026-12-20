<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The five Florida counties of the Emerald Coast, west of Bay to Escambia.
 */
enum County: string
{
    case Bay = 'bay';
    case Walton = 'walton';
    case Okaloosa = 'okaloosa';
    case SantaRosa = 'santa_rosa';
    case Escambia = 'escambia';

    public function label(): string
    {
        return match ($this) {
            self::Bay => 'Bay County',
            self::Walton => 'Walton County',
            self::Okaloosa => 'Okaloosa County',
            self::SantaRosa => 'Santa Rosa County',
            self::Escambia => 'Escambia County',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
