<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a conditions reading holds. Each kind is keyed by its own station:
 * an NWS gridpoint, a forecast zone, a NOAA station or a ZIP code.
 */
enum ConditionsKind: string
{
    case Weather = 'weather';
    case Alerts = 'alerts';
    case SurfZone = 'surf_zone';
    case Tides = 'tides';
    case WaterTemp = 'water_temp';
    case Uv = 'uv';
}
