<?php

declare(strict_types=1);

namespace App\Actions\Activity;

use App\Enums\ActivityCategory;
use App\Events\SiteContentChanged;
use App\Models\Activity;
use App\Repositories\ActivityRepository;
use App\Repositories\TownRepository;
use App\Support\PlainText;
use App\Support\SeoColumns;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The owner's changes to an imported activity: its title, category,
 * summary, town and whether it shows. Every one the owner changes is
 * locked, so the next import keeps the owner's value; a new town moves the
 * activity to that town's center.
 */
final readonly class SaveActivityAction
{
    public const int SUMMARY_MAX = 2000;

    private const array FIELDS = [...Activity::LOCKABLE_FIELDS, ...SeoColumns::FIELDS];

    public function __construct(
        private ActivityRepository $activities,
        private TownRepository $towns,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Activity $activity, array $data): Activity
    {
        $data = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, Arr::only($data, self::FIELDS));

        /** @var array<string, mixed> $attributes */
        $attributes = Validator::make($data, [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'required', Rule::enum(ActivityCategory::class)],
            'summary' => ['sometimes', 'nullable', 'string', 'max:'.self::SUMMARY_MAX],
            'is_visible' => ['sometimes', 'boolean'],
            'town_id' => ['sometimes', 'required', 'integer', Rule::exists('towns', 'id')->where('is_visible', true)],
            ...SeoColumns::rules(),
        ], ['town_id.exists' => 'Pick a town that is shown on the site.'])->validate();

        if (array_key_exists('summary', $attributes)) {
            $attributes['summary'] = PlainText::fromHtml(is_string($attributes['summary']) ? $attributes['summary'] : null, self::SUMMARY_MAX);
        }

        $changed = array_keys((clone $activity)->fill($attributes)->getDirty());
        $newlyLocked = array_values(array_intersect(Activity::LOCKABLE_FIELDS, $changed));

        if (in_array('town_id', $newlyLocked, true) && ($town = $this->towns->find((int) $attributes['town_id'])) !== null) {
            $attributes['latitude'] = $town->latitude;
            $attributes['longitude'] = $town->longitude;
        }

        if ($newlyLocked !== []) {
            $attributes['locked_fields'] = array_values(array_unique([...($activity->locked_fields ?? []), ...$newlyLocked]));
        }

        $saved = $this->activities->update($activity, $attributes);

        SiteContentChanged::dispatch();

        return $saved;
    }
}
