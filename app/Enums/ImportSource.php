<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * An outside data source the site imports on a schedule. Its label, credit,
 * schedule and staleness limit live in config/lec/sources.php.
 */
enum ImportSource: string
{
    case NwsWeather = 'nws_weather';
    case NwsAlerts = 'nws_alerts';
    case NwsSurfZone = 'nws_surf_zone';
    case NoaaTides = 'noaa_tides';
    case NoaaWaterTemp = 'noaa_water_temp';
    case EpaUv = 'epa_uv';
    case FwcRedTide = 'fwc_red_tide';
    case FdohSites = 'fdoh_sites';
    case FdepAccess = 'fdep_access';
    case WaltonAccess = 'walton_access';
    case Ticketmaster = 'ticketmaster';
    case EventsVisitPcb = 'events_visit_pcb';
    case EventsSeaside = 'events_seaside';
    case EventsMexicoBeach = 'events_mexico_beach';
    case EventsMattieKelly = 'events_mattie_kelly';
    case EventsPanamaCity = 'events_panama_city';
    case EventsUwf = 'events_uwf';
    case OsmPlaces = 'osm_places';
    case Viator = 'viator';
    case WikimediaPictures = 'wikimedia_pictures';

    public function label(): string
    {
        return (string) config("lec.sources.{$this->value}.label");
    }

    /**
     * Who to credit where its data is shown.
     */
    public function credit(): string
    {
        return (string) config("lec.sources.{$this->value}.credit");
    }

    /**
     * Cron expression, in the coast's time.
     */
    public function schedule(): string
    {
        return (string) config("lec.sources.{$this->value}.schedule");
    }

    public function staleAfterMinutes(): int
    {
        return (int) config("lec.sources.{$this->value}.stale_after_minutes");
    }

    public function isEnabled(): bool
    {
        return (bool) config("lec.sources.{$this->value}.enabled", true);
    }
}
