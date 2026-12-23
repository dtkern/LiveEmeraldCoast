<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Beach;
use App\Models\Town;
use Illuminate\Database\Eloquent\Model;

/**
 * What a member's photo shows: a town or a beach. The value is the morph
 * name of its model.
 */
enum PhotoSubject: string
{
    case Town = 'town';
    case Beach = 'beach';

    public function label(): string
    {
        return match ($this) {
            self::Town => 'Town',
            self::Beach => 'Beach',
        };
    }

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Town => Town::class,
            self::Beach => Beach::class,
        };
    }
}
