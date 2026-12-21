<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Event;

/**
 * Who put an event on the site: an import, a member, or the owner.
 */
enum EventOrigin: string
{
    case Owner = 'owner';
    case Member = 'member';
    case Imported = 'imported';

    /**
     * An import source makes it imported, else a submitter makes it a
     * member's, else it is the owner's.
     */
    public static function of(Event $event): self
    {
        if ($event->import_source !== null) {
            return self::Imported;
        }

        return $event->submitted_by_id !== null ? self::Member : self::Owner;
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Added by you',
            self::Member => 'Member',
            self::Imported => 'Imported',
        };
    }
}
