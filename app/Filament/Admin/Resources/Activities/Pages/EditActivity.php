<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Activities\Pages;

use App\Actions\Activity\SaveActivityAction;
use App\Actions\Activity\UnlockActivityAction;
use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Models\Activity;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Activity $record
 */
final class EditActivity extends EditRecord
{
    protected static string $resource = ActivityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View on site')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => route('activities.show', $this->record->slug))
                ->openUrlInNewTab(),
            Action::make('unlock')
                ->label('Let the import update this again')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('gray')
                ->visible(fn (): bool => ($this->record->locked_fields ?? []) !== [])
                ->requiresConfirmation()
                ->modalDescription('The next import overwrites your changes to this activity with the partner\'s data.')
                ->action(function (): void {
                    $this->record = app(UnlockActivityAction::class)->execute($this->record);
                    $this->fillForm();

                    Notification::make()->title('The import updates this activity again.')->success()->send();
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Activity $record */
        try {
            return app(SaveActivityAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
