<?php

declare(strict_types=1);

namespace App\Actions\Place;

use App\Actions\Event\SaveEventAction;
use App\Enums\MediaSource;
use App\Events\SiteContentChanged;
use App\Models\Place;
use App\Models\User;
use App\Repositories\PlaceRepository;
use App\Services\Media\MediaUploader;
use App\Support\PlainText;
use App\Support\SafeLink;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * The business that manages a place changes its hours, phone, website,
 * description or photo. The change shows at once, and every field it
 * changes is locked so the next import keeps it. The photo is a member
 * picture credited to the member's display name.
 */
final readonly class UpdateClaimedPlaceAction
{
    public const array FIELDS = ['opening_hours', 'phone', 'website', 'description'];

    public function __construct(
        private PlaceRepository $places,
        private MediaUploader $uploader,
    ) {}

    /**
     * @param  array<string, mixed>  $data  the fields, and `photo` as the picture's bytes
     *
     * @throws AuthorizationException when the member does not manage the place
     */
    public function execute(User $member, Place $place, array $data): Place
    {
        if ($place->claimed_by_id !== $member->id) {
            throw new AuthorizationException('You do not manage this place.');
        }

        $fields = array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), Arr::only($data, self::FIELDS));

        /** @var array<string, string|null> $validated */
        $validated = Validator::make($fields, [
            'opening_hours' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'website' => ['sometimes', 'nullable', 'string', 'max:500', SaveEventAction::webLinkRule()],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.SavePlaceAction::DESCRIPTION_MAX],
        ])->validate();

        if (array_key_exists('website', $validated)) {
            $validated['website'] = SafeLink::web($validated['website']);
        }

        if (array_key_exists('description', $validated)) {
            $validated['description'] = PlainText::fromHtml($validated['description'], SavePlaceAction::DESCRIPTION_MAX);
        }

        $photo = $data['photo'] ?? null;

        if (is_string($photo) && $photo !== '') {
            $validated['main_media_id'] = $this->uploader->store($photo, MediaSource::Member, alt: $place->name, credit: $member->name, field: 'photo')->id;
        }

        $changed = array_keys((clone $place)->fill($validated)->getDirty());

        if ($changed === []) {
            return $place;
        }

        $place = $this->places->update($place, [
            ...$validated,
            'locked_fields' => array_values(array_unique([...($place->locked_fields ?? []), ...$changed])),
        ]);

        SiteContentChanged::dispatch();

        return $place;
    }
}
