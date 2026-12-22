<?php

declare(strict_types=1);

namespace App\Services\Content\LiveSections;

use App\Contracts\LiveSection;
use App\Data\PageContext;
use App\Enums\PhotoSubject;
use App\Repositories\GalleryPhotoRepository;
use App\Support\PhotoPlace;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\View\View;

/**
 * Members' approved photos of the page's beach, else of its town (up to
 * 12, newest first), each with its caption and credit, and a link to share
 * more. Without a place it only invites photos.
 */
final readonly class PhotoGallerySection implements LiveSection
{
    public const int LIMIT = 12;

    public function __construct(private GalleryPhotoRepository $photos) {}

    public function type(): string
    {
        return 'photo_gallery';
    }

    public function label(): string
    {
        return 'Photo gallery';
    }

    public function variants(): array
    {
        return ['grid'];
    }

    public function fields(): array
    {
        return ['heading'];
    }

    public function formSchema(): array
    {
        return [
            TextInput::make('heading')->label('Heading')->maxLength(120)->placeholder('Photos of {place}'),
        ];
    }

    public function render(array $data, string $variant, PageContext $context): View
    {
        $place = $context->beach ?? $context->town;
        $subject = $context->beach !== null ? PhotoSubject::Beach : PhotoSubject::Town;
        $heading = is_string($data['heading'] ?? null) && trim($data['heading']) !== ''
            ? trim($data['heading'])
            : ($place === null ? 'Photos' : "Photos of {$place->name}");

        return view("site.sections.photo_gallery.{$variant}", [
            'heading' => $heading,
            'photos' => $place === null ? collect() : $this->photos->approvedFor($place, self::LIMIT),
            'shareLabel' => $place === null ? 'Share your photos' : "Share your photos of {$place->name}",
            'shareUrl' => route('filament.account.resources.photos.upload', $place === null ? [] : ['place' => PhotoPlace::key($subject, $place->id)]),
        ]);
    }
}
