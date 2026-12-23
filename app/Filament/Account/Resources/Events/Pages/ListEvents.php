<?php

declare(strict_types=1);

namespace App\Filament\Account\Resources\Events\Pages;

use App\Filament\Account\Resources\Events\EventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListEvents extends ListRecords
{
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Share an event')];
    }
}
