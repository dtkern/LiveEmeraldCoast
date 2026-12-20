<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Areas\Pages;

use App\Actions\Area\SaveAreaAction;
use App\Filament\Admin\Resources\Areas\AreaResource;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreateArea extends CreateRecord
{
    protected static string $resource = AreaResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveAreaAction::class)->execute(null, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
