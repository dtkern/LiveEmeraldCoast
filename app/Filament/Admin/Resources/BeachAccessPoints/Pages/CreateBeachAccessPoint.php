<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BeachAccessPoints\Pages;

use App\Actions\BeachAccessPoint\SaveAccessPointAction;
use App\Filament\Admin\Resources\BeachAccessPoints\BeachAccessPointResource;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreateBeachAccessPoint extends CreateRecord
{
    protected static string $resource = BeachAccessPointResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveAccessPointAction::class)->execute(null, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
