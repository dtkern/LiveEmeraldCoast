<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Beaches\RelationManagers;

use App\Filament\Admin\Resources\BeachAccessPoints\BeachAccessPointResource;
use App\Models\BeachAccessPoint;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * The beach's access points, hidden ones included, each linking to its own
 * edit screen.
 */
final class AccessPointsRelationManager extends RelationManager
{
    protected static string $relationship = 'allAccessPoints';

    protected static ?string $title = 'Access points';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return BeachAccessPointResource::columns($table->defaultSort('name'))
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (BeachAccessPoint $record): string => BeachAccessPointResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
