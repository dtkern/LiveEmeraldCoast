<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BeachAccessPoints\Pages;

use App\Filament\Admin\Resources\BeachAccessPoints\BeachAccessPointResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListBeachAccessPoints extends ListRecords
{
    protected static string $resource = BeachAccessPointResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
