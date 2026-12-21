<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Beaches\Pages;

use App\Actions\Beach\AssignAccessPointsAction;
use App\Filament\Admin\Resources\Beaches\BeachResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

final class ListBeaches extends ListRecords
{
    protected static string $resource = BeachResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reassign')
                ->label('Reassign access points')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Every access point whose beach you did not pick by hand joins the beach its radius and keywords put it on.')
                ->action(function (): void {
                    $moved = app(AssignAccessPointsAction::class)->execute();

                    Notification::make()->title("{$moved} access points moved.")->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
