<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BeachAccessPoints\Pages;

use App\Actions\BeachAccessPoint\SaveAccessPointAction;
use App\Actions\BeachAccessPoint\UnlockAccessPointAction;
use App\Enums\AccessPointSource;
use App\Filament\Admin\Resources\BeachAccessPoints\BeachAccessPointResource;
use App\Models\BeachAccessPoint;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property BeachAccessPoint $record
 */
final class EditBeachAccessPoint extends EditRecord
{
    protected static string $resource = BeachAccessPointResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('unlock')
                ->label('Let the import update this again')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('gray')
                ->visible(fn (): bool => $this->record->source !== AccessPointSource::Owner && ($this->record->locked_fields ?? []) !== [])
                ->requiresConfirmation()
                ->modalDescription('The next import overwrites your changes to this access point with the source data.')
                ->action(function (): void {
                    $this->record = app(UnlockAccessPointAction::class)->execute($this->record);
                    $this->fillForm();

                    Notification::make()->title('The import updates this access point again.')->success()->send();
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var BeachAccessPoint $record */
        try {
            return app(SaveAccessPointAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
