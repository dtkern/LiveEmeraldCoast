<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Actions\Event\MarkDuplicateEventsAction;
use App\Data\EventData;
use App\Data\ImportResult;
use App\Enums\ImportSource;
use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Exceptions\SourceException;
use App\Models\Event;
use App\Models\Town;
use App\Repositories\EventRepository;
use App\Support\EventLocks;
use App\Support\EventSlug;
use App\Support\EventTimes;
use App\Support\PlainText;
use App\Support\SafeLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Brings one source's events in line with what it returned (spec 6.2):
 * events over or beyond the horizon are dropped; each is placed in a town
 * (or skipped as not on the coast); new events are created approved, known
 * ones take every field the owner did not lock; upcoming events the source
 * no longer returns are marked missing, never deleted. An empty answer
 * while five or more events are on file is a broken source, and changes
 * nothing. Duplicates are folded afterwards.
 */
final readonly class EventSync
{
    public const int GUARD_MINIMUM = 5;

    public const int MAX_WARNINGS = 20;

    public function __construct(
        private EventRepository $events,
        private TownResolver $towns,
        private MarkDuplicateEventsAction $markDuplicates,
    ) {}

    /**
     * @param  list<EventData>  $incoming
     * @param  list<string>  $warnings  the reader's or client's, listed first
     *
     * @throws SourceException
     */
    public function sync(ImportSource $source, array $incoming, ?string $defaultTownSlug = null, array $warnings = []): ImportResult
    {
        $upcoming = $this->upcoming($incoming);
        $onFile = $this->events->upcomingOfSource($source);

        if ($upcoming === [] && $onFile->count() >= self::GUARD_MINIMUM) {
            throw new SourceException(sprintf(
                '%s: returned no upcoming events; keeping the %d on file. Nothing was changed.',
                $source->label(),
                $onFile->count(),
            ));
        }

        $placed = [];

        foreach ($upcoming as [$data, $times]) {
            $town = $this->towns->resolve($data, $defaultTownSlug);
            $attributes = $town === null ? null : $this->attributes($data, $times, $town);

            if ($town === null) {
                $warnings[] = sprintf('Skipped "%s": not on the coast.', PlainText::line($data->title, 200) ?? $data->externalId);
            } elseif ($attributes === null) {
                $warnings[] = "Skipped {$data->externalId}: no title.";
            } else {
                $placed[$data->externalId] = $attributes;
            }
        }

        $result = DB::transaction(function () use ($source, $placed, $onFile): ImportResult {
            $known = $this->events->ofSourceByExternalIds($source, array_map('strval', array_keys($placed)));
            $created = $updated = $unchanged = $hidden = 0;

            foreach ($placed as $externalId => $attributes) {
                $event = $known->get((string) $externalId);

                if ($event === null) {
                    $this->create($source, (string) $externalId, $attributes);
                    $created++;
                } elseif ($this->update($event, $attributes)) {
                    $updated++;
                } else {
                    $unchanged++;
                }
            }

            foreach ($onFile as $event) {
                if (! array_key_exists((string) $event->external_id, $placed)) {
                    $this->events->update($event, ['missing_since' => now()]);
                    $hidden++;
                }
            }

            return new ImportResult(created: $created, updated: $updated, hidden: $hidden, unchanged: $unchanged);
        });

        $this->markDuplicates->execute();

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
     * The first of each id, with its stored times, that is not over and
     * starts within the horizon.
     *
     * @param  list<EventData>  $incoming
     * @return list<array{0: EventData, 1: array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, end_is_estimated: bool, is_all_day: bool, time_tba: bool}}>
     */
    private function upcoming(array $incoming): array
    {
        $horizon = now()->addDays((int) config('lec.events.horizon_days'));
        $seen = [];
        $upcoming = [];

        foreach ($incoming as $data) {
            if (isset($seen[$data->externalId])) {
                continue;
            }

            $seen[$data->externalId] = true;
            $times = self::times($data);

            if ($times['ends_at']->lt(now()) || $times['starts_at']->gt($horizon)) {
                continue;
            }

            $upcoming[] = [$data, $times];
        }

        return $upcoming;
    }

    /**
     * @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, end_is_estimated: bool, is_all_day: bool, time_tba: bool}
     */
    private static function times(EventData $data): array
    {
        if ($data->isAllDay) {
            $zone = EventTimes::zone();

            return [
                ...EventTimes::allDay($data->startsAt->setTimezone($zone), $data->endsAt?->setTimezone($zone)),
                'end_is_estimated' => false,
                'is_all_day' => true,
                'time_tba' => $data->timeTba,
            ];
        }

        $startsAt = $data->startsAt->utc();

        return ['starts_at' => $startsAt, ...EventTimes::endOrEstimate($startsAt, $data->endsAt?->utc()), 'is_all_day' => false, 'time_tba' => false];
    }

    /**
     * The stored fields of an event, or null when it has no title.
     *
     * @param  array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, end_is_estimated: bool, is_all_day: bool, time_tba: bool}  $times
     * @return array<string, mixed>|null
     */
    private function attributes(EventData $data, array $times, Town $town): ?array
    {
        $title = PlainText::line($data->title, 200);

        if ($title === null) {
            return null;
        }

        return [
            'title' => $title,
            'description' => PlainText::fromHtml($data->description),
            ...$times,
            'status' => $data->status,
            'venue_name' => PlainText::line($data->venueName, 160),
            'address' => PlainText::line($data->address, 255),
            'town_id' => $town->id,
            'latitude' => $data->latitude ?? $town->latitude,
            'longitude' => $data->longitude ?? $town->longitude,
            'url' => self::link($data->url),
            'image_url' => self::link($data->imageUrl),
            'price_text' => PlainText::line($data->priceText, 80),
        ];
    }

    private static function link(?string $url): ?string
    {
        $url = SafeLink::web($url);

        return $url !== null && mb_strlen($url) <= 500 ? $url : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(ImportSource $source, string $externalId, array $attributes): void
    {
        /** @var CarbonImmutable $startsAt */
        $startsAt = $attributes['starts_at'];

        $this->events->create([
            ...$attributes,
            'import_source' => $source,
            'external_id' => $externalId,
            'slug' => EventSlug::for((string) $attributes['title'], $startsAt),
            'review_status' => ReviewStatus::Approved,
            'is_visible' => true,
        ]);
    }

    /**
     * Every field the owner did not lock; back from missing.
     *
     * @param  array<string, mixed>  $attributes
     * @return bool whether anything changed
     */
    private function update(Event $event, array $attributes): bool
    {
        $attributes = Arr::except($attributes, EventLocks::withTimeGroup($event->locked_fields)) + ['missing_since' => null];

        if (! (clone $event)->fill($attributes)->isDirty()) {
            return false;
        }

        $this->events->update($event, $attributes);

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
