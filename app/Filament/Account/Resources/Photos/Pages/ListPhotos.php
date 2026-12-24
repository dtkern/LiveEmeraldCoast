<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\Photos\Pages;

use App\Filament\Account\Resources\Photos\PhotoResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

final class ListPhotos extends ListRecords
{
    protected static string $resource = PhotoResource::class;

    /** The resource's own label ("My places"), not Filament's title case. */
    public function getTitle(): string
    {
        return self::getResource()::getPluralModelLabel();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Share photos')->icon(Heroicon::OutlinedArrowUpTray)
                ->url(PhotoResource::getUrl('upload')),
        ];
    }
}
