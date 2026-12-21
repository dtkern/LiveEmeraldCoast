<?php

declare(strict_types=1);

namespace App\Services\Sources\Nws;

use App\Contracts\Importer;
use App\Data\Conditions\WeatherAlert;
use App\Data\Conditions\WeatherAlerts;
use App\Data\ImportResult;
use App\Enums\ConditionsKind;
use App\Enums\ImportSource;
use App\Repositories\BeachRepository;
use App\Repositories\ConditionsReadingRepository;
use Carbon\CarbonImmutable;

/**
 * The active NWS alerts of every forecast zone with a visible beach, in one
 * call. Every zone is written each run, an empty list included, so "no
 * alerts" is as fresh as the alerts themselves.
 */
final readonly class NwsAlertsImporter implements Importer
{
    public function __construct(
        private NwsClient $nws,
        private BeachRepository $beaches,
        private ConditionsReadingRepository $readings,
    ) {}

    public function source(): ImportSource
    {
        return ImportSource::NwsAlerts;
    }

    public function import(): ImportResult
    {
        $zones = $this->beaches->visible()->pluck('nws_zone')->filter()->unique()->sort()->values()->all();

        if ($zones === []) {
            return new ImportResult;
        }

        $byZone = array_fill_keys($zones, []);

        foreach ($this->nws->activeAlerts($zones) as $properties) {
            $alert = self::alert($properties);
            $ugc = $properties['geocode']['UGC'] ?? [];

            foreach (is_array($ugc) ? $ugc : [] as $zone) {
                if (is_string($zone) && array_key_exists($zone, $byZone)) {
                    $byZone[$zone][] = $alert;
                }
            }
        }

        foreach ($byZone as $zone => $alerts) {
            $this->readings->put(ConditionsKind::Alerts, (string) $zone, (new WeatherAlerts($alerts))->toArray());
        }

        return new ImportResult(updated: count($byZone));
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private static function alert(array $properties): WeatherAlert
    {
        return new WeatherAlert(
            id: (string) ($properties['id'] ?? ''),
            event: (string) ($properties['event'] ?? 'Alert'),
            headline: (string) ($properties['headline'] ?? ''),
            severity: (string) ($properties['severity'] ?? 'Unknown'),
            onset: self::date($properties['onset'] ?? $properties['effective'] ?? null),
            endsAt: self::date($properties['ends'] ?? $properties['expires'] ?? null),
        );
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->utc() : null;
    }
}
