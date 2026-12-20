<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\County;
use App\Repositories\AreaRepository;
use App\Repositories\TownRepository;
use Illuminate\Database\Seeder;

/**
 * The six areas and 35 towns of `config/lec/areas.php`. Creates what is
 * missing by slug and never changes what exists: names, coordinates,
 * visibility and memberships the owner edited win. A membership is created
 * only together with the town or area this run creates, so a town the owner
 * removed from an area stays removed.
 */
final class AreaSeeder extends Seeder
{
    public function run(AreaRepository $areas, TownRepository $towns): void
    {
        /** @var array<string, array{0: string, 1: string, 2: float, 3: float}> $townRows */
        $townRows = config('lec.areas.towns');
        /** @var list<array{slug: string, name: string, towns: list<string>}> $areaRows */
        $areaRows = config('lec.areas.areas');

        $townIds = [];
        $createdTowns = [];

        foreach ($townRows as $slug => [$name, $county, $latitude, $longitude]) {
            $town = $towns->findBySlug($slug);

            if ($town === null) {
                $town = $towns->create([
                    'slug' => $slug,
                    'name' => $name,
                    'county' => County::from($county),
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'is_visible' => true,
                ]);
                $createdTowns[$slug] = true;
            }

            $townIds[$slug] = $town->id;
        }

        foreach ($areaRows as $position => $row) {
            $area = $areas->findBySlug($row['slug']);
            $isNew = $area === null;

            $area ??= $areas->create([
                'slug' => $row['slug'],
                'name' => $row['name'],
                'position' => $position + 1,
            ]);

            $members = array_values(array_filter(
                $row['towns'],
                fn (string $slug): bool => $isNew || isset($createdTowns[$slug]),
            ));

            $areas->attachTowns($area, array_map(fn (string $slug): int => $townIds[$slug], $members));
        }
    }
}
