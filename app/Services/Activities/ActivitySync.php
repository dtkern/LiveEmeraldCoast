<?php

declare(strict_types=1);

namespace App\Services\Activities;

use App\Data\ActivityData;
use App\Data\ImportResult;
use App\Enums\ActivitySource;
use App\Events\SiteContentChanged;
use App\Exceptions\SourceException;
use App\Models\Activity;
use App\Models\Town;
use App\Repositories\ActivityRepository;
use App\Repositories\TownRepository;
use App\Services\Content\SlugGenerator;
use App\Support\PlainText;
use App\Support\SafeLink;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Brings one partner's activities in line with its answer, as PlaceSync
 * does for places: new ones are created in their destination's town,
 * known ones take every field the owner did not lock, and activities the
 * answer no longer has are marked missing, never deleted. An answer with
 * fewer than half of the activities on file (once there are GUARD_MINIMUM)
 * changes nothing. The booking link is kept exactly as the partner gives it.
 */
final readonly class ActivitySync
{
    public const int GUARD_MINIMUM = 30;

    public const int MAX_WARNINGS = 20;

    public const int SLUG_MAX_LENGTH = 190;

    public function __construct(
        private ActivityRepository $activities,
        private TownRepository $towns,
    ) {}

    /**
     * @param  list<ActivityData>  $incoming
     * @param  list<string>  $warnings  the importer's, listed first
     *
     * @throws SourceException
     */
    public function sync(ActivitySource $source, array $incoming, array $warnings = []): ImportResult
    {
        $onFile = $this->activities->onFileCount($source);

        if ($onFile >= self::GUARD_MINIMUM && count($incoming) < $onFile / 2) {
            throw new SourceException(sprintf(
                '%s answered %d activities, fewer than half of the %d on file; nothing was changed.',
                $source->label(),
                count($incoming),
                $onFile,
            ));
        }

        /** @var array<string, array<string, mixed>> $placed */
        $placed = [];
        /** @var array<string, Town|null> $towns */
        $towns = [];

        foreach ($incoming as $data) {
            if (isset($placed[$data->externalId])) {
                continue;
            }

            $town = $towns[$data->townSlug] ??= $this->towns->findVisibleBySlug($data->townSlug);
            $bookingUrl = SafeLink::web($data->bookingUrl);
            $title = PlainText::line($data->title, 255);

            if ($town === null || $bookingUrl === null || mb_strlen($bookingUrl) > 1000 || $title === null) {
                $warnings[] = "Skipped {$data->externalId}: ".($town === null ? "no visible town {$data->townSlug}." : 'no title or booking link.');

                continue;
            }

            $placed[$data->externalId] = self::attributes($data, $title, $bookingUrl, $town);
        }

        $result = DB::transaction(function () use ($source, $placed): ImportResult {
            $known = $this->activities->allOfSource($source);
            $created = $updated = $unchanged = $hidden = 0;

            foreach ($placed as $externalId => $attributes) {
                $activity = $known->get((string) $externalId);

                if ($activity === null) {
                    $this->create($source, (string) $externalId, $attributes);
                    $created++;
                } elseif ($this->update($activity, $attributes)) {
                    $updated++;
                } else {
                    $unchanged++;
                }
            }

            foreach ($known as $externalId => $activity) {
                if (! isset($placed[$externalId]) && $activity->missing_since === null) {
                    $this->activities->update($activity, ['missing_since' => now()]);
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
     * @return array<string, mixed>
     */
    private static function attributes(ActivityData $data, string $title, string $bookingUrl, Town $town): array
    {
        $image = SafeLink::web($data->imageUrl);

        return [
            'title' => $title,
            'category' => ActivityCategorizer::for($title),
            'summary' => PlainText::fromHtml($data->summary, 2000),
            'image_url' => $image !== null && mb_strlen($image) <= 500 ? $image : null,
            'rating' => $data->rating,
            'review_count' => $data->reviewCount,
            'price_from' => $data->priceFrom,
            'currency' => $data->currency,
            'duration_minutes' => $data->durationMinutes,
            'booking_url' => $bookingUrl,
            'town_id' => $town->id,
            'latitude' => $town->latitude,
            'longitude' => $town->longitude,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(ActivitySource $source, string $externalId, array $attributes): void
    {
        $this->activities->create([
            ...$attributes,
            'source' => $source,
            'external_id' => $externalId,
            'slug' => SlugGenerator::unique((string) $attributes['title'], fn (string $slug): bool => $this->activities->slugIsTaken($slug), self::SLUG_MAX_LENGTH),
            'is_visible' => true,
        ]);
    }

    /**
     * Every field the owner did not lock; back from missing. A locked town
     * keeps its coordinates too.
     *
     * @param  array<string, mixed>  $attributes
     * @return bool whether anything changed
     */
    private function update(Activity $activity, array $attributes): bool
    {
        $locked = $activity->locked_fields ?? [];

        if (in_array('town_id', $locked, true)) {
            array_push($locked, 'latitude', 'longitude');
        }

        $attributes = Arr::except($attributes, $locked) + ['missing_since' => null];

        if (! (clone $activity)->fill($attributes)->isDirty()) {
            return false;
        }

        $this->activities->update($activity, $attributes);

        return true;
    }

    /**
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
