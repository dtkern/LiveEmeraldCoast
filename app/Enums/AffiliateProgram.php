<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The booking partners whose links the owner pastes on the Settings page.
 * Each is off until its link pattern is filled and it is switched on.
 */
enum AffiliateProgram: string
{
    case Booking = 'booking';
    case Expedia = 'expedia';
    case GetYourGuide = 'getyourguide';

    public function label(): string
    {
        return match ($this) {
            self::Booking => 'Booking.com',
            self::Expedia => 'Expedia',
            self::GetYourGuide => 'GetYourGuide',
        };
    }

    /** The settings group: `{key}.pattern` and `{key}.on`. */
    public function settingKey(): string
    {
        return "affiliates.{$this->value}";
    }

    /**
     * The hosts a pattern may point at: the program's own site and the
     * link hosts of its affiliate network.
     *
     * @return list<string>
     */
    public function allowedHosts(): array
    {
        return match ($this) {
            self::Booking => ['booking.com', 'www.booking.com', 'www.anrdoezrs.net', 'www.dpbolvw.net', 'www.jdoqocy.com', 'www.kqzyfj.com', 'www.tkqlhce.com'],
            self::Expedia => ['expedia.com', 'www.expedia.com', 'prf.hn'],
            self::GetYourGuide => ['getyourguide.com', 'www.getyourguide.com'],
        };
    }
}
