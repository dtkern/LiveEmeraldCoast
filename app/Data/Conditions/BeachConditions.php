<?php

declare(strict_types=1);

namespace App\Data\Conditions;

use App\Models\Beach;
use App\Models\WaterQualitySite;
use Carbon\CarbonImmutable;

/**
 * Everything known about a beach right now, stale readings already left
 * out. The flag information is always there.
 */
final readonly class BeachConditions
{
    /**
     * @param  list<WeatherAlert>  $alerts
     * @param  list<TideEvent>  $nextTides
     */
    public function __construct(
        public Beach $beach,
        public ?WeatherReading $weather,
        public array $alerts,
        public ?SurfZoneDay $today,
        public ?SurfZoneDay $tomorrow,
        public ?TidePredictions $tides,
        public array $nextTides,
        public ?WaterTemperature $water,
        public ?UvForecast $uv,
        public ?RedTideSummary $redTide,
        public ?WaterQualitySite $waterQualitySite,
        public ?FlagInfo $flags,
        public ?CarbonImmutable $updatedAt,
    ) {}

    /**
     * Nothing to show but the flag information.
     */
    public function isEmpty(): bool
    {
        return $this->weather === null && $this->alerts === [] && $this->today === null && $this->tomorrow === null
            && $this->nextTides === [] && $this->water === null && $this->uv === null && $this->redTide === null
            && $this->waterQualitySite === null;
    }
}
