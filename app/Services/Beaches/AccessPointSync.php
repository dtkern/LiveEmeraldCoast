<?php

declare(strict_types=1);

namespace App\Services\Beaches;

use App\Data\AccessPointData;
use App\Data\ImportResult;
use App\Enums\AccessPointSource;
use App\Events\SiteContentChanged;
use App\Exceptions\SourceException;
use App\Models\Beach;
use App\Models\BeachAccessPoint;
use App\Repositories\BeachAccessPointRepository;
use App\Repositories\BeachRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Brings one source's access points in line with what it returned: new
 * points are created and assigned, known ones take every field the owner
 * did not lock, and points the source no longer returns are marked missing
 * (never deleted). Refuses an answer with fewer than half the points on
 * file, which is a broken source, not a coast that lost its beaches.
 */
final readonly class AccessPointSync
{
    private const int GUARD_MINIMUM = 10;

    public function __construct(
        private BeachAccessPointRepository $points,
        private BeachRepository $beaches,
        private BeachAssigner $assigner,
    ) {}

    /**
     * @param  list<AccessPointData>  $incoming
     * @param  list<string>  $hiddenByDefault  external ids created hidden (bay side, closed to the public)
     *
     * @throws SourceException
     */
    public function sync(AccessPointSource $source, array $incoming, array $hiddenByDefault = []): ImportResult
    {
        /** @var Collection<string, BeachAccessPoint> $onFile */
        $onFile = $this->points->allOfSource($source)->keyBy('external_id');
        $active = $onFile->whereNull('missing_since');

        if ($active->count() >= self::GUARD_MINIMUM && count($incoming) < $active->count() / 2) {
            throw new SourceException(sprintf(
                '%s: returned %d access points, fewer than half of the %d on file. Nothing was changed.',
                $source->importLabel(),
                count($incoming),
                $active->count(),
            ));
        }

        $beaches = $this->beaches->assignable();

        $result = DB::transaction(function () use ($source, $incoming, $hiddenByDefault, $onFile, $active, $beaches): ImportResult {
            $created = $updated = $unchanged = $hidden = 0;
            $seen = [];

            foreach ($incoming as $data) {
                $seen[$data->externalId] = true;
                $point = $onFile->get($data->externalId);

                if ($point === null) {
                    $this->create($source, $data, ! in_array($data->externalId, $hiddenByDefault, true), $beaches);
                    $created++;
                } elseif ($this->update($point, $data, $beaches)) {
                    $updated++;
                } else {
                    $unchanged++;
                }
            }

            foreach ($active as $externalId => $point) {
                if (! isset($seen[$externalId])) {
                    $this->points->update($point, ['missing_since' => now()]);
                    $hidden++;
                }
            }

            return new ImportResult(created: $created, updated: $updated, hidden: $hidden, unchanged: $unchanged);
        });

        if ($result->created + $result->updated + $result->hidden > 0) {
            SiteContentChanged::dispatch();
        }

        return $result;
    }

    /**
     * @param  Collection<int, Beach>  $beaches
     */
    private function create(AccessPointSource $source, AccessPointData $data, bool $isVisible, Collection $beaches): void
    {
        $attributes = $data->attributes() + ['source' => $source, 'external_id' => $data->externalId, 'is_visible' => $isVisible];
        $attributes['beach_id'] = $this->assigner->beachFor(new BeachAccessPoint($attributes), $beaches)?->id;

        $this->points->create($attributes);
    }

    /**
     * Every field the owner did not lock; the beach again unless the owner picked it.
     *
     * @param  Collection<int, Beach>  $beaches
     * @return bool whether anything changed
     */
    private function update(BeachAccessPoint $point, AccessPointData $data, Collection $beaches): bool
    {
        $locked = $point->locked_fields ?? [];
        $attributes = Arr::except($data->attributes(), $locked) + ['missing_since' => null];

        if (! in_array('beach_id', $locked, true)) {
            $attributes['beach_id'] = $this->assigner->beachFor((clone $point)->fill($attributes), $beaches)?->id;
        }

        if (! (clone $point)->fill($attributes)->isDirty()) {
            return false;
        }

        $this->points->update($point, $attributes);

        return true;
    }
}
