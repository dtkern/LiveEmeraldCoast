<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Places\Pages;

use App\Filament\Admin\Resources\Places\PlaceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListPlaces extends ListRecords
{
    protected static string $resource = PlaceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New place')];
    }
}
