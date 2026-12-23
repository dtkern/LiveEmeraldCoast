<?php

declare(strict_types=1);

namespace App\Services\Pictures;

use App\Data\ResolvedPicture;
use App\Enums\MediaSource;
use App\Models\Activity;
use App\Models\Beach;
use App\Models\Media;
use App\Models\Place;
use App\Models\Town;
use App\Repositories\MediaRepository;
use App\Services\Settings\Settings;
use App\Support\SafeLink;

/**
 * Which picture a subject shows, first found wins: the owner's own
 * picture; a town's or beach's approved member photo; the partner's
 * picture of an activity; a Wikimedia Commons picture; the category's
 * stock picture (settings `pictures.category.{value}`); else none, and
 * the page keeps its gradient. Stock pictures are looked up once per
 * request (scoped).
 */
final class PictureResolver
{
    /** @var array<string, Media|null> category value => stock picture */
    private array $stock = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly MediaRepository $media,
    ) {}

    public function for(Place|Activity|Town|Beach $subject): ?ResolvedPicture
    {
        return match (true) {
            $subject instanceof Place => $this->forPlace($subject),
            $subject instanceof Activity => $this->forActivity($subject),
            default => $subject->mainPhoto === null ? null : ResolvedPicture::ofMedia($subject->mainPhoto),
        };
    }

    private function forPlace(Place $place): ?ResolvedPicture
    {
        $main = $place->mainPhoto;

        if ($main !== null && $main->source !== MediaSource::Wikimedia) {
            return ResolvedPicture::ofMedia($main);
        }

        if ($main !== null) {
            return ResolvedPicture::ofMedia($main);
        }

        return $this->stock($place->category->value);
    }

    private function forActivity(Activity $activity): ?ResolvedPicture
    {
        $url = SafeLink::web($activity->image_url);

        if ($url !== null) {
            return new ResolvedPicture(null, $url, $activity->source->label(), null);
        }

        return $this->stock($activity->category->value);
    }

    private function stock(string $category): ?ResolvedPicture
    {
        if (! array_key_exists($category, $this->stock)) {
            $id = $this->settings->get("pictures.category.{$category}");
            $this->stock[$category] = is_numeric($id) ? $this->media->find((int) $id) : null;
        }

        return $this->stock[$category] === null ? null : ResolvedPicture::ofMedia($this->stock[$category]);
    }
}
