<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Towns\Pages;

use App\Actions\Town\SaveTownAction;
use App\Filament\Admin\Resources\Towns\TownResource;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreateTown extends CreateRecord
{
    protected static string $resource = TownResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveTownAction::class)->execute(null, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
