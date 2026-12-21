<?php

declare(strict_types=1);

namespace App\Services\Sources;

use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Exceptions\SourceException;
use Closure;

/**
 * Runs a read for each station of a source: a station that fails becomes a
 * warning and keeps its last reading; the run fails only when every
 * station does.
 */
final class PerStation
{
    /**
     * @param  list<string>  $stations
     * @param  Closure(string): void  $read  reads and stores one station, throws SourceException
     * @param  string  $warning  e.g. "No tides from", followed by the station and the error
     */
    public static function run(ImportSource $source, array $stations, Closure $read, string $warning): ImportResult
    {
        $written = 0;
        $warnings = [];

        foreach ($stations as $station) {
            try {
                $read($station);
                $written++;
            } catch (SourceException $exception) {
                $warnings[] = "{$warning} {$station}: {$exception->getMessage()}";
            }
        }

        if ($stations !== [] && $written === 0) {
            throw SourceException::badResponse($source, implode(' ', $warnings));
        }

        return new ImportResult(updated: $written, warnings: $warnings);
    }
}
