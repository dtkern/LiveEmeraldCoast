<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Beaches\Pages;

use App\Actions\Beach\SaveBeachAction;
use App\Filament\Admin\Resources\Beaches\BeachResource;
use App\Models\Beach;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class EditBeach extends EditRecord
{
    protected static string $resource = BeachResource::class;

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
