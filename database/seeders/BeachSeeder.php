<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Beach\LinkBeachStationsAction;
use App\Enums\County;
use App\Repositories\BeachRepository;
use App\Repositories\TownRepository;
use Illuminate\Database\Seeder;

/**
 * The 37 beaches of `config/lec/beaches.php`. Creates what is missing by
 * slug and never changes what exists; then gives every beach the nearest
 * stations it has none for. A beach whose town is missing is skipped.
 */
final class BeachSeeder extends Seeder
{
    public function run(BeachRepository $beaches, TownRepository $towns, LinkBeachStationsAction $linkStations): void
    {
        /** @var list<array{slug: string, name: string, county: string, town: string, latitude: float, longitude: float, radius: float, keywords: list<string>}> $rows */
        $rows = config('lec.beaches.beaches');

        foreach ($rows as $row) {
            if ($beaches->findBySlug($row['slug']) !== null) {
                continue;
            }

            $town = $towns->findBySlug($row['town']);

            if ($town === null) {
                continue;
            }

            $beaches->create([
                'slug' => $row['slug'],
                'name' => $row['name'],
                'town_id' => $town->id,
                'county' => County::from($row['county']),
                'latitude' => $row['latitude'],
                'longitude' => $row['longitude'],
                'is_visible' => true,
                'assign_radius_miles' => $row['radius'],
                'assign_keywords' => $row['keywords'] === [] ? null : $row['keywords'],
            ]);
        }

        foreach ($beaches->all() as $beach) {
            $linkStations->execute($beach);
        }
    }
}
