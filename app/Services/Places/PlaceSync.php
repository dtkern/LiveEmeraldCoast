<?php

declare(strict_types=1);

namespace App\Services\Places;

use App\Data\ImportResult;
use App\Data\PlaceData;
use App\Events\SiteContentChanged;
use App\Exceptions\SourceException;
use App\Models\Place;
use App\Models\Town;
use App\Repositories\PlaceRepository;
use App\Services\Content\SlugGenerator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Brings the places on file in line with OpenStreetMap's answer (spec
 * 6.2): each is filed under a coast town (or skipped as inland); new ones
 * are created, known ones take every field nobody locked; places the
 * answer no longer has are marked missing, never deleted. An answer with
 * fewer than half of the places on file (once there are GUARD_MINIMUM) is
 * a broken answer, and changes nothing.
 */
final readonly class PlaceSync
{
    public const int GUARD_MINIMUM = 100;

    public const int MAX_WARNINGS = 20;

    public const int SLUG_MAX_LENGTH = 190;

    public function __construct(
        private PlaceRepository $places,
        private PlaceTownResolver $towns,
    ) {}

    /**
     * @param  list<PlaceData>  $incoming
     * @param  list<string>  $warnings  the reader's, listed first
     *
     * @throws SourceException
     */
    public function sync(array $incoming, array $warnings = []): ImportResult
    {
        $onFile = $this->places->onFileOsmCount();

        if ($onFile >= self::GUARD_MINIMUM && count($incoming) < $onFile / 2) {
            throw new SourceException(sprintf(
                'OpenStreetMap answered %d places, fewer than half of the %d on file; nothing was changed.',
                count($incoming),
                $onFile,
            ));
        }

        /** @var array<string, array{0: PlaceData, 1: Town}> $placed */
        $placed = [];

        foreach ($incoming as $data) {
            if (isset($placed[$data->key()])) {
                continue;
            }

            $town = $this->towns->resolve($data);

            if ($town === null) {
                $warnings[] = "Skipped {$data->key()} {$data->name}: not near a coast town.";

                continue;
            }

            $placed[$data->key()] = [$data, $town];
        }

        $result = DB::transaction(function () use ($placed): ImportResult {
            $known = $this->places->allFromOsm();
            $created = $updated = $unchanged = $hidden = 0;

            foreach ($placed as $key => [$data, $town]) {
                $place = $known->get($key);

                if ($place === null) {
                    $this->create($data, $town);
                    $created++;
                } elseif ($this->update($place, self::attributes($data, $town))) {
                    $updated++;
                } else {
                    $unchanged++;
                }
            }

            foreach ($known as $key => $place) {
                if (! isset($placed[$key]) && $place->missing_since === null) {
                    $this->places->update($place, ['missing_since' => now()]);
                    $hidden++;
                }
            }

            return new ImportResult(created: $created, updated: $updated, hidden: $hidden, unchanged: $unchanged);
        });

        if ($result->created + $result->updated + $result->hidden > 0) {
            SiteContentChanged::dispatch();
        }

        return new ImportResult(
            created: $result->created,
            updated: $result->updated,
            hidden: $result->hidden,
            unchanged: $result->unchanged,
            warnings: self::capped($warnings),
        );
    }

    /**
     * The fields OpenStreetMap supplies.
     *
     * @return array<string, mixed>
     */
    private static function attributes(PlaceData $data, Town $town): array
    {
        return [
            'kind' => $data->kind,
            'category' => $data->kind->category(),
            'name' => $data->name,
            'cuisine' => $data->cuisine,
            'brand' => $data->brand,
            'address' => $data->address,
            'phone' => $data->phone,
            'website' => $data->website,
            'opening_hours' => $data->openingHours,
            'wikidata' => $data->wikidata,
            'town_id' => $town->id,
            'latitude' => $data->latitude,
            'longitude' => $data->longitude,
        ];
    }

    private function create(PlaceData $data, Town $town): void
    {
        $this->places->create([
            ...self::attributes($data, $town),
            'osm_type' => $data->osmType,
            'osm_id' => $data->osmId,
            'slug' => SlugGenerator::unique("{$data->name} {$town->slug}", fn (string $slug): bool => $this->places->slugIsTaken($slug), self::SLUG_MAX_LENGTH),
            'is_visible' => true,
        ]);
    }

    /**
     * Every field nobody locked; back from missing. The category follows
     * the kind, so a locked kind keeps its category too.
     *
     * @param  array<string, mixed>  $attributes
     * @return bool whether anything changed
     */
    private function update(Place $place, array $attributes): bool
    {
        $locked = $place->locked_fields ?? [];

        if (in_array('kind', $locked, true)) {
            $locked[] = 'category';
        }

        $attributes = Arr::except($attributes, $locked) + ['missing_since' => null];

        if (! (clone $place)->fill($attributes)->isDirty()) {
            return false;
        }

        $this->places->update($place, $attributes);

        return true;
    }

    /**
     * At most MAX_WARNINGS, the last one counting the rest.
     *
     * @param  list<string>  $warnings
     * @return list<string>
     */
    private static function capped(array $warnings): array
    {
        if (count($warnings) <= self::MAX_WARNINGS) {
            return $warnings;
        }

        $kept = array_slice($warnings, 0, self::MAX_WARNINGS - 1);
        $kept[] = sprintf('…and %d more skipped.', count($warnings) - count($kept));

        return $kept;
    }
}
