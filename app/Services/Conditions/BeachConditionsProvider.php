<?php

declare(strict_types=1);

namespace App\Services\Conditions;

use App\Contracts\ConditionsProvider;
use App\Data\Conditions\BeachConditions;
use App\Data\ConditionsItem;
use App\Data\ConditionsSnapshot;
use App\Enums\ImportSource;
use App\Enums\RedTideLevel;
use App\Models\Beach;
use App\Models\Town;
use App\Repositories\BeachRepository;
use Carbon\CarbonImmutable;

/**
 * The conditions strip: a beach's readings as up to six short items, most
 * urgent first. A town shows its nearest visible beach within 25 miles.
 */
final readonly class BeachConditionsProvider implements ConditionsProvider
{
    private const float TOWN_RADIUS_MILES = 25.0;

    private const int MAX_ITEMS = 6;

    public function __construct(
        private BeachConditionsService $service,
        private BeachRepository $beaches,
    ) {}

    public function forTown(Town $town): ?ConditionsSnapshot
    {
        $beach = $this->beaches->nearestVisible((float) $town->latitude, (float) $town->longitude, 1, null, self::TOWN_RADIUS_MILES)->first();

        return $beach === null ? null : $this->forBeach($beach);
    }

    public function forBeach(Beach $beach): ?ConditionsSnapshot
    {
        $conditions = $this->service->forBeach($beach);
        $items = self::items($conditions);

        return $items === [] ? null : new ConditionsSnapshot($beach->name, $items, $conditions->updatedAt ?? CarbonImmutable::now());
    }

    /**
     * Alert, rip current, water, air, UV, red tide: whichever are known.
     *
     * @return list<ConditionsItem>
     */
    public static function items(BeachConditions $conditions): array
    {
        $timezone = (string) config('lec.display_timezone');
        $now = CarbonImmutable::now($timezone);
        $items = [];

        if (($alert = $conditions->alerts[0] ?? null) !== null) {
            $items[] = $alert->startsLater($now)
                ? new ConditionsItem('Alert', "{$alert->event} from {$alert->onset?->setTimezone($timezone)->format('D g A')}", 'caution', ImportSource::NwsAlerts->credit())
                : new ConditionsItem('Alert', $alert->event, 'danger', ImportSource::NwsAlerts->credit());
        }

        if ($conditions->today?->rip !== null) {
            $items[] = new ConditionsItem('Rip current', "Rip current: {$conditions->today->rip->label()}", $conditions->today->rip->tone(), ImportSource::NwsSurfZone->credit());
        }

        if ($conditions->water !== null) {
            $items[] = new ConditionsItem('Water', 'Water '.round($conditions->water->fahrenheit).'°', credit: ImportSource::NoaaWaterTemp->credit());
        }

        $weather = $conditions->weather;

        if ($weather?->temperatureF !== null) {
            $items[] = new ConditionsItem('Air', trim("{$weather->temperatureF}° {$weather->description}"), credit: ImportSource::NwsWeather->credit());
        } elseif ($weather?->today !== null) {
            $items[] = new ConditionsItem('Air', trim("{$weather->today->temperatureF}° {$weather->today->shortForecast}"), credit: ImportSource::NwsWeather->credit());
        }

        if ($conditions->uv !== null) {
            $level = $conditions->uv->level();
            $items[] = new ConditionsItem('UV', "UV {$conditions->uv->index} {$level->label()}", $level->tone(), ImportSource::EpaUv->credit());
        }

        if ($conditions->redTide !== null && $conditions->redTide->level !== RedTideLevel::NotPresent) {
            $items[] = new ConditionsItem('Red tide', "Red tide: {$conditions->redTide->level->label()}", $conditions->redTide->level->tone(), ImportSource::FwcRedTide->credit());
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
