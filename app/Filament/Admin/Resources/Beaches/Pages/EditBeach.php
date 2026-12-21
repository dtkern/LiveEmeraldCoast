<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Beaches\Pages;

use App\Actions\Beach\SaveBeachAction;
use App\Actions\Page\OpenIntroPageAction;
use App\Filament\Admin\Resources\Beaches\BeachResource;
use App\Filament\Admin\Resources\Pages\PageResource;
use App\Models\Beach;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Beach $record
 */
final class EditBeach extends EditRecord
{
    protected static string $resource = BeachResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editPageContent')
                ->label('Edit page content')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->action(function (): void {
                    $page = app(OpenIntroPageAction::class)->execute($this->record);
                    $this->redirect(PageResource::getUrl('edit', ['record' => $page]));
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Beach $record */
        try {
            return app(SaveBeachAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
