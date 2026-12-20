<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Redirects\Pages;

use App\Actions\Redirect\DeleteRedirectAction;
use App\Actions\Redirect\SaveRedirectAction;
use App\Filament\Admin\Resources\Redirects\RedirectResource;
use App\Models\Redirect;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Redirect $record
 */
final class EditRedirect extends EditRecord
{
    protected static string $resource = RedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')
                ->label('Delete')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (): void {
                    app(DeleteRedirectAction::class)->execute($this->record);
                    $this->redirect(RedirectResource::getUrl('index'));
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Redirect $record */
        try {
            return app(SaveRedirectAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
