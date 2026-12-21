<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Event\SaveEventAction;
use App\Models\Event;
use App\Repositories\TownRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a member types for an event (a coast date and times, a venue and a
 * town), checked and turned into event attributes: UTC times through
 * EventTimes and the town's coordinates. Shared by submitting and editing.
 */
final class MemberEventInput
{
    public const array FIELDS = [
        'title', 'date', 'start_time', 'is_all_day', 'end_date', 'end_time',
        'venue_name', 'address', 'town_id', 'description', 'url',
    ];

    public const string END_MESSAGE = 'The end must be after the start.';

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributes(array $data): array
    {
        $data = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, Arr::only($data, self::FIELDS));
        $zone = EventTimes::zone();
        $today = now()->setTimezone($zone)->format('Y-m-d');

        /** @var array<string, mixed> $valid */
        $valid = Validator::make($data, [
            'title' => ['required', 'string', 'max:200'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'is_all_day' => ['sometimes', 'nullable', 'boolean'],
            'start_time' => ['exclude_if:is_all_day,true', 'exclude_if:is_all_day,1', 'required', 'date_format:H:i,H:i:s'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'end_time' => ['exclude_if:is_all_day,true', 'exclude_if:is_all_day,1', 'nullable', 'date_format:H:i,H:i:s'],
            'venue_name' => ['required', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'town_id' => ['required', 'integer', Rule::exists('towns', 'id')->where('is_visible', true)],
            'description' => ['required', 'string', 'max:5000'],
            'url' => ['nullable', 'string', 'max:500', SaveEventAction::webLinkRule()],
        ], [
            'date.after_or_equal' => 'Pick today or a later date.',
            'end_date.after_or_equal' => 'The end date must not be before the date.',
            'town_id.exists' => 'Pick a town that is shown on the site.',
            'start_time.required' => 'Enter a start time, or turn on All day.',
        ])->validate();

        $town = app(TownRepository::class)->find((int) $valid['town_id']);

        return [
            'title' => $valid['title'],
            'description' => $valid['description'],
            'venue_name' => $valid['venue_name'],
            'address' => $valid['address'] ?? null,
            'town_id' => (int) $valid['town_id'],
            'latitude' => $town?->latitude,
            'longitude' => $town?->longitude,
            'url' => $valid['url'] ?? null,
            ...self::times($valid, $zone),
        ];
    }

    /**
     * @param  array<string, mixed>  $valid
     * @return array<string, mixed>
     */
    private static function times(array $valid, string $zone): array
    {
        $date = CarbonImmutable::parse((string) $valid['date'], $zone);
        $endDate = isset($valid['end_date']) ? CarbonImmutable::parse((string) $valid['end_date'], $zone) : null;

        if ((bool) ($valid['is_all_day'] ?? false)) {
            return [...EventTimes::allDay($date, $endDate), 'is_all_day' => true, 'end_is_estimated' => false];
        }

        $startsAt = CarbonImmutable::parse($date->format('Y-m-d').' '.$valid['start_time'], $zone)->utc();
        $endsAt = match (true) {
            isset($valid['end_time']) => CarbonImmutable::parse(($endDate ?? $date)->format('Y-m-d').' '.$valid['end_time'], $zone)->utc(),
            $endDate !== null && ! $endDate->isSameDay($date) => $endDate->endOfDay()->startOfSecond()->utc(),
            default => null,
        };

        if ($endsAt !== null && ! $endsAt->greaterThan($startsAt)) {
            throw ValidationException::withMessages([isset($valid['end_time']) ? 'end_time' : 'end_date' => self::END_MESSAGE]);
        }

        return ['starts_at' => $startsAt, ...EventTimes::endOrEstimate($startsAt, $endsAt), 'is_all_day' => false];
    }

    /**
     * The form values of a stored event: its coast date and times.
     *
     * @return array<string, mixed>
     */
    public static function formValues(Event $event): array
    {
        $zone = EventTimes::zone();
        $start = $event->starts_at->setTimezone($zone);
        $end = $event->ends_at->setTimezone($zone);

        return [
            'title' => $event->title,
            'date' => $start->format('Y-m-d'),
            'is_all_day' => $event->is_all_day,
            'start_time' => $event->is_all_day ? null : $start->format('H:i'),
            'end_date' => ($event->is_all_day || ! $event->end_is_estimated) && ! $start->isSameDay($end) ? $end->format('Y-m-d') : null,
            'end_time' => $event->is_all_day || $event->end_is_estimated ? null : $end->format('H:i'),
            'venue_name' => $event->venue_name,
            'address' => $event->address,
            'town_id' => $event->town_id,
            'description' => $event->description,
            'url' => $event->url,
        ];
    }
}
