<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Places\Pages;

use App\Actions\Place\SavePlaceAction;
use App\Filament\Admin\Resources\Places\PlaceResource;
use App\Support\ValidationErrors;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreatePlace extends CreateRecord
{
    protected static string $resource = PlaceResource::class;

    protected static ?string $title = 'New place';

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SavePlaceAction::class)->execute(null, $data);
        } catch (ValidationException $exception) {
            throw ValidationErrors::prefixed($exception, 'data');
        }
    }
}
