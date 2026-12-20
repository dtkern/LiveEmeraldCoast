<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Towns\Pages;

use App\Actions\Town\SaveTownAction;
use App\Filament\Admin\Resources\Towns\TownResource;
use App\Models\Town;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property Town $record
 */
final class EditTown extends EditRecord
{
    protected static string $resource = TownResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['area_ids'] = $this->record->areas()->pluck('areas.id')->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Town $record */
        try {
            return app(SaveTownAction::class)->execute($record, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
