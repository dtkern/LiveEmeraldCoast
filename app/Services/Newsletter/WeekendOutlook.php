<?php

declare(strict_types=1);

namespace App\Services\Newsletter;

use App\Data\Conditions\ForecastPeriod;
use App\Data\Conditions\SurfZoneForecast;
use App\Data\Conditions\WeatherReading;
use App\Data\Newsletter\OutlookDay;
use App\Enums\ConditionsKind;
use App\Models\Area;
use App\Models\Beach;
use App\Repositories\AreaRepository;
use App\Repositories\BeachRepository;
use App\Repositories\ConditionsReadingRepository;
use App\Services\Sources\Nws\NwsWeatherImporter;

/**
 * An area's beach and weather for the weekend (Friday to Sunday), read when
 * an issue is composed: the NWS forecast of the area's outlook beach (its
 * pick, else its first beach with weather data) and the rip current risk on
 * the days the surf zone forecast reaches (usually today and tomorrow only).
 */
final readonly class WeekendOutlook
{
    /** A weather reading older than this tells nothing about the weekend. */
    private const int FRESH_HOURS = 12;

    private const array DAYS = ['friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday'];

    public function __construct(
        private AreaRepository $areas,
        private BeachRepository $beaches,
        private ConditionsReadingRepository $readings,
    ) {}

    /**
     * @return list<OutlookDay> in day order; empty without a beach or a fresh forecast
     */
    public function forArea(Area $area, NewsletterWeek $week): array
    {
        $beach = $this->beach($area);
        $grid = $beach === null ? null : NwsWeatherImporter::gridpointKey($beach);
        $reading = $grid === null ? null : $this->readings->find(ConditionsKind::Weather, $grid);

        if ($beach === null || $reading === null || $reading->fetched_at->lt(now()->subHours(self::FRESH_HOURS))) {
            return [];
        }

        $periods = WeatherReading::fromArray($reading->payload)->periods;
        $surf = $this->surf($beach);
        $zone = (string) config('lec.display_timezone');
        $outlook = [];

        foreach (self::DAYS as $key => $label) {
            $date = $week->days()[$key][0]->setTimezone($zone);
            $period = self::daytime($periods, $date->toDateString(), $zone);

            if ($period === null) {
                continue;
            }

            $outlook[] = new OutlookDay($label, $period->temperatureF, $period->shortForecast, $surf?->forDate($date)?->rip);
        }

        return $outlook;
    }

    private function beach(Area $area): ?Beach
    {
        $picked = $area->newsletterBeach;

        if ($picked !== null && $picked->is_visible) {
            return $picked;
        }

        return $this->beaches->firstWithWeatherInTowns($this->areas->townIdsOf($area));
    }

    private function surf(Beach $beach): ?SurfZoneForecast
    {
        $reading = $beach->nws_zone === null ? null : $this->readings->find(ConditionsKind::SurfZone, $beach->nws_zone);

        return $reading === null ? null : SurfZoneForecast::fromArray($reading->payload);
    }

    /**
     * @param  list<ForecastPeriod>  $periods
     */
    private static function daytime(array $periods, string $date, string $zone): ?ForecastPeriod
    {
        foreach ($periods as $period) {
            if ($period->isDaytime && $period->startsAt->setTimezone($zone)->toDateString() === $date) {
                return $period;
            }
        }

        return null;
    }
}
