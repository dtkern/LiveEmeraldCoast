<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Towns\Pages;

use App\Filament\Admin\Resources\Towns\TownResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListTowns extends ListRecords
{
    protected static string $resource = TownResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
