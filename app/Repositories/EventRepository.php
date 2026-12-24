<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\EventStatus;
use App\Enums\ImportSource;
use App\Enums\ReviewStatus;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads and writes of events.
 */
final class EventRepository
{
    /**
     * The one rule of a listed event, used by every list, section, sitemap
     * and count: visible, still in its source, not a duplicate, approved,
     * scheduled and not over.
     *
     * @return Builder<Event>
     */
    public function listed(): Builder
    {
        return Event::query()
            ->where('is_visible', true)
            ->whereNull('missing_since')
            ->whereNull('duplicate_of_id')
            ->where('review_status', ReviewStatus::Approved)
            ->where('status', EventStatus::Scheduled)
            ->where('ends_at', '>=', now());
    }

    /**
     * Every listed event with what the sitemap needs, by start.
     *
     * @return Collection<int, Event>
     */
    public function listedForSitemap(): Collection
    {
        return $this->listed()
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get(['id', 'slug', 'updated_at', 'noindex', 'canonical_url']);
    }

    public function findBySlug(string $slug): ?Event
    {
        return Event::query()->where('slug', $slug)->first();
    }

    public function slugIsTaken(string $slug): bool
    {
        return Event::query()->where('slug', $slug)->exists();
    }

    public function bySourceAndExternalId(ImportSource $source, string $externalId): ?Event
    {
        return Event::query()->where('import_source', $source)->where('external_id', $externalId)->first();
    }

    /**
     * The source's events with these ids, past and missing ones included,
     * keyed by id.
     *
     * @param  list<string>  $externalIds
     * @return Collection<string, Event>
     */
    public function ofSourceByExternalIds(ImportSource $source, array $externalIds): Collection
    {
        if ($externalIds === []) {
            return new Collection;
        }

        /** @var Collection<string, Event> */
        return Event::query()
            ->where('import_source', $source)
            ->whereIn('external_id', $externalIds)
            ->get()
            ->keyBy('external_id');
    }

    /**
     * The events of a source that are not over and that it still returns.
     *
     * @return Collection<int, Event>
     */
    public function upcomingOfSource(ImportSource $source): Collection
    {
        return Event::query()
            ->where('import_source', $source)
            ->where('ends_at', '>=', now())
            ->whereNull('missing_since')
            ->get();
    }

    /**
     * Listed events of the towns that overlap the window (an open end means
     * no limit that side), by start, with their town.
     *
     * @param  list<int>  $townIds
     * @return Collection<int, Event>
     */
    public function listedInTowns(array $townIds, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): Collection
    {
        return $this->listed()
            ->whereIn('town_id', $townIds)
            ->when($from !== null, fn (Builder $query) => $query->where('ends_at', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('starts_at', '<', $to))
            ->with('town')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The ids of the towns' listed events that overlap [from, to), by start:
     * an event running into or across the window counts.
     *
     * @param  list<int>  $townIds
     * @return list<int>
     */
    public function listedIdsOverlapping(array $townIds, CarbonImmutable $from, CarbonImmutable $to, int $limit = 200): array
    {
        return array_values(array_map(intval(...), $this->listed()
            ->whereIn('town_id', $townIds)
            ->where('ends_at', '>', $from)
            ->where('starts_at', '<', $to)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->all()));
    }

    /**
     * The listed events among these ids (any left out went stale), by start,
     * with their town, picture and town picture.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Event>
     */
    public function listedByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return $this->listed()->whereKey($ids)->with(['town.mainPhoto', 'image'])->orderBy('starts_at')->orderBy('id')->get();
    }

    /**
     * How many listed events of the towns start before the given moment
     * (and have not ended).
     *
     * @param  list<int>  $townIds
     */
    public function listedUpcomingCountInTowns(array $townIds, CarbonImmutable $until): int
    {
        return $this->listed()->whereIn('town_id', $townIds)->where('starts_at', '<', $until)->count();
    }

    /**
     * Listed events of the towns (null: every town), by start.
     *
     * @param  list<int>|null  $townIds
     * @return LengthAwarePaginator<int, Event>
     */
    public function paginateListedInTowns(?array $townIds, int $perPage): LengthAwarePaginator
    {
        return $this->listed()
            ->when($townIds !== null, fn (Builder $query) => $query->whereIn('town_id', $townIds))
            ->with(['town', 'image'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * The events the duplicate check compares: not over, visible, approved,
     * still in their source and not canceled. Postponed ones take part, so
     * a copy of a postponed event is not shown in its place.
     *
     * @return Collection<int, Event>
     */
    public function duplicateCandidates(): Collection
    {
        return Event::query()
            ->where('ends_at', '>=', now())
            ->where('is_visible', true)
            ->where('review_status', ReviewStatus::Approved)
            ->whereNull('missing_since')
            ->where('status', '!=', EventStatus::Canceled)
            ->orderBy('id')
            ->get();
    }

    /**
     * Upcoming events whose title contains the term, other than the given
     * one and not themselves duplicates: the choices of "Duplicate of".
     *
     * @return array<int, string> id => "Title (Sat, Jan 9)"
     */
    public function searchUpcoming(string $term, ?int $exceptId, int $limit = 50): array
    {
        return Event::query()
            ->where('ends_at', '>=', now())
            ->whereNull('duplicate_of_id')
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->when($term !== '', fn (Builder $query) => $query->where('title', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('starts_at')
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn (Event $event): array => [$event->id => self::choiceLabel($event)])
            ->all();
    }

    public function choiceLabelOf(int $id): ?string
    {
        $event = Event::query()->find($id);

        return $event === null ? null : self::choiceLabel($event);
    }

    /**
     * Members' events waiting for the owner's review.
     */
    public function pendingCount(): int
    {
        return Event::query()->where('review_status', ReviewStatus::Pending)->count();
    }

    private static function choiceLabel(Event $event): string
    {
        return $event->title.' ('.$event->starts_at->setTimezone((string) config('lec.display_timezone'))->format('D, M j').')';
    }

    /**
     * The events the member shared, for the member's own list.
     *
     * @return Builder<Event>
     */
    public function submittedByQuery(?int $memberId): Builder
    {
        return Event::query()->where('submitted_by_id', $memberId ?? 0);
    }

    /**
     * How many events the member shared since the time.
     */
    public function submittedSinceCount(int $memberId, CarbonImmutable $since): int
    {
        return Event::query()->where('submitted_by_id', $memberId)->where('created_at', '>=', $since)->count();
    }

    /**
     * The browser suite's events: titled "E2E …" or shared by its member.
     *
     * @return Collection<int, Event>
     */
    public function browserSuiteEvents(int $memberId): Collection
    {
        return Event::query()->where('title', 'like', 'E2E %')->orWhere('submitted_by_id', $memberId)->get();
    }

    public function delete(Event $event): void
    {
        $event->delete();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Event
    {
        return Event::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Event $event, array $attributes): Event
    {
        $event->fill($attributes)->save();

        return $event;
    }
}
