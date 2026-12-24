<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Places\Pages;

use App\Actions\Place\SavePlaceAction;
use App\Actions\Place\UnlockPlaceAction;
use App\Actions\PlaceClaim\StopManagingPlaceAction;
use App\Filament\Admin\Resources\Places\PlaceResource;
use App\Models\Place;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Place $record
 */
final class EditPlace extends EditRecord
{
    protected static string $resource = PlaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View on site')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => route('places.show', $this->record->slug))
                ->openUrlInNewTab(),
            Action::make('unlock')
                ->label('Let OpenStreetMap update this again')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('gray')
                ->visible(fn (): bool => $this->record->osm_id !== null && ($this->record->locked_fields ?? []) !== [])
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $this->record->claimedBy === null
                    ? 'The next import overwrites your changes to this place with OpenStreetMap\'s data.'
                    : "The next import overwrites the changes made to this place, yours and {$this->record->claimedBy->name}'s, with OpenStreetMap's data.")
                ->action(function (): void {
                    $this->record = app(UnlockPlaceAction::class)->execute($this->record);
                    $this->fillForm();

                    Notification::make()->title('OpenStreetMap updates this place again.')->success()->send();
                }),
            Action::make('stopManaging')
                ->label(fn (): string => "Stop {$this->record->claimedBy?->name} managing this page")
                ->icon(Heroicon::OutlinedUserMinus)
                ->color('danger')
                ->visible(fn (): bool => $this->record->claimed_by_id !== null)
                ->requiresConfirmation()
                ->modalDescription('They can no longer change this place. Their changes stay on the page, and they are told by email.')
                ->action(function (): void {
                    $this->record = app(StopManagingPlaceAction::class)->execute($this->record);

                    Notification::make()->title('Nobody manages this place now.')->success()->send();
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Place $record */
        try {
            return app(SavePlaceAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
