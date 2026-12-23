<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Events\Pages;

use App\Actions\Event\SaveEventAction;
use App\Actions\Event\UnlockEventAction;
use App\Enums\EventOrigin;
use App\Filament\Admin\Resources\Events\EventResource;
use App\Models\Event;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Event $record
 */
final class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EventResource::approveAction()->record($this->record),
            EventResource::rejectAction()->record($this->record),
            Action::make('view')
                ->label('View on site')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => route('events.show', $this->record->slug))
                ->openUrlInNewTab(),
            Action::make('unlock')
                ->label('Let the import update this again')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('gray')
                ->visible(fn (): bool => EventOrigin::of($this->record) === EventOrigin::Imported && ($this->record->locked_fields ?? []) !== [])
                ->requiresConfirmation()
                ->modalDescription('The next import overwrites your changes to this event with the source data.')
                ->action(function (): void {
                    $this->record = app(UnlockEventAction::class)->execute($this->record);
                    $this->fillForm();

                    Notification::make()->title('The import updates this event again.')->success()->send();
                }),
        ];
    }

    /**
     * An estimated end shows as empty, so saving keeps it estimated.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if ($this->record->end_is_estimated) {
            $data['ends_at'] = null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Event $record */
        try {
            return app(SaveEventAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
