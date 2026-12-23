<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A report waits for the owner, who keeps the place showing (dismissed) or
 * marks it closed (confirmed).
 */
enum PlaceReportStatus: string
{
    case Open = 'open';
    case Dismissed = 'dismissed';
    case Confirmed = 'confirmed';
}
