<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\HouseAds\Pages;

use App\Filament\Admin\Resources\HouseAds\HouseAdResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListHouseAds extends ListRecords
{
    protected static string $resource = HouseAdResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New own ad')];
    }
}
