<?php

declare(strict_types=1);

namespace App\Actions\Event;

use App\Enums\EventOrigin;
use App\Enums\EventStatus;
use App\Enums\ReviewStatus;
use App\Events\SiteContentChanged;
use App\Models\Event;
use App\Repositories\EventRepository;
use App\Repositories\TownRepository;
use App\Support\EventLocks;
use App\Support\EventSlug;
use App\Support\EventTimes;
use App\Support\SafeLink;
use App\Support\SeoColumns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The owner's new event, or the owner's changes to any event. Only the keys
 * given change. A new event is the owner's own, approved, with its
 * coordinates defaulting to its town's. On an imported event every
 * LOCKABLE field the owner changes is locked, so the next import keeps the
 * owner's value; a change of "Duplicate of" is locked on any event, so the
 * owner's "not the same event" outlives the duplicate check. Times arrive
 * as UTC; an all-day event covers whole coast days, and a timed one with no
 * end (or an end not after the start) ends 2 hours after it starts.
 */
final readonly class SaveEventAction
{
    public const string LINK_MESSAGE = 'The link must start with http:// or https://.';

    private const array FIELDS = [
        'title', 'description', 'starts_at', 'ends_at', 'is_all_day', 'status',
        'venue_name', 'address', 'town_id', 'latitude', 'longitude',
        'url', 'image_media_id', 'price_text', 'is_visible', 'duplicate_of_id',
        ...SeoColumns::FIELDS,
    ];

    public function __construct(
        private EventRepository $events,
        private TownRepository $towns,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?Event $event, array $data): Event
    {
        $required = $event === null ? 'required' : 'sometimes';
        $data = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, Arr::only($data, self::FIELDS));

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($data, [
            'title' => [$required, 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'starts_at' => [$required, 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', ...(isset($data['starts_at']) ? [($data['is_all_day'] ?? $event->is_all_day ?? false) ? 'after_or_equal:starts_at' : 'after:starts_at'] : [])],
            'is_all_day' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::enum(EventStatus::class)],
            'venue_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'town_id' => [$required, 'integer', Rule::exists('towns', 'id')->where('is_visible', true)],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'url' => ['sometimes', 'nullable', 'string', 'max:500', self::webLinkRule()],
            'image_media_id' => ['sometimes', 'nullable', 'integer', 'exists:media,id'],
            'price_text' => ['sometimes', 'nullable', 'string', 'max:80'],
            'is_visible' => ['sometimes', 'boolean'],
            'duplicate_of_id' => ['sometimes', 'nullable', 'integer', Rule::exists('events', 'id'), Rule::notIn(array_filter([$event?->id]))],
            ...SeoColumns::rules(),
        ], ['town_id.exists' => 'Pick a town that is shown on the site.', 'ends_at.after' => 'The end must be after the start.', 'ends_at.after_or_equal' => 'The end must not be before the start.'])->validate();

        $attributes = $this->withTimes($event, $validated);
        $attributes = $this->withPlace($event, $attributes);

        $saved = $event === null ? $this->create($attributes) : $this->update($event, $attributes);

        SiteContentChanged::dispatch();

        return $saved;
    }

    /**
     * An http(s) address only (SafeLink::web): disguised `javascript:` stays
     * out, and an event's link always leads off the site.
     *
     * @return \Closure(string, mixed, \Closure(string): void): void
     */
    public static function webLinkRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (SafeLink::web($value) === null) {
                $fail(self::LINK_MESSAGE);
            }
        };
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withTimes(?Event $event, array $validated): array
    {
        $touchesTimes = array_key_exists('starts_at', $validated) || array_key_exists('ends_at', $validated) || array_key_exists('is_all_day', $validated);

        if (! $touchesTimes) {
            return $validated;
        }

        $startsAt = array_key_exists('starts_at', $validated) ? CarbonImmutable::parse((string) $validated['starts_at'], 'UTC') : $event?->starts_at;
        $endsAt = array_key_exists('ends_at', $validated)
            ? ($validated['ends_at'] === null ? null : CarbonImmutable::parse((string) $validated['ends_at'], 'UTC'))
            : ($event?->end_is_estimated ? null : $event?->ends_at);
        $isAllDay = (bool) ($validated['is_all_day'] ?? $event->is_all_day ?? false);

        if ($startsAt === null) {
            return $validated;
        }

        if ($isAllDay) {
            $zone = EventTimes::zone();
            $bounds = EventTimes::allDay($startsAt->setTimezone($zone), $endsAt?->setTimezone($zone));

            return [...$validated, ...$bounds, 'is_all_day' => true, 'end_is_estimated' => false, 'time_tba' => false];
        }

        return [...$validated, 'starts_at' => $startsAt, ...EventTimes::endOrEstimate($startsAt, $endsAt), 'is_all_day' => false, 'time_tba' => false];
    }

    /**
     * Empty coordinates fall back to the town's.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function withPlace(?Event $event, array $attributes): array
    {
        $townId = $attributes['town_id'] ?? $event?->town_id;
        $town = $townId !== null ? $this->towns->find((int) $townId) : null;

        foreach (['latitude', 'longitude'] as $coordinate) {
            $given = array_key_exists($coordinate, $attributes);

            if ($town !== null && (($event === null && ! $given) || ($given && $attributes[$coordinate] === null))) {
                $attributes[$coordinate] = $town->{$coordinate};
            }
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(array $attributes): Event
    {
        /** @var CarbonImmutable $startsAt */
        $startsAt = $attributes['starts_at'];

        $locks = ($attributes['duplicate_of_id'] ?? null) !== null ? ['duplicate_of_id'] : null;

        return $this->events->create([
            ...$attributes,
            'slug' => EventSlug::for((string) $attributes['title'], $startsAt),
            'review_status' => ReviewStatus::Approved,
            'locked_fields' => $locks,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function update(Event $event, array $attributes): Event
    {
        $changed = array_keys((clone $event)->fill($attributes)->getDirty());
        $locks = $event->locked_fields ?? [];

        $newlyLocked = EventOrigin::of($event) === EventOrigin::Imported
            ? array_values(array_intersect(Event::LOCKABLE, $changed))
            : array_values(array_intersect(['duplicate_of_id'], $changed));

        if ($newlyLocked !== []) {
            $attributes['locked_fields'] = EventLocks::withTimeGroup(array_values(array_unique([...$locks, ...$newlyLocked])));
        }

        return $this->events->update($event, $attributes);
    }
}
