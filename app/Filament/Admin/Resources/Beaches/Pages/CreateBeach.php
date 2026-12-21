<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Beaches\Pages;

use App\Actions\Beach\SaveBeachAction;
use App\Filament\Admin\Resources\Beaches\BeachResource;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreateBeach extends CreateRecord
{
    protected static string $resource = BeachResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveBeachAction::class)->execute(null, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
