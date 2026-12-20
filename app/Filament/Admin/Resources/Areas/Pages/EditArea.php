<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Areas\Pages;

use App\Actions\Area\SaveAreaAction;
use App\Actions\Page\OpenIntroPageAction;
use App\Filament\Admin\Resources\Areas\AreaResource;
use App\Filament\Admin\Resources\Pages\PageResource;
use App\Models\Area;
use App\Support\ValidationErrors;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Area $record
 */
final class EditArea extends EditRecord
{
    protected static string $resource = AreaResource::class;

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
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['town_ids'] = $this->record->towns()->pluck('towns.id')->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Area $record */
        try {
            return app(SaveAreaAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
