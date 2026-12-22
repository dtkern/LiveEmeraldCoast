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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Share photos')->icon(Heroicon::OutlinedArrowUpTray)
                ->url(PhotoResource::getUrl('upload')),
        ];
    }
}
