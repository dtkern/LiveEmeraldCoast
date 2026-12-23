<?php

declare(strict_types=1);

namespace App\Actions\Place;

use App\Actions\Event\SaveEventAction;
use App\Enums\PlaceKind;
use App\Events\SiteContentChanged;
use App\Models\Place;
use App\Repositories\PlaceRepository;
use App\Repositories\TownRepository;
use App\Services\Content\SlugGenerator;
use App\Services\Places\PlaceSync;
use App\Support\PlainText;
use App\Support\SeoColumns;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The owner's new place, or the owner's changes to any place. Only the
 * keys given change; the category follows the kind. A new place is the
 * owner's own (no OpenStreetMap id), its address `{name}-{town}`, its
 * coordinates its town's center unless given. On an OpenStreetMap place
 * every lockable field the owner changes is locked, so the next import
 * keeps the owner's value.
 */
final readonly class SavePlaceAction
{
    public const int DESCRIPTION_MAX = 2000;

    private const array FIELDS = [...Place::LOCKABLE_FIELDS, 'brand', 'google_place_id', ...SeoColumns::FIELDS];

    public function __construct(
        private PlaceRepository $places,
        private TownRepository $towns,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(?Place $place, array $data): Place
    {
        $required = $place === null ? 'required' : 'sometimes';
        $data = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, Arr::only($data, self::FIELDS));

        /** @var array<string, mixed> $validated */
        $validated = Validator::make($data, [
            'name' => [$required, 'string', 'max:160'],
            'kind' => [$required, Rule::enum(PlaceKind::class)],
            'cuisine' => ['sometimes', 'nullable', 'array', 'max:10'],
            'cuisine.*' => ['string', 'max:60'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'website' => ['sometimes', 'nullable', 'string', 'max:500', SaveEventAction::webLinkRule()],
            'opening_hours' => ['sometimes', 'nullable', 'string', 'max:255'],
            'google_place_id' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            'town_id' => [$required, 'integer', Rule::exists('towns', 'id')->where('is_visible', true)],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'is_visible' => ['sometimes', 'boolean'],
            'main_media_id' => ['sometimes', 'nullable', 'integer', 'exists:media,id'],
            ...SeoColumns::rules(),
        ], ['town_id.exists' => 'Pick a town that is shown on the site.'])->validate();

        $attributes = $this->normalized($place, $validated);
        $saved = $place === null ? $this->create($attributes) : $this->update($place, $attributes);

        SiteContentChanged::dispatch();

        return $saved;
    }

    /**
     * The kind's category, a plain-text description, a clean cuisine list,
     * and empty coordinates filled from the town.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalized(?Place $place, array $validated): array
    {
        if (array_key_exists('kind', $validated)) {
            $validated['category'] = PlaceKind::from((string) $validated['kind'])->category();
        }

        if (array_key_exists('description', $validated)) {
            $validated['description'] = PlainText::fromHtml(is_string($validated['description']) ? $validated['description'] : null, self::DESCRIPTION_MAX);
        }

        if (array_key_exists('cuisine', $validated)) {
            $cuisine = array_values(array_unique(array_filter(array_map(
                fn (mixed $label): string => trim((string) $label),
                (array) $validated['cuisine'],
            ))));
            $validated['cuisine'] = $cuisine === [] ? null : $cuisine;
        }

        $townId = $validated['town_id'] ?? $place?->town_id;
        $town = $townId === null ? null : $this->towns->find((int) $townId);

        foreach (['latitude', 'longitude'] as $coordinate) {
            $given = array_key_exists($coordinate, $validated);

            if ($town !== null && (($place === null && ! $given) || ($given && $validated[$coordinate] === null))) {
                $validated[$coordinate] = $town->{$coordinate};
            }
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(array $attributes): Place
    {
        $town = $this->towns->find((int) $attributes['town_id']);

        return $this->places->create([
            ...$attributes,
            'slug' => SlugGenerator::unique(
                "{$attributes['name']} {$town?->slug}",
                fn (string $slug): bool => $this->places->slugIsTaken($slug),
                PlaceSync::SLUG_MAX_LENGTH,
            ),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function update(Place $place, array $attributes): Place
    {
        if ($place->osm_id !== null) {
            $changed = array_keys((clone $place)->fill($attributes)->getDirty());
            $newlyLocked = array_values(array_intersect(Place::LOCKABLE_FIELDS, $changed));

            if ($newlyLocked !== []) {
                $attributes['locked_fields'] = array_values(array_unique([...($place->locked_fields ?? []), ...$newlyLocked]));
            }
        }

        return $this->places->update($place, $attributes);
    }
}
