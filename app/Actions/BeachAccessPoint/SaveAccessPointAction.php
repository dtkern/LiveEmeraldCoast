<?php

declare(strict_types=1);

namespace App\Actions\BeachAccessPoint;

use App\Enums\AccessPointSource;
use App\Enums\County;
use App\Events\SiteContentChanged;
use App\Models\BeachAccessPoint;
use App\Repositories\BeachAccessPointRepository;
use App\Repositories\BeachRepository;
use App\Services\Beaches\BeachAssigner;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The owner's changes to an access point, or a point the owner adds. Only
 * the keys given change. On an imported point every field the owner changes
 * is locked, so the next import keeps the owner's value. Visibility is the
 * owner's alone: imports set it only on the points they create.
 */
final readonly class SaveAccessPointAction
{
    /**
     * The fields the owner edits and the import then leaves alone.
     */
    public const array LOCKABLE = [
        'name', 'beach_id', 'address', 'access_number',
        'has_parking', 'parking_fee', 'has_restrooms', 'has_showers', 'has_walkover', 'is_ada', 'has_lifeguard', 'allows_dogs',
        'parking_spaces',
    ];

    public const array AMENITIES = ['has_parking', 'parking_fee', 'has_restrooms', 'has_showers', 'has_walkover', 'is_ada', 'has_lifeguard', 'allows_dogs'];

    public function __construct(
        private BeachAccessPointRepository $points,
        private BeachRepository $beaches,
        private BeachAssigner $assigner,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?BeachAccessPoint $point, array $data): BeachAccessPoint
    {
        $isNew = $point === null;
        $placeable = $isNew || $point->source === AccessPointSource::Owner;
        $required = $isNew ? 'required' : 'sometimes';

        $rules = [
            'name' => [$required, 'string', 'max:160'],
            'beach_id' => ['sometimes', 'nullable', 'integer', Rule::exists('beaches', 'id')],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'access_number' => ['sometimes', 'nullable', 'string', 'max:16'],
            'parking_spaces' => ['sometimes', 'nullable', 'integer', 'between:0,65535'],
            'is_visible' => ['sometimes', 'boolean'],
        ];

        foreach (self::AMENITIES as $amenity) {
            $rules[$amenity] = ['sometimes', 'nullable', 'boolean'];
        }

        if ($placeable) {
            $rules += [
                'county' => [$required, Rule::enum(County::class)],
                'latitude' => [$required, 'numeric', 'between:29,31.5'],
                'longitude' => [$required, 'numeric', 'between:-88,-84.5'],
            ];
        }

        /** @var array<string, mixed> $validated */
        $validated = Validator::make(self::blanksToNull($data), $rules)->validate();

        $saved = $isNew ? $this->create($validated) : $this->update($point, $validated);

        SiteContentChanged::dispatch();

        return $saved;
    }

    /**
     * A new owner point joins the beach the owner picked (kept from then
     * on) or the beach around it.
     *
     * @param  array<string, mixed>  $validated
     */
    private function create(array $validated): BeachAccessPoint
    {
        $attributes = $validated + ['source' => AccessPointSource::Owner, 'is_visible' => true];

        if (($attributes['beach_id'] ?? null) !== null) {
            $attributes['locked_fields'] = ['beach_id'];
        } else {
            $attributes['beach_id'] = $this->assigner->beachFor(new BeachAccessPoint($attributes), $this->beaches->assignable())?->id;
        }

        return $this->points->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function update(BeachAccessPoint $point, array $validated): BeachAccessPoint
    {
        $unlocked = [];
        $locks = $point->locked_fields ?? [];

        // An emptied beach means "the beach whose radius it falls in", as for a new point: assigned, not locked.
        if (array_key_exists('beach_id', $validated) && $validated['beach_id'] === null && $point->beach_id !== null) {
            $validated['beach_id'] = $this->assigner->beachFor((clone $point)->fill($validated), $this->beaches->assignable())?->id;
            $unlocked = ['beach_id'];
        }

        $changed = array_diff(array_keys((clone $point)->fill($validated)->getDirty()), $unlocked);
        $newlyLocked = array_values(array_intersect(self::LOCKABLE, $changed));

        if ($unlocked !== []) {
            $locks = array_values(array_diff($locks, $unlocked));
            $validated['locked_fields'] = $locks;
        }

        if ($point->source !== AccessPointSource::Owner && $newlyLocked !== []) {
            $validated['locked_fields'] = array_values(array_unique([...$locks, ...$newlyLocked]));
        } elseif ($point->source === AccessPointSource::Owner && in_array('beach_id', $newlyLocked, true)) {
            $validated['locked_fields'] = array_values(array_unique([...$locks, 'beach_id']));
        }

        return $this->points->update($point, $validated);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function blanksToNull(array $data): array
    {
        return array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $data);
    }
}
