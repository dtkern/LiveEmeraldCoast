<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GalleryPhotos\Pages;

use App\Enums\ReviewStatus;
use App\Filament\Admin\Resources\GalleryPhotos\GalleryPhotoResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

final class ListGalleryPhotos extends ListRecords
{
    protected static string $resource = GalleryPhotoResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tab = fn (string $label, ReviewStatus $status): Tab => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('review_status', $status));

        return [
            'review' => $tab('Waiting for review', ReviewStatus::Pending),
            'approved' => $tab('Approved', ReviewStatus::Approved),
            'rejected' => $tab('Not approved', ReviewStatus::Rejected),
            'removed' => $tab('Removed', ReviewStatus::Removed),
        ];
    }
}
